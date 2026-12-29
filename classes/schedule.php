<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class schedule {
    private static function local(int $t): \DateTimeImmutable {
        return (new \DateTimeImmutable('@'.$t))->setTimezone(new \DateTimeZone('Asia/Tehran'));
    }

    public static function read(int $date, string $value): int {
        $value = str_replace(mb_str_split('۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩'),array_merge(range(0,9),range(0,9)),trim($value));
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/D',$value,$m)) {
            throw new \InvalidArgumentException('ساعت را به شکل ۱۴:۳۰ وارد کنید.');
        }
        return self::local($date)->setTime((int)$m[1],(int)$m[2],(int)($m[3]??0))->getTimestamp();
    }

    public static function rounded(int $t): int {
        $base = self::local($t)->setTime(0,0)->getTimestamp();
        return $base + intdiv($t-$base+450,900)*900;
    }

    public static function enabled(): bool {
        $setting = get_config('local_connectattendance','autohours');
        return $setting===false || (bool)$setting;
    }

    // Both endpoints must belong to the same saved window. Compare in Tehran wall time.
    public static function suggest(array $target, array $windows, array $sessions, bool $single,
            ?int $minutes=null): ?object {
        $day = self::local($target['a']);
        $weekday = $day->format('N');
        $midnight = $day->setTime(0,0);
        $best = $rank = null;
        foreach ($windows as $w) {
            $room = ($w->roomscoid ?? 0) ?: ($sessions[$w->sessionkey]['sco'] ?? ($single ? $target['sco'] : null));
            if ((int)$room !== (int)$target['sco']) {
                continue;
            }
            $start = self::local($w->timestart);
            if ($start->format('N') !== $weekday || $start->format('Ymd') === $day->format('Ymd')) {
                continue;
            }
            $a = self::shift($target['a'],$w->timestart);
            $b = self::shift($target['a'],$w->timeend);
            $da = abs($a-$target['a']);
            $db = $target['b'] ? abs($b-$target['b']) : 0;
            if ($minutes!==null && (!$target['b'] || $target['b']<=$target['a'] || $a>=$b ||
                    $a>=$target['b'] || $b<=$target['a'] || max($da,$db)>$minutes*60)) {
                continue;
            }
            $score = [max($da,$db),$da+$db,(int)(isset($w->registeredby) && !$w->registeredby),
                abs($start->setTime(0,0)->getTimestamp()-$midnight->getTimestamp()),(int)($start>$day),-(int)$w->id];
            if ($rank===null || $score<$rank) {
                $best = $w;
                $rank = $score;
            }
        }
        return $best;
    }

    private static function shift(int $date,int $stamp): int {
        $time = self::local($stamp);
        return self::local($date)->setTime((int)$time->format('H'),(int)$time->format('i'),(int)$time->format('s'))->getTimestamp();
    }

    public static function matching(array $s,array $windows,array $sessions,bool $single,int $minutes): ?object {
        $prior = self::suggest($s,$windows,$sessions,$single,$minutes);
        if (!$prior) {
            return null;
        }
        $shift = fn($t)=>self::shift($s['a'],$t);
        $breaks = [];
        foreach (json_decode($prior->breaktimes??'[]',true) as [$p,$r]) {
            $breaks[] = [$shift($p),$shift($r)];
        }
        return (object)['timestart'=>$shift($prior->timestart),'timeend'=>$shift($prior->timeend),
            'breaktimes'=>json_encode($breaks)];
    }

    public static function plan(array $s, ?object $prior): object {
        $midnight = self::local($s['a'])->setTime(0,0);
        $next = $midnight->modify('+1 day')->getTimestamp();
        $a = self::rounded($s['a']);
        $b = $s['b'] ? self::rounded($s['b']) : $a+3600;
        if ($a >= $next || ($s['b'] && $a >= $s['b'])) {
            $a = $s['a'];
        }
        if ($b<=$a || $b>=$next) {
            $b = min($next-1,$s['b'] ?: $a+3600);
        }
        $breaks = [];
        if ($prior) {
            $shift = fn($t)=>self::read($s['a'],self::local($t)->format('H:i:s'));
            foreach (json_decode($prior->breaktimes??'[]',true) as [$p,$r]) {
                if ($shift($p)>$a && $shift($r)<$b) {
                    $breaks[] = [$shift($p),$shift($r)];
                }
            }
        }
        return (object)['timestart'=>$a,'timeend'=>$b,'breaktimes'=>json_encode($breaks)];
    }

    public static function margin(): int {
        $value = get_config('local_connectattendance','hourmargin');
        return $value===false ? 15 : max(0,(int)$value);
    }

    public static function pending(?object $w): bool {
        return isset($w->registeredby) && (int)$w->registeredby===0;
    }

    public static function excluded(?object $w, object $cfg): bool {
        return self::pending($w) && empty($cfg->includepending);
    }

    public static function snapshot(object $w): string {
        return hash('sha256',implode('|',[$w->id,$w->cmid,$w->sessionkey,$w->timestart,$w->timeend,$w->breaktimes??'[]']));
    }

    public static function store(object $record, bool $replace, bool $review=false, ?string $approval=null, bool $manual=false): ?object {
        global $DB;
        // Serialise the short write phase with the administrator's pending-only purge.
        $gate = \core\lock\lock_config::get_lock_factory('local_connectattendance')->get_lock('hours-policy',15);
        if (!$gate) {
            throw new \RuntimeException('hours policy lock');
        }
        try {
            if (self::pending($record) && $DB->get_field('config_plugins','value',
                    ['plugin'=>'local_connectattendance','name'=>'autohours'])==='0') {
                return null;
            }
            return self::write_window($record,$replace,$review,$approval,$manual);
        } finally {
            $gate->release();
        }
    }

    private static function write_window(object $record,bool $replace,bool $review,?string $approval,bool $manual): object {
        global $DB;
        $factory = \core\lock\lock_config::get_lock_factory('local_connectattendance');
        $lock = $factory->get_lock($record->cmid.'_'.$record->sessionkey,5);
        if (!$lock) {
            throw new \RuntimeException('session lock');
        }
        try {
            $old = $DB->get_record('local_connectattendance',['cmid'=>$record->cmid,'sessionkey'=>$record->sessionkey]);
            if ($approval!==null) {
                if (!self::pending($old ?: null) || !hash_equals(self::snapshot($old),$approval) || empty($record->registeredby)) {
                    throw new \InvalidArgumentException('وضعیت ساعت تغییر کرده است. صفحه را تازه و دوباره بررسی کنید.');
                }
                $record->systemapproved = (int)(!$manual && $record->timestart==$old->timestart && $record->timeend==$old->timeend &&
                    json_decode($record->breaktimes,true)==json_decode($old->breaktimes??'[]',true));
            } else if ($old && self::pending($old) && !empty($record->registeredby)) {
                throw new \InvalidArgumentException('ساعت پیشنهادی سیستم را بررسی و تأیید کنید.');
            }
            if ($old && (!$replace || ($review && (!isset($old->registeredby) || (int)$old->registeredby!==0)))) {
                return $old;
            }
            if ($old) {
                if (!empty($old->systemapproved) && $record->timestart==$old->timestart &&
                        $record->timeend==$old->timeend && json_decode($record->breaktimes,true)==json_decode($old->breaktimes,true)) {
                    $record->id = $old->id;
                    $record->systemapproved = 1;
                    $record->registeredby = $old->registeredby;
                    return $record;
                }
                $record->id = $old->id;
                $DB->update_record('local_connectattendance',$record);
            } else {
                $record->id = $DB->insert_record('local_connectattendance',$record);
            }
            return $record;
        } finally {
            $lock->release();
        }
    }

    public static function remove_automatic(object $old): bool {
        global $DB;
        if (!isset($old->registeredby) || (int)$old->registeredby!==0) {
            return false;
        }
        $factory = \core\lock\lock_config::get_lock_factory('local_connectattendance');
        $lock = $factory->get_lock($old->cmid.'_'.$old->sessionkey,5);
        if (!$lock) {
            throw new \RuntimeException('session lock');
        }
        try {
            // A manual approval may have arrived since the review read its snapshot.
            $conditions = ['id'=>$old->id,'cmid'=>$old->cmid,'sessionkey'=>$old->sessionkey,'registeredby'=>0,
                'timestart'=>$old->timestart,'timeend'=>$old->timeend];
            if (!$DB->record_exists('local_connectattendance',$conditions)) {
                return false;
            }
            $DB->delete_records('local_connectattendance',$conditions);
            return true;
        } finally {
            $lock->release();
        }
    }

    public static function automatic(int $cmid,string $key,array $s,array $windows,array $sessions,bool $single,callable $valid): ?object {
        if (!$s['b'] || $s['b']>time() || !$windows || !self::enabled()) {
            return null;
        }
        // Only human or legacy approvals can seed another week, including after review.
        $templates = array_filter($windows,fn($w)=>!isset($w->registeredby) || (int)$w->registeredby!==0);
        $plan = self::matching($s,$templates,$sessions,$single,self::margin());
        if (!$plan || !$valid($key,$s)) {
            return null;
        }
        $plan->cmid = $cmid;
        $plan->sessionkey = $key;
        $plan->roomscoid = $s['sco'];
        $plan->registeredby = 0;
        return self::store($plan,false);
    }
}
