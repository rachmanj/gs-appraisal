<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpi_month_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_id')->constrained('kpis')->cascadeOnDelete();
            $table->unsignedTinyInteger('month');
            $table->decimal('realisasi', 14, 4)->nullable();
            $table->unsignedTinyInteger('realisasi_month')->nullable();
            $table->string('raw_value')->nullable();
            $table->text('remarks')->nullable();
            $table->text('legacy_evidence_text')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable();

            $table->unique(['kpi_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_month_values');
    }
};
