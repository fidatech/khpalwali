<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record counts as verified only after a second person has looked at it. Whoever wrote it, or
 * changed it last, can never be the one who verifies it; a change of what matters asks for a new look.
 */
trait Verified
{
    public static function bootVerified(): void
    {
        static::creating(function ($model) {
            $model->created_by ??= auth()->id();
            $model->edited_by ??= auth()->id();
        });
        static::updating(function ($model) {
            if ($model->isDirty($model->needsNewLook())) {
                $model->edited_by = auth()->id() ?? $model->edited_by;
                $model->verified_by = null;
                $model->verified_at = null;
            }
        });
    }

    /** @return list<string> boxes whose change asks for a new look */
    abstract public function needsNewLook(): array;

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function mayBeVerifiedBy(User $user): bool
    {
        return ! $this->isVerified() && $user->can('verify.manage')
            && $user->id !== $this->created_by && $user->id !== $this->edited_by;
    }

    public function scopeUnverified(Builder $query): Builder
    {
        return $query->whereNull($this->getTable().'.verified_at');
    }

    public function scopeWaitingFor(Builder $query, User $user): Builder
    {
        $t = $this->getTable();

        return $query->unverified()->visibleTo($user)
            ->where(fn ($q) => $q->whereNull("$t.created_by")->orWhere("$t.created_by", '!=', $user->id))
            ->where(fn ($q) => $q->whereNull("$t.edited_by")->orWhere("$t.edited_by", '!=', $user->id));
    }
}
