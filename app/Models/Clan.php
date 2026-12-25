<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A branch of the tribe (khel, shakha). A branch may sit under another branch. */
class Clan extends Model
{
    use Audited, SoftDeletes;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function families(): HasMany
    {
        return $this->hasMany(Family::class);
    }

    /** The name in the language of the screen. */
    public function label(): string
    {
        return (text_dir() === 'rtl' ? $this->name_local : null) ?: $this->name;
    }

    /** @return list<int> this branch and every branch under it */
    public static function withUnder(int $id): array
    {
        $ids = [$id];
        $level = [$id];
        while ($level) {
            $level = static::whereIn('parent_id', $level)->whereNotIn('id', $ids)->pluck('id')->all();
            array_push($ids, ...$level);
        }

        return $ids;
    }

    /** From the main branch down to this one: "Babar Khail / Akhtar Khail". */
    public function path(): string
    {
        $names = [$this->label()];
        for ($up = $this->parent; $up && count($names) < 30; $up = $up->parent) {
            array_unshift($names, $up->label());
        }

        return implode(' / ', $names);
    }

    /**
     * Every branch a user may work with, in the order of the tree: each with its depth, its full path and the ids
     * of itself and all branches under it. One question to the database, however deep the tribe goes.
     *
     * @return \Illuminate\Support\Collection<int, array{clan: self, depth: int, path: string, ids: list<int>}>
     */
    public static function tree(User $user): \Illuminate\Support\Collection
    {
        $all = static::query()->get()->sortBy(fn (self $c) => mb_strtolower($c->label()))->keyBy('id');
        // a branch whose parent was deleted stands at the top, so it is never lost
        $under = $all->groupBy(fn (self $c) => $c->parent_id && $all->has($c->parent_id) ? $c->parent_id : 0);
        $rows = collect();
        $walk = function (self $c, int $depth, string $path) use (&$walk, $under, $rows): array {
            $path = $path === '' ? $c->label() : $path.' / '.$c->label();
            $rows[$c->id] = ['clan' => $c, 'depth' => $depth, 'path' => $path, 'ids' => [$c->id]];
            $ids = [$c->id];
            foreach ($under[$c->id] ?? [] as $child) {
                array_push($ids, ...$walk($child, $depth + 1, $path));
            }
            $rows[$c->id] = ['ids' => $ids] + $rows[$c->id];

            return $ids;
        };
        if ($user->clan_id && $all->has($user->clan_id)) {
            $walk($all[$user->clan_id], 0, '');
        } elseif (! $user->clan_id) {
            foreach ($under[0] ?? [] as $top) {
                $walk($top, 0, '');
            }
        }

        return $rows;
    }

    /** @return array<int, string> branches a user may work with, for pick lists: "Babar Khail / Akhtar Khail" */
    public static function options(User $user): array
    {
        return static::tree($user)->filter(fn (array $row) => $row['clan']->is_active)->map(fn (array $row) => $row['path'])->all();
    }
}
