<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Survey extends Model
{
    public const ROLE_OWNER = 'owner';

    /** Anggota yang boleh mengelola: semua tab kecuali Tim, dan tidak bisa menghapus survei. */
    public const ROLE_MANAGER = 'manager';

    /** Anggota yang hanya boleh menginput jawaban. */
    public const ROLE_ENTRY = 'entry';

    protected $fillable = ['name', 'user_id'];

    protected static function booted(): void
    {
        // Survei yang dibuat saat login otomatis menjadi milik pembuatnya.
        static::creating(function (Survey $survey) {
            $survey->user_id ??= auth()->id();
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'survey_members')->withPivot('role')->withTimestamps();
    }

    /**
     * Survei yang boleh dibuka seorang pengguna: miliknya sendiri atau yang dibagikan kepadanya.
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('user_id', $user->id)
            ->orWhereHas('members', fn (Builder $members) => $members->where('users.id', $user->id)));
    }

    public function roleFor(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if ($this->user_id === $user->id) {
            return self::ROLE_OWNER;
        }

        return $this->members()->where('users.id', $user->id)->first()?->pivot->role;
    }

    /**
     * Kemampuan: "enter" = menginput, "manage" = menyusun soal, melihat hasil, dan mengunduh,
     * "own" = mengatur tim, mengganti nama, dan menghapus survei.
     */
    public function allows(?User $user, string $ability): bool
    {
        $role = $this->roleFor($user);

        return match ($ability) {
            'enter' => $role !== null,
            'manage' => in_array($role, [self::ROLE_OWNER, self::ROLE_MANAGER], true),
            'own' => $role === self::ROLE_OWNER,
            default => false,
        };
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position');
    }

    public function respondents(): HasMany
    {
        return $this->hasMany(Respondent::class)->orderBy('name');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }

    public function respondentFields(): HasMany
    {
        return $this->hasMany(RespondentField::class)->orderBy('position');
    }

    public function scales(): HasMany
    {
        return $this->hasMany(Scale::class)->orderBy('position');
    }

    public function hypotheses(): HasMany
    {
        return $this->hasMany(Hypothesis::class)->orderBy('position');
    }
}
