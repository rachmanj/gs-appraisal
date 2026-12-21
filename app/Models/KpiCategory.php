<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['year_id', 'name', 'sort'])]
class KpiCategory extends Model
{
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
        ];
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(AppraisalYear::class, 'year_id');
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(Kpi::class, 'category_id');
    }
}
