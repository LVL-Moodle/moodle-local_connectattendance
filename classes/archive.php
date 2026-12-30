<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class archive {
    const TABLE = 'local_lca_cache';
    const PLUGIN = 'local_connectattendance';

    public static function cutoff(int $now): int {
        $cfg = get_config(self::PLUGIN);
        return max($now - DAYSECS * (int)($cfg->days ?? 60), (int)($cfg->purgebefore ?? 0));
    }

    public static function size(): string {
        global $DB;
        $bytes = (int)$DB->get_field_sql('SELECT SUM(bytesize) FROM {local_lca_cache}');
        if ($bytes > 0 && $bytes < 5243) {
            return '< 0.01 MB';
        }
        return $bytes >= 1073741824 ? number_format($bytes/1073741824,2).' GB' : number_format($bytes/1048576,2).' MB';
    }

    public static function purge(int $before, bool $manual = false): void {
        global $DB;
        if ($manual) {
            set_config('purgebefore',max($before,(int)get_config(self::PLUGIN,'purgebefore')),self::PLUGIN);
            \cache::make(self::PLUGIN,'reports')->purge();
        }
        $DB->delete_records_select(self::TABLE,'timeend < ?',[$before]);
    }

    public static function sessions(int $room,int $now,?array &$complete=null): array {
        global $DB;
        $result = [];
        $rows = $DB->get_recordset_select(self::TABLE,'roomid=? AND timeend>=?',[$room,self::cutoff($now)]);
        try {
            foreach ($rows as $row) {
                [$session,,$ok] = json_decode($row->payload,true,512,JSON_THROW_ON_ERROR);
                $result[$row->sessionkey] = array_intersect_key($session,array_flip(['sco','a','b','n']));
                if ($complete !== null) {
                    $complete[$row->sessionkey] = [$ok,$result[$row->sessionkey]];
                }
            }
        } finally {
            $rows->close();
        }
        return $result;
    }

    public static function read(string $key): ?array {
        global $DB;
        $data = $DB->get_field(self::TABLE,'payload',['sessionkey'=>$key]);
        return $data ? json_decode($data,true,512,JSON_THROW_ON_ERROR) : null;
    }

    public static function store(string $key,array $session,array $events,bool $complete): array {
        global $DB;
        // Moodle membership and room labels are resolved for the current viewer.
        $session = array_intersect_key($session,array_flip(['sco','a','b','n']));
        $candidate = [$session,$events,$complete];
        $lock = \core\lock\lock_config::get_lock_factory(self::PLUGIN)->get_lock('cache'.$key,5);
        if (!$lock) {
            return self::read($key) ?? $candidate;
        }
        try {
            $row = $DB->get_record(self::TABLE,['sessionkey'=>$key]);
            if ($row) {
                $old = json_decode($row->payload,true,512,JSON_THROW_ON_ERROR);
                if ($old[2] && !$complete) {
                    return $old;
                }
                if ($old[2] === $complete) {
                    foreach ($old[1] as $login=>$intervals) {
                        if (count($events[$login] ?? []) < count($intervals)) {
                            return $old;
                        }
                    }
                }
            }
            if ($session['b'] >= self::cutoff(time())) {
                $payload = json_encode($candidate,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $data = (object)['roomid'=>$session['sco'],'sessionkey'=>$key,'timeend'=>$session['b'],
                    'payload'=>$payload,'bytesize'=>strlen($payload)];
                if ($row) {
                    $data->id = $row->id;
                    $DB->update_record(self::TABLE,$data);
                } else {
                    $DB->insert_record(self::TABLE,$data);
                }
            }
            return $candidate;
        } finally {
            $lock->release();
        }
    }
}
