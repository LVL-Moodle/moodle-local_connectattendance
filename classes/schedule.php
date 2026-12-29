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

    public static function suggest(array $target, array $windows, array $sessions, bool $single): ?object {
        $day = self::local($target['a']);
        $best = $rank = null;
        foreach ($windows as $w) {
            $room = ($w->roomscoid ?? 0) ?: ($sessions[$w->sessionkey]['sco'] ?? ($single ? $target['sco'] : null));
            if ((int)$room !== (int)$target['sco']) {
                continue;
            }
            $start = self::local($w->timestart);
            if ($start->format('N') !== $day->format('N') || $start->format('Ymd') >= $day->format('Ymd')) {
                continue;
            }
            $a = self::read($target['a'],$start->format('H:i:s'));
            $b = self::read($target['a'],self::local($w->timeend)->format('H:i:s'));
            $score = [-(int)$start->format('Ymd'),abs($a-self::rounded($target['a'])),
                $target['b'] ? abs($b-self::rounded($target['b'])) : 0,-(int)$w->id];
            if ($rank===null || $score<$rank) {
                $best = $w;
                $rank = $score;
            }
        }
        return $best;
    }

    public static function plan(array $s, ?object $prior): object {
        $midnight = self::local($s['a'])->setTime(0,0);
        $next = $midnight->modify('+1 day')->getTimestamp();
        $a = self::rounded($s['a']);
        $b = $s['b'] ? self::rounded($s['b']) : $a+3600;
        $valid = $b>$a && $b<$next && $s['b'] && $s['b']>$s['a'];
        if ($a >= $next || ($s['b'] && $a >= $s['b'])) {
            $a = $s['a'];
        }
        if ($b<=$a || $b>=$next) {
            $b = min($next-1,$s['b'] ?: $a+3600);
        }
        $breaks = [];
        $same = false;
        if ($prior) {
            $shift = fn($t)=>self::read($s['a'],self::local($t)->format('H:i:s'));
            $same = $valid && $shift($prior->timestart)===$a && $shift($prior->timeend)===$b;
            foreach (json_decode($prior->breaktimes??'[]',true) as [$p,$r]) {
                if ($shift($p)>$a && $shift($r)<$b) {
                    $breaks[] = [$shift($p),$shift($r)];
                }
            }
        }
        return (object)['timestart'=>$a,'timeend'=>$b,'breaktimes'=>json_encode($breaks),'match'=>$same];
    }

    public static function store(object $record, bool $replace): object {
        global $DB;
        $factory = \core\lock\lock_config::get_lock_factory('local_connectattendance');
        $lock = $factory->get_lock($record->cmid.'_'.$record->sessionkey,5);
        if (!$lock) {
            throw new \RuntimeException('session lock');
        }
        try {
            $old = $DB->get_record('local_connectattendance',['cmid'=>$record->cmid,'sessionkey'=>$record->sessionkey]);
            if ($old && !$replace) {
                return $old;
            }
            if ($old) {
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

    public static function automatic(int $cmid,string $key,array $s,array $windows,array $sessions,bool $single): ?object {
        if (!$s['b'] || $s['b']>time()) {
            return null;
        }
        $prior = self::suggest($s,$windows,$sessions,$single);
        if (!$prior) {
            return null;
        }
        $plan = self::plan($s,$prior);
        if (!$plan->match) {
            return null;
        }
        unset($plan->match);
        $plan->cmid = $cmid;
        $plan->sessionkey = $key;
        $plan->roomscoid = $s['sco'];
        $plan->registeredby = 0;
        return self::store($plan,false);
    }
}
