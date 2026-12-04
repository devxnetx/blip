<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('settings')->where('key', 'import_bilet_enabled')->exists()) {
            $now = now();

            DB::table('settings')->insert([
                'key' => 'import_bilet_enabled',
                'value' => '0',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'import_bilet_enabled')->delete();
    }
};
