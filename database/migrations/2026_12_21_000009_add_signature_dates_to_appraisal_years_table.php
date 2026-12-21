<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appraisal_years', function (Blueprint $table) {
            $table->date('manager_signed_date')->nullable()->after('gm_operation_name');
            $table->date('gm_operation_signed_date')->nullable()->after('manager_signed_date');
            $table->date('finance_director_signed_date')->nullable()->after('gm_operation_signed_date');
            $table->date('operation_director_signed_date')->nullable()->after('finance_director_signed_date');
        });
    }

    public function down(): void
    {
        Schema::table('appraisal_years', function (Blueprint $table) {
            $table->dropColumn([
                'manager_signed_date',
                'gm_operation_signed_date',
                'finance_director_signed_date',
                'operation_director_signed_date',
            ]);
        });
    }
};
