<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appraisal_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('division_id')->constrained('divisions')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('status')->default('open');
            $table->string('manager_name')->nullable();
            $table->string('finance_director_name')->nullable();
            $table->string('operation_director_name')->nullable();
            $table->string('gm_operation_name')->nullable();
            $table->decimal('bobot_dept', 5, 4)->default(0.9);
            $table->decimal('bobot_audit', 5, 4)->default(0.1);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['division_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_years');
    }
};
