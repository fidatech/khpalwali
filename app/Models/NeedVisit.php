<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one visitor saw. The other visitor never sees it before he has sent his own. */
class NeedVisit extends Model
{
    protected $guarded = [];

    protected $casts = ['answers' => 'encrypted:array', 'visited_on' => 'date', 'submitted_at' => 'datetime', 'score' => 'integer'];

    public function check(): BelongsTo
    {
        return $this->belongsTo(NeedCheck::class, 'need_check_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
