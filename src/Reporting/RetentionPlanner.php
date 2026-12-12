<?php
namespace Simplydigital\SecurityAuditor\Reporting;

final class RetentionPlanner
{
    // Pure evaluation: rows must come from a fresh inventory and integrity check.
    public function plan(array $rows, RetentionPolicy $policy, int $now): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (!is_string($row['id'] ?? null) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9-]{0,95}$/D',$row['id']) || isset($ids[$row['id']])
                || !is_int($row['modified'] ?? null) || $row['modified'] <= 0 || !is_int($row['bytes'] ?? null) || $row['bytes'] < 0
                || !is_bool($row['verified'] ?? null)) throw new \InvalidArgumentException('Incomplete or invalid inventory');
            $ids[$row['id']] = true;
        }
        usort($rows,fn($a,$b)=>($a['modified'] <=> $b['modified']) ?: strcmp($a['id'],$b['id']));
        $count = count($rows);
        $bytes = array_sum(array_column($rows,'bytes'));
        $verified = count(array_filter($rows,fn($row)=>$row['verified']));
        $candidates = []; $protected = []; $reclaim = 0;
        foreach ($rows as $row) {
            $reasons = [];
            if ($row['modified'] < $now - $policy->maxAgeDays * 86400) $reasons[] = 'age';
            if ($count > $policy->maxCount) $reasons[] = 'count';
            if ($bytes > $policy->maxBytes) $reasons[] = 'storage';
            if (!$reasons) continue;
            if (($row['retirement'] ?? false) || $verified < $policy->minVerified || ($row['verified'] && $verified <= $policy->minVerified)) {
                $protected[] = $row['id']; continue;
            }
            $candidates[] = ['id'=>$row['id'],'bytes'=>$row['bytes'],'reasons'=>$reasons];
            --$count; $bytes -= $row['bytes']; $reclaim += $row['bytes'];
            if ($row['verified']) --$verified;
        }
        return ['enabled'=>$policy->enabled,'candidates'=>$candidates,'protected'=>$protected,'reclaim_bytes'=>$reclaim,'remaining_count'=>$count,'remaining_bytes'=>$bytes,'remaining_verified'=>$verified,'targets_met'=>$count <= $policy->maxCount && $bytes <= $policy->maxBytes && !$protected];
    }
}
