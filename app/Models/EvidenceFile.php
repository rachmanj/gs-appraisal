<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'kpi_id',
    'month',
    'original_name',
    'stored_path',
    'mime',
    'size',
    'uploaded_by',
    'uploaded_at',
    'deleted_at',
    'deleted_by',
])]
class EvidenceFile extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'size' => 'integer',
            'uploaded_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function kpi(): BelongsTo
    {
        return $this->belongsTo(Kpi::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
