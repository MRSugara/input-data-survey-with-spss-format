<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Hypothesis extends Model
{
    public const TEST_SPEARMAN = 'spearman';

    public const TEST_PEARSON = 'pearson';

    public const TEST_CHI_SQUARE = 'chi_square';

    /** Taraf signifikansi: H0 ditolak bila p ≤ alpha. */
    public const ALPHA = 0.05;

    protected $fillable = ['survey_id', 'position', 'statement', 'test', 'x', 'y'];

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }
}
