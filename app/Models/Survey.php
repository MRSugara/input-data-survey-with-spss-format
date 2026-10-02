<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Survey extends Model
{
    protected $fillable = ['name'];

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
}
