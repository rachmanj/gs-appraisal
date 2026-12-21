<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'division_id', 'year', 'status', 'manager_name', 'finance_director_name',
    'operation_director_name', 'gm_operation_name', 'bobot_dept', 'bobot_audit',
    'manager_signed_date', 'gm_operation_signed_date', 'finance_director_signed_date',
    'operation_director_signed_date', 'archived_at', 'archived_by',
])]
class AppraisalYear extends Model
{
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'bobot_dept' => 'decimal:4',
            'bobot_audit' => 'decimal:4',
            'manager_signed_date' => 'date',
            'gm_operation_signed_date' => 'date',
            'finance_director_signed_date' => 'date',
            'operation_director_signed_date' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(KpiCategory::class, 'year_id');
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(Kpi::class, 'year_id');
    }

    public function changeLogs(): HasMany
    {
        return $this->hasMany(ChangeLog::class, 'year_id');
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
