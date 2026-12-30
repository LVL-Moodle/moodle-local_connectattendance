<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class room_batch {
    // Always reserve a rotating sweep for old sessions and missing transaction logs.
    public static function plan(array $rooms, array $pending, array $recent, int $cursor): array {
        $rooms = array_values(array_unique(array_filter(array_map('intval',$rooms),fn($id)=>$id>0)));
        sort($rooms,SORT_NUMERIC);
        $fresh = array_values(array_intersect($recent,$rooms));
        $queue = array_values(array_intersect(array_unique(array_merge(array_slice($fresh,0,20),$pending,$fresh)),$rooms));
        $rotation = array_merge(array_filter($rooms,fn($id)=>$id>$cursor),array_filter($rooms,fn($id)=>$id<=$cursor));
        $sweep = array_slice($rotation,0,10);
        $batch = array_values(array_unique(array_merge(array_slice($queue,0,30),$sweep)));
        return [$batch,array_values(array_diff($queue,$batch)),(int)end($sweep)];
    }
}
