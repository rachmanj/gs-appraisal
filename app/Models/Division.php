<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name'])]
class Division extends Model
{
    /**
     * @return HasMany<AppraisalYear, $this>
     */
    public function appraisalYears(): HasMany
    {
        return $this->hasMany(AppraisalYear::class);
    }
}
