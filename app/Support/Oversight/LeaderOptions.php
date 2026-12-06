<?php

namespace App\Support\Oversight;

use App\Models\Leader;
use Illuminate\Database\Eloquent\Builder;

/**
 * Leader search for the "Assign leader" picker. Read only. An Overseer only
 * finds leaders in their own churches (OversightScope).
 */
class LeaderOptions
{
    /** @return array<int, string> leader id => "Name (username)" */
    public static function search(string $search, int $limit = 25): array
    {
        $search = trim($search);
        if ($search === '') {
            return [];
        }

        $like = '%'.addcslashes($search, '%_\\').'%';

        return OversightScope::constrainLeaders(Leader::query())
            ->where('is_active', true)
            ->with('member:id,first_name,last_name')
            ->where(fn (Builder $q) => $q
                ->where('username', 'like', $like)
                ->orWhereHas('member', fn (Builder $m) => $m
                    ->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhereRaw(self::fullName().' like ?', [$like])))
            ->limit($limit)
            ->get()
            ->mapWithKeys(fn (Leader $leader) => [$leader->id => self::name($leader)])
            ->all();
    }

    private static function fullName(): string
    {
        return Leader::query()->getConnection()->getDriverName() === 'sqlite'
            ? "first_name || ' ' || last_name"
            : "CONCAT(first_name, ' ', last_name)";
    }

    public static function label(int $leaderId): ?string
    {
        $leader = OversightScope::constrainLeaders(Leader::query())->with('member:id,first_name,last_name')->find($leaderId);

        return $leader ? self::name($leader) : null;
    }

    private static function name(Leader $leader): string
    {
        $name = $leader->member ? trim($leader->member->first_name.' '.$leader->member->last_name) : '';

        return $name !== '' ? $name : (string) $leader->username;
    }
}
