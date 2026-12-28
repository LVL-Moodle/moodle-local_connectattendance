<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class lesson {
    /** Use all identifiable teachers, even for an individual student's report. */
    public static function window(array $members, array $users, array $logins, array $duplicates,
            array $events, int $start, int $end, array $limits, array $breaks): ?array {
        $first = $end;
        $last = $start;
        foreach ($members as $id) {
            $login = $logins[$id];
            if ($users[$id]->kind !== 'معلم' || !$login || $duplicates[$login] !== 1) {
                continue;
            }
            $teacher = calculator::evaluate($events[$login] ?? [],$start,$end,$limits,$breaks);
            if ($teacher['seconds']) {
                $first = min($first,$teacher['first']);
                $last = max($last,$teacher['last']);
            }
        }
        return $last > $first ? [$first,$last] : null;
    }

    public static function grade(bool $teacher, ?array $window, array $events, int $start, int $end,
            array $limits, array $breaks, ?object $cfg = null, bool $live = false): ?array {
        if (!$teacher) {
            if (!$window) {
                return null;
            }
            [$start,$end] = $window;
            $breaks = array_values(array_filter($breaks,fn($b)=>$b[0] >= $start && $b[1] <= $end));
        }
        return calculator::evaluate($events,$start,$end,$limits,$breaks,
            (int)($cfg->lategrace ?? 0),$live ? 0 : (int)($cfg->earlygrace ?? 0)) + compact('start','end');
    }
}
