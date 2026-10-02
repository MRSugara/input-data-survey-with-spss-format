<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RespondentField extends Model
{
    protected $fillable = ['survey_id', 'position', 'name'];

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }
}
