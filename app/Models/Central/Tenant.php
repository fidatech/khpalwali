<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;

/** One community (a tribe, a village, an association) with its address and its own database. */
class Tenant extends Model
{
    use UsesCentralConnection;

    public const ACTIVE = 'active';

    public const SUSPENDED = 'suspended';

    public const ARCHIVED = 'archived';

    public const STATUSES = [self::ACTIVE => 'Active', self::SUSPENDED => 'Suspended', self::ARCHIVED => 'Archived'];

    protected $guarded = [];

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }
}
