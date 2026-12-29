<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class coverage {
    // Compare the full room roster with raw logins, before applying any time or report filters.
    public static function warning(array $members, array $roster, array $events, object $cfg): string {
        $total = count($members);
        if (!$total) {
            return 'فهرست اعضای کلاس در دسترس نیست.';
        }
        $missing = 0;
        foreach ($members as $id) {
            $login = $roster['logins'][$id] ?? '';
            if ($login === '' || ($roster['duplicates'][$login] ?? 0) !== 1 || empty($events[$login])) {
                $missing++;
            }
        }
        $limit = (int)($cfg->missingpct ?? -1);
        $over = $limit < 0 ? $missing * 3 > $total : $missing * 100 > $total * $limit;
        if (!$over && $missing < $total) {
            return '';
        }
        return "دادهٔ ناکافی · برای $missing نفر از $total عضو کلاس، سابقهٔ ورود و خروج قابل تطبیق پیدا نشد. این جلسه از محاسبات کنار گذاشته شد.";
    }
}
