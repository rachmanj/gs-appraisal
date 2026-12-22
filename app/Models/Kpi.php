<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'year_id', 'category_id', 'sort', 'plan_activity', 'satuan', 'indikator',
    'target_number', 'target_month', 'annual_realisasi', 'is_annual', 'is_active',
])]
class Kpi extends Model
{
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'target_number' => 'decimal:4',
            'target_month' => 'integer',
            'annual_realisasi' => 'float',
            'is_annual' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(AppraisalYear::class, 'year_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(KpiCategory::class, 'category_id');
    }

    public function monthValues(): HasMany
    {
        return $this->hasMany(KpiMonthValue::class, 'kpi_id');
    }

    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(EvidenceFile::class, 'kpi_id');
    }
}
