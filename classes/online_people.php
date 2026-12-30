<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class online_people {
    public static function match(array $session,array $rows,?array $principals,array $teachers): array {
        $hosts = $staff = $ids = $logins = [];
        foreach ($principals ?? [] as $p) {
            if ((string)$p['permission-id'] !== 'host') {
                continue;
            }
            $id = trim((string)$p['principal-id']);
            $login = mb_strtolower(trim((string)$p->login));
            $name = trim((string)$p->name);
            if ($id !== '') {
                $ids[$id] = $name;
            }
            if ($login !== '') {
                $logins[$login] = $name;
            }
        }
        foreach ($rows as $row) {
            $start = strtotime((string)$row->{'date-created'});
            if (!$start || $start < $session['a'] || !empty($session['b']) ||
                    (isset($row['sco-id']) && (int)$row['sco-id'] !== (int)$session['sco']) ||
                    trim((string)$row->{'date-closed'}) !== '' ||
                    !in_array(trim((string)$row->status),['','in-progress'],true)) {
                continue;
            }
            $login = mb_strtolower(trim((string)$row->login));
            $id = trim((string)($row['principal-id'] ?? $row->{'principal-id'}));
            $host = $ids[$id] ?? $logins[$login] ?? null;
            $name = $teachers[$login] ?? ($host ?: trim((string)$row->{'user-name'}));
            if ($host !== null) {
                $hosts[$id ?: $login] = $name ?: 'میزبان بدون نام';
            } else if (isset($teachers[$login])) {
                $staff[$login] = $name;
            }
        }
        return ['hosts'=>$principals === null ? null : array_values($hosts),'teachers'=>array_values($staff)];
    }
}
