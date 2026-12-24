<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('divisions', function (Blueprint $table) {
            $table->json('hero_departments')->nullable();
        });

        DB::table('divisions')
            ->where('code', 'ACC_IT')
            ->whereNull('hero_departments')
            ->update(['hero_departments' => json_encode(['Accounting', 'Information Technology'])]);
    }

    public function down(): void
    {
        Schema::table('divisions', function (Blueprint $table) {
            $table->dropColumn('hero_departments');
        });
    }
};
