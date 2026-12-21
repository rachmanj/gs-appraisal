<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'kpi_id', 'month', 'realisasi', 'realisasi_month', 'raw_value', 'remarks',
    'legacy_evidence_text', 'updated_by', 'updated_at',
])]
class KpiMonthValue extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'realisasi' => 'decimal:4',
            'realisasi_month' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    public function kpi(): BelongsTo
    {
        return $this->belongsTo(Kpi::class, 'kpi_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
