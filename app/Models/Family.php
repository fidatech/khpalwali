<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\Verified;
use App\Support\Need;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A household: the people who live from one purse, with one head. */
class Family extends Model
{
    use Audited, SoftDeletes, Verified;

    /** Read only by those who may see contacts. */
    public const PRIVATE = ['address', 'phone', 'whatsapp', 'notes'];

    protected $guarded = [];

    protected function casts(): array
    {
        return array_fill_keys(self::PRIVATE, 'encrypted') + ['verified_at' => 'datetime', 'consent_on' => 'date', 'need_expires_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::created(fn (self $f) => $f->forceFill(['code' => 'F-'.str_pad((string) $f->id, 5, '0', STR_PAD_LEFT)])->saveQuietly());
    }

    public function needsNewLook(): array
    {
        return ['clan_id', 'head_id', 'country', 'province', 'district'];
    }

    public function auditPrivate(): array
    {
        return self::PRIVATE;
    }

    public function clan(): BelongsTo
    {
        return $this->belongsTo(Clan::class)->withTrashed();
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'head_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(Person::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(NeedCheck::class);
    }

    /** The families a user may open in the register. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->clanIds();

        return $ids === null ? $query : $query->whereIn($this->getTable().'.clan_id', $ids);
    }

    /** "Family of Ahmad", without the name when the head is a woman whose name is private. */
    public function label(?User $viewer = null): string
    {
        return $this->head ? __('Family of :name', ['name' => $this->head->shownName($viewer)]) : __('Family').' '.$this->code;
    }

    public function place(): string
    {
        return implode(' · ', array_filter([$this->district, $this->province ? __($this->province) : null, $this->country !== 'Afghanistan' ? __($this->country) : null]));
    }

    /** The level that counts today: a check that has expired does not. */
    public function needNow(): ?string
    {
        return $this->need_level && $this->need_expires_on && $this->need_expires_on->toDateString() < today_iso() ? null : $this->need_level;
    }

    public function needLabel(): string
    {
        $now = $this->needNow();

        return $now ? __(Need::LEVELS[$now]) : ($this->need_level ? __('Check again') : __('Not checked'));
    }
}
