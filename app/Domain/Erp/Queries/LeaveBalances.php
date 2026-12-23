<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\LeaveAllowance;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Support\LeaveDays;
use Illuminate\Database\Eloquent\Collection;

/**
 * How much leave people have in a calendar year: what they're given, what
 * they used, what waits for an answer and what's left. A type that uses
 * another's balance (casual leave) takes from both.
 */
class LeaveBalances
{
    public function __construct(private LeaveDays $days) {}

    /**
     * By user, then type; left is null for a type with no limit.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function for(array $userIds, int $year, ?int $exceptRequest = null): array
    {
        /** @var Collection<int, LeaveType> $types */
        $types = LeaveType::query()->orderBy('id')->get()->keyBy('id');
        $allowances = LeaveAllowance::query()->where('year', $year)->whereIn('user_id', $userIds)->get()
            ->keyBy(fn (LeaveAllowance $a) => $a->user_id.'|'.$a->leave_type_id);
        $taken = $this->taken($userIds, $year, $exceptRequest);
        $balances = [];

        foreach ($userIds as $userId) {
            foreach ($types as $type) {
                $allowance = $allowances->get($userId.'|'.$type->id);
                $yearly = $allowance->days ?? $type->yearly_days;
                $adjustment = (float) ($allowance->adjustment ?? 0);
                $used = $waiting = 0;

                foreach ($types as $other) {
                    if ($other->id === $type->id || $other->parent_id === $type->id) {
                        $used += $taken[$userId][$other->id][LeaveStatus::Approved->value] ?? 0;
                        $waiting += $taken[$userId][$other->id][LeaveStatus::Submitted->value] ?? 0;
                    }
                }

                $total = $yearly === null ? null : (float) $yearly + $adjustment;
                $balances[$userId][$type->id] = [
                    'type_id' => $type->id,
                    'yearly' => $yearly === null ? null : (float) $yearly,
                    'adjustment' => $adjustment,
                    'custom' => $allowance !== null && ($allowance->days !== null || $adjustment !== 0.0),
                    'total' => $total,
                    'used' => $used / 2,
                    'waiting' => $waiting / 2,
                    'left' => $total === null ? null : $total - ($used + $waiting) / 2,
                ];
            }

            // No more casual leave than the annual balance has left.
            foreach ($types as $type) {
                $parent = $type->parent_id ? ($balances[$userId][$type->parent_id]['left'] ?? null) : null;
                $own = $balances[$userId][$type->id]['left'];

                if ($parent !== null) {
                    $balances[$userId][$type->id]['left'] = $own === null ? $parent : min($own, $parent);
                }
            }
        }

        return $balances;
    }

    /**
     * Half days by person, type and status.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<int, array<string, int>>>
     */
    private function taken(array $userIds, int $year, ?int $exceptRequest): array
    {
        $taken = [];
        $rows = $this->days->between("{$year}-01-01", "{$year}-12-31", $userIds)
            ->when($exceptRequest, fn ($q) => $q->where('r.id', '!=', $exceptRequest))
            ->groupBy('d.user_id', 'r.leave_type_id', 'r.status')
            ->selectRaw('d.user_id, r.leave_type_id, r.status, SUM(d.halves) as halves')
            ->get();

        foreach ($rows as $row) {
            $taken[(int) $row->user_id][(int) $row->leave_type_id][(string) $row->status] = (int) $row->halves;
        }

        return $taken;
    }
}
