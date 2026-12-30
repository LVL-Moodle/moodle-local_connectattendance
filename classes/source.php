<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class incomplete_events extends \UnexpectedValueException {
    public function __construct(public readonly array $events) {
        parent::__construct('Incomplete attendance records');
    }
}

final class source {
    private $connection;
    private $cache;

    public function __construct(private bool $refresh, private int $now) {
        $this->cache = \cache::make('local_connectattendance', 'reports');
    }

    private function request(array $params, string $path = '//row'): array {
        $this->connection ??= aconnect_login();
        if (!$this->connection->get_connection()) {
            throw new \RuntimeException();
        }
        $this->connection->create_request($params);
        $xml = simplexml_load_string($this->connection->_xmlresponse, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false || (string)$xml->status['code'] !== 'ok') {
            throw new \RuntimeException();
        }
        return $xml->xpath($path);
    }

    public function online_people(array $session,array $teachers): array {
        $rows = $this->request(['action'=>'report-bulk-consolidated-transactions',
            'filter-sco-id'=>$session['sco'],'filter-type'=>'meeting',
            'filter-gte-date-created'=>gmdate('Y-m-d\TH:i:sO',$session['a']-1)]);
        try {
            $principals = $this->request(['action'=>'permissions-info','acl-id'=>$session['sco'],
                'filter-permission-id'=>'host'],'//permissions/principal');
        } catch (\Throwable $e) {
            $principals = null;
        }
        return online_people::match($session,$rows,$principals,$teachers);
    }

    private function remember(string $key, int $ttl, callable $loader): array {
        $item = $this->cache->get($key);
        if (!$this->refresh && $ttl && $item && $item[0]+$ttl > $this->now) {
            return $item[1];
        }
        $data = $loader();
        if ($ttl) {
            $this->cache->set($key, [$this->now,$data]);
        }
        return $data;
    }

    private function fetch_sessions(int $sco): array {
        $result = [];
        foreach ($this->request(['action'=>'report-meeting-sessions','sco-id'=>$sco]) as $r) {
            $a = strtotime((string)$r->{'date-created'});
            $raw = trim((string)$r->{'date-end'});
            $b = $raw === '' ? null : strtotime($raw);
            if (!$a || $b === false || ($b && $b < $a)) {
                throw new \RuntimeException();
            }
            $id = hash('sha256', $sco.'|'.$r['asset-id'].'|'.$a);
            $result[$id] = ['sco'=>$sco,'a'=>$a,'b'=>$b,'n'=>(int)$r['num-participants']];
        }
        return $result;
    }

    public function recently_closed(int $since): array {
        $rooms = [];
        $rows = $this->request(['action'=>'report-bulk-consolidated-transactions','filter-type'=>'meeting',
            'filter-gte-date-closed'=>gmdate('Y-m-d\TH:i:sO',$since)]);
        foreach ($rows as $row) {
            $id = (int)$row['sco-id'];
            $end = strtotime((string)$row->{'date-closed'});
            if ($id > 0 && $end && $end >= $since) {
                $rooms[$id] = max($rooms[$id] ?? 0,$end);
            }
        }
        arsort($rooms);
        return array_keys($rooms);
    }

    public function active_rooms(): array {
        $active = [];
        $rows = $this->request(['action'=>'report-active-meetings'],'//report-active-meetings/sco');
        foreach ($rows as $row) {
            $sco = (int)$row['sco-id'];
            if ($sco <= 0) {
                throw new \UnexpectedValueException('Invalid meeting');
            }
            $count = trim((string)$row['active-participants']);
            $count = ctype_digit($count) ? (int)$count : null;
            if ($count === 0) {
                continue;
            }
            $active[$sco] = ['a'=>strtotime((string)$row->{'date-begin'}) ?: 0,
                'n'=>$count];
        }
        return $active;
    }

    public function live(int $sco): array {
        $live = array_filter($this->fetch_sessions($sco),fn($s)=>!$s['b']);
        if (!$live) {
            // Only a successful room lookup can retire an entry. Preserve the other rooms and original expiry.
            $cache = \cache::make('local_connectattendance','liverooms');
            $snapshot = $cache->get('active');
            if (isset($snapshot['active'][$sco]) && $snapshot['time'] <= $this->now) {
                unset($snapshot['active'][$sco]);
                $cache->set('active',$snapshot);
            }
        }
        return $live;
    }

