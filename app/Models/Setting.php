<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One setting of the community, kept as key and value. */
class Setting extends Model
{
    /** What a new community starts with. Every figure can be changed on the Settings page. */
    public const DEFAULTS = [
        'need_per_person' => '3000',   // AFN one person needs in a month; the community sets its own figure
        'recheck_months' => '6',       // after this many months the need of a family is checked again
    ];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];
}
