<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Marriage extends Model
{
    use Audited;

    protected $guarded = [];

    protected $casts = ['ended' => 'boolean', 'year' => 'integer'];

    public function husband(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'husband_id');
    }

    public function wife(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'wife_id');
    }

    public function auditLabel(): string
    {
        return 'P-'.$this->husband_id.' + P-'.$this->wife_id;
    }
}
