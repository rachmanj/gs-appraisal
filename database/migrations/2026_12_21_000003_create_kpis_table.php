<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_id')->constrained('appraisal_years')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('kpi_categories')->cascadeOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->text('plan_activity');
            $table->string('satuan')->nullable();
            $table->string('indikator')->nullable();
            $table->decimal('target_number', 14, 4)->nullable();
            $table->unsignedTinyInteger('target_month')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpis');
    }
};
