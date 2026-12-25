<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One check of how much help a family needs: two visits by two people, and the shura when they disagree. */
class NeedCheck extends Model
{
    use Audited;

    public const OPEN = 'open';

    public const DECIDING = 'deciding';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::OPEN => 'Visits under way', self::DECIDING => 'Waits for the shura', self::DONE => 'Finished', self::CANCELLED => 'Cancelled'];

    protected $attributes = ['status' => self::OPEN];

    protected $guarded = [];

    protected $casts = ['finished_at' => 'datetime', 'expires_on' => 'date', 'decision_note' => 'encrypted', 'reason' => 'encrypted'];

    public function auditPrivate(): array
    {
        return ['decision_note', 'reason'];
    }

    public function auditLabel(): string
    {
        return 'Need check '.$this->id.' of F-'.str_pad((string) $this->family_id, 5, '0', STR_PAD_LEFT);
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class)->withTrashed();
    }

    public function visits(): HasMany
    {
        return $this->hasMany(NeedVisit::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function isRunning(): bool
    {
        return in_array($this->status, [self::OPEN, self::DECIDING], true);
    }
}
