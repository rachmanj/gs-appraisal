<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'division_id', 'year', 'source_year_id', 'from_year', 'payload', 'row_counts',
    'created_by', 'restored_at', 'restored_by',
])]
class YearSnapshot extends Model
{
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'source_year_id' => 'integer',
            'from_year' => 'integer',
            'payload' => 'array',
            'row_counts' => 'array',
            'restored_at' => 'datetime',
        ];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function restoredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }
}
