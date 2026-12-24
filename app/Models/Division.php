<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'hero_departments'])]
class Division extends Model
{
    protected function casts(): array
    {
        return [
            'hero_departments' => 'array',
        ];
    }

    /**
     * @return HasMany<AppraisalYear, $this>
     */
    public function appraisalYears(): HasMany
    {
        return $this->hasMany(AppraisalYear::class);
    }

    /**
     * @return HasMany<YearSnapshot, $this>
     */
    public function snapshots(): HasMany
    {
        return $this->hasMany(YearSnapshot::class);
    }

    /**
     * @return list<string>
     */
    public function heroDepartmentNames(): array
    {
        $names = [];

        foreach ((array) $this->hero_departments as $name) {
            $name = trim((string) $name);

            if ($name === '') {
                continue;
            }

            $names[] = $name;
        }

        return array_values(array_unique($names));
    }
}
