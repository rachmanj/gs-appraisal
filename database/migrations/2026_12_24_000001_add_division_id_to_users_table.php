<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('division_id')->nullable()->after('role')->constrained('divisions')->nullOnDelete();
        });

        $accItId = DB::table('divisions')->where('code', 'ACC_IT')->value('id');

        if ($accItId !== null) {
            DB::table('users')
                ->where('role', '!=', 'admin')
                ->whereNull('division_id')
                ->update(['division_id' => $accItId]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('division_id');
        });
    }
};
