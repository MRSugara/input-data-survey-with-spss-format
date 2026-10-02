<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    public const TYPE_CHOICE = 'choice';

    public const TYPE_NUMBER = 'number';

    public const TYPE_TEXT = 'text';

    protected $fillable = ['survey_id', 'position', 'section', 'text', 'has_other', 'multiple', 'type', 'variable', 'scale_id'];

    // Soal lama dan soal yang dibuat tanpa menyebut jenis adalah pilihan ganda.
    protected $attributes = ['type' => self::TYPE_CHOICE];

    protected function casts(): array
    {
        return [
            'has_other' => 'boolean',
            'multiple' => 'boolean',
        ];
    }

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(Option::class)->orderBy('position');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    public function scale(): BelongsTo
    {
        return $this->belongsTo(Scale::class);
    }

    public function isChoice(): bool
    {
        return $this->type === self::TYPE_CHOICE;
    }
}
