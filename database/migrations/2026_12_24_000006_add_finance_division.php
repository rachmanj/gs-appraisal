<?php

use App\Models\Division;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $division = Division::firstOrCreate(
            ['code' => 'FIN'],
            ['name' => 'FINANCE', 'hero_departments' => ['Finance']],
        );

        if ($division->hero_departments === null) {
            $division->update(['hero_departments' => ['Finance']]);
        }
    }

    public function down(): void
    {
        $division = Division::where('code', 'FIN')->first();

        if ($division !== null && ! $division->appraisalYears()->exists()) {
            $division->delete();
        }
    }
};
