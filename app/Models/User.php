<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/** A person who signs in to one community. With a branch he works only with that branch and the ones under it. */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /** The role that may do everything. It cannot be edited or removed. */
    public const ADMIN_ROLE = 'Administrator';

    protected $fillable = ['name', 'email', 'password', 'is_active', 'calendar', 'locale', 'clan_id', 'person_id'];

    protected $hidden = ['password', 'remember_token'];

    /** @var array<int, list<int>> branches already worked out in this request */
    private array $clans = [];

    public function clan(): BelongsTo
    {
        return $this->belongsTo(Clan::class)->withTrashed();
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return list<int>|null the branches he may work with; null means all of them */
    public function clanIds(): ?array
    {
        return $this->clan_id ? ($this->clans[$this->clan_id] ??= Clan::withUnder($this->clan_id)) : null;
    }

    public function mayOpenClan(?int $id): bool
    {
        return $this->clanIds() === null || in_array($id, $this->clanIds(), true);
    }

    /** One or two capital letters for the avatar, e.g. "Ahmad Karimi" gives "AK". */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(fn (string $word) => mb_substr($word, 0, 1), array_slice($words, 0, 2));

        return mb_strtoupper(implode('', $letters)) ?: '?';
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ADMIN_ROLE);
    }

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_active' => 'boolean', 'clan_id' => 'integer', 'person_id' => 'integer'];
    }
}
