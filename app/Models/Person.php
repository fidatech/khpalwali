<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\Verified;
use App\Support\Names;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One man or woman of the community, living or not. Father, mother and marriages make the tree. */
class Person extends Model
{
    use Audited, SoftDeletes, Verified;

    protected $table = 'people';

    public const RELATIONS = [
        'head' => 'Head of the family', 'wife' => 'Wife', 'husband' => 'Husband', 'son' => 'Son', 'daughter' => 'Daughter',
        'father' => 'Father', 'mother' => 'Mother', 'brother' => 'Brother', 'sister' => 'Sister', 'daughter_in_law' => "Son's wife",
        'grandson' => 'Grandson', 'granddaughter' => 'Granddaughter', 'nephew' => 'Nephew', 'niece' => 'Niece', 'other' => 'Other relative', 'ancestor' => 'Ancestor',
    ];

    /** What a relation says about the gender; the others can be either. */
    public const RELATION_GENDER = [
        'wife' => 'f', 'husband' => 'm', 'son' => 'm', 'daughter' => 'f', 'father' => 'm', 'mother' => 'f', 'brother' => 'm', 'sister' => 'f',
        'daughter_in_law' => 'f', 'grandson' => 'm', 'granddaughter' => 'f', 'nephew' => 'm', 'niece' => 'f',
    ];

    public const GENDERS = ['m' => 'Man', 'f' => 'Woman'];

    public const MARITAL = ['single' => 'Single', 'married' => 'Married', 'widowed' => 'Widowed', 'divorced' => 'Divorced'];

    public const EDUCATION = [
        'none' => 'Cannot read and write', 'reads' => 'Reads and writes', 'madrasa' => 'Madrasa', 'primary' => 'Primary school', 'secondary' => 'Secondary school',
        'high' => 'Finished school (grade 12)', 'institute' => 'Institute (grade 14)', 'bachelor' => 'Bachelor', 'master' => 'Master', 'doctor' => 'Doctorate',
    ];

    public const WORK = [
        'works' => 'Works', 'own' => 'Own business', 'daily' => 'Daily wage work', 'unemployed' => 'Looking for work', 'student' => 'Student',
        'home' => 'Works at home', 'retired' => 'Retired', 'unable' => 'Cannot work', 'child' => 'Child',
    ];

    protected $attributes = ['is_living' => true, 'name_visible' => true, 'relation' => 'other', 'can_help' => false];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['phone' => 'encrypted', 'notes' => 'encrypted', 'name_visible' => 'boolean', 'is_living' => 'boolean', 'can_help' => 'boolean', 'verified_at' => 'datetime',
            'birth_year' => 'integer', 'death_year' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $p) {
            $p->name_key = Names::key($p->name);
            $p->father_key = Names::key($p->fatherName()) ?: null;
        });
        static::created(fn (self $p) => $p->forceFill(['code' => 'P-'.str_pad((string) $p->id, 6, '0', STR_PAD_LEFT)])->saveQuietly());
    }

    public function needsNewLook(): array
    {
        return ['name', 'gender', 'father_id', 'mother_id', 'father_name', 'grandfather_name', 'clan_id', 'family_id', 'birth_year', 'is_living', 'death_year'];
    }

    public function auditPrivate(): array
    {
        return ['phone', 'notes', 'name', 'name_key', 'father_name', 'father_key', 'grandfather_name'];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function clan(): BelongsTo
    {
        return $this->belongsTo(Clan::class)->withTrashed();
    }

    public function father(): BelongsTo
    {
        return $this->belongsTo(self::class, 'father_id');
    }

    public function mother(): BelongsTo
    {
        return $this->belongsTo(self::class, 'mother_id');
    }

    /** Marriages of a man; a woman's are in marriagesAsWife. */
    public function marriagesAsHusband(): HasMany
    {
        return $this->hasMany(Marriage::class, 'husband_id');
    }

    public function marriagesAsWife(): HasMany
    {
        return $this->hasMany(Marriage::class, 'wife_id');
    }

    public function marriages(): HasMany
    {
        return $this->gender === 'm' ? $this->marriagesAsHusband() : $this->marriagesAsWife();
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, $this->gender === 'm' ? 'father_id' : 'mother_id')->orderByRaw('birth_year is null')->orderBy('birth_year')->orderBy('id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->clanIds();

        return $ids === null ? $query : $query->whereIn($this->getTable().'.clan_id', $ids);
    }

    /** People whose name this user may search for and read. */
    public function scopeNameOpenTo(Builder $query, User $user): Builder
    {
        return $user->can('women.view') ? $query
            : $query->where(fn ($q) => $q->where('gender', 'm')->orWhere('name_visible', true)->orWhere('created_by', $user->id));
    }

    public function nameOpenTo(?User $viewer): bool
    {
        return $this->gender === 'm' || $this->name_visible
            || ($viewer && (($viewer->can('women.view') && $viewer->mayOpenClan($this->clan_id)) || $viewer->id === $this->created_by));
    }

    /** The name, or for a woman who keeps hers private "Wife of Ahmad" / "Daughter of Ahmad". */
    public function shownName(?User $viewer = null): string
    {
        $viewer ??= auth()->user();
        if ($this->nameOpenTo($viewer)) {
            return $this->name;
        }
        $husband = $this->marriagesAsWife->first(fn (Marriage $m) => ! $m->ended)?->husband;
        if ($husband) {
            return __('Wife of :name', ['name' => $husband->name]);
        }

        return $this->fatherName() ? __('Daughter of :name', ['name' => $this->fatherName()]) : __('Woman').' '.$this->code;
    }

    public function fatherName(): ?string
    {
        return ($this->father_id ? $this->father?->name : null) ?: $this->father_name;
    }

    public function initials(?User $viewer = null): string
    {
        return $this->nameOpenTo($viewer ?? auth()->user()) ? mb_substr(trim($this->name), 0, 1) : '•';
    }

    /** Years of life in the calendar of the community: "1360", "1310 – 1388". */
    public function years(): string
    {
        return $this->is_living ? fmt_year($this->birth_year) : trim(fmt_year($this->birth_year).' – '.fmt_year($this->death_year));
    }

    public function age(): ?int
    {
        return $this->is_living && $this->birth_year ? max(0, now()->year - $this->birth_year) : null;
    }

    /** The audit log never holds a name of a member, only the code. */
    public function auditLabel(): string
    {
        return (string) ($this->code ?? 'P-'.$this->getKey());
    }
}
