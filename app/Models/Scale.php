<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Scale extends Model
{
    protected $fillable = ['survey_id', 'position', 'name', 'variable', 'categories'];

    protected function casts(): array
    {
        return [
            'categories' => 'array',
        ];
    }

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position');
    }

    /**
     * Kategori untuk satu skor total: kategori dengan batas bawah tertinggi yang masih
     * tidak melebihi skor. Mengembalikan indeks kategori (mulai 0) atau null.
     */
    public function categoryIndex(?float $total): ?int
    {
        if ($total === null) {
            return null;
        }

        $index = null;

        foreach ($this->categories ?? [] as $i => $category) {
            if ($total >= (float) $category['min']) {
                $index = $i;
            }
        }

        return $index;
    }
}