    public function sessions(int $sco, int $ttl, ?array &$complete=null): array {
        $key = 'rooms'.$sco;
        $saved = archive::sessions($sco,$this->now,$complete);
        $legacy = $this->cache->get($key);
        if ($legacy) {
            foreach ($legacy[1] as $id=>$s) {
                if (!isset($saved[$id]) && $s['b'] && $s['b'] >= archive::cutoff($this->now) && ($item=$this->cache->get($id))) {
                    archive::store($id,$s,$item[1],true);
                    $saved[$id] = $s;
                    $this->cache->delete($id);
                }
            }
        }
        try {
            $list = $this->remember($key, $ttl, function() use ($sco) {
                return $this->fetch_sessions($sco);
            });
        } catch (\Throwable $e) {
            if (!$saved || $complete !== null) {
                throw $e;
            }
            return $saved;
        }
        foreach ($list as $s) {
            if (!$s['b']) {
                $this->cache->delete($key);
                break;
            }
        }
        return $list + $saved;
    }

    public function events(string $key, array $s, int $ttl): array {
        $retain = $ttl && $s['b'] && $s['b'] >= archive::cutoff($this->now) && $s['b'] <= $this->now;
        $old = $retain ? archive::read($key) : null;
        if ($retain && !$old && ($legacy=$this->cache->get($key))) {
            $old = archive::store($key,$s,$legacy[1],count($legacy[1]) >= $s['n']);
            $this->cache->delete($key);
        }
        if (!$this->refresh && $old && $old[2] && $old[0] == $s) {
            return $old[1];
        }
        $complete = true;
        try {
            $params = ['action'=>'report-bulk-consolidated-transactions',
                'filter-sco-id'=>$s['sco'],'filter-type'=>'meeting',
                'filter-gte-date-created'=>gmdate('Y-m-d\TH:i:sO',$s['a']-1)];
            if ($s['b']) {
                $params['filter-lte-date-closed'] = gmdate('Y-m-d\TH:i:sO',$s['b']+1);
            }
            $data = self::parse($this->request($params), $s, $this->now);
        } catch (incomplete_events $e) {
            $complete = false;
            $data = $e->events;
        } catch (\Throwable $e) {
            if (!$old) {
                throw $e;
            }
            [, $data, $complete] = $old;
            $retain = false;
        }
        if ($retain) {
            [, $data, $complete] = archive::store($key,$s,$data,$complete);
        }
        if (!$complete || count($data) < $s['n']) {
            throw new incomplete_events($data);
        }
        return $data;
    }

    public static function parse(array $rows, array $s, int $now): array {
        $data = [];
        $active = false;
        $invalid = false;
        foreach ($rows as $r) {
            $login = mb_strtolower(trim((string)$r->login));
            $in = strtotime((string)$r->{'date-created'});
            $closed = trim((string)$r->{'date-closed'});
            $open = !$s['b'] && ((string)$r->status === 'in-progress' ||
                ($closed === '' && (string)$r->status === ''));
            $out = $open ? $now : strtotime($closed);
            if (!$in || !$out || $login === '' || $out < $in ||
                    (isset($r['sco-id']) && (int)$r['sco-id'] !== $s['sco'])) {
                if ($s['b']) {
                    $invalid = true;
                    continue;
                }
                throw new \RuntimeException();
            }
            if ($in < $s['a'] || $in > ($s['b'] ?: $now)) {
                continue;
            }
            $active = $active || $open;
            $data[$login][] = [$in,$out,$open];
        }
        if ($s['b'] && ($invalid || !$data || count($data)<$s['n'])) {
            throw new incomplete_events($data);
        }
        if (!$data || (!$s['b'] && !$active) || count($data) < $s['n']) {
            throw new \RuntimeException();
        }
        return $data;
    }

    public function close(): void {
        if ($this->connection) {
            try {
                aconnect_logout($this->connection);
            } catch (\Throwable $e) {
                debugging('Adobe Connect logout failed', DEBUG_DEVELOPER);
            }
        }
    }
}
