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

    /** @return array<int, string> branches a user may work with, for pick lists */
    public static function options(User $user): array
    {
        return static::query()->where('is_active', true)
            ->when($user->clanIds() !== null, fn ($q) => $q->whereIn('id', $user->clanIds()))
            ->orderBy('name')->get()->mapWithKeys(fn (self $c) => [$c->id => $c->label()])->all();
    }
}
