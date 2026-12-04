<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->boolean('pins_enabled')->default(true)->after('banned_at');
        });

        DB::table('devices')
            ->where('device_hash', hash('sha256', 'kostaa-import:aktualnitenovini'))
            ->update([
                'pins_enabled' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('pins_enabled');
        });
    }
};
