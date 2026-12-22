<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ANNUAL_CATEGORIES = ['Audit Rating', 'Cost Performance'];

    public function up(): void
    {
        Schema::table('kpis', function (Blueprint $table) {
            $table->boolean('is_annual')->default(false)->after('annual_realisasi');
        });

        $annualCategoryIds = DB::table('kpi_categories')
            ->whereIn('name', self::ANNUAL_CATEGORIES)
            ->pluck('id');

        if ($annualCategoryIds->isNotEmpty()) {
            DB::table('kpis')
                ->whereIn('category_id', $annualCategoryIds)
                ->update(['is_annual' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('kpis', function (Blueprint $table) {
            $table->dropColumn('is_annual');
        });
    }
};
