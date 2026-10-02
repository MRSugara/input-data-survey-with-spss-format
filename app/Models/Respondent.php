<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Respondent extends Model
{
    protected $fillable = ['survey_id', 'code', 'name', 'extra'];

    protected function casts(): array
    {
        return [
            'extra' => 'array',
        ];
    }

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function response(): HasOne
    {
        return $this->hasOne(Response::class);
    }
}
