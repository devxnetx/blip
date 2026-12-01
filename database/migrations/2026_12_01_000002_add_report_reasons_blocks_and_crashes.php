<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->string('reason', 32)->nullable()->after('device_hash');
        });

        Schema::create('device_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('blocker_hash', 64);
            $table->string('blocked_hash', 64);
            $table->timestamps();

            $table->unique(['blocker_hash', 'blocked_hash']);
        });

        Schema::create('crash_reports', function (Blueprint $table) {
            $table->id();
            $table->string('device_hash', 64)->nullable();
            $table->string('platform', 40)->nullable();
            $table->string('message', 500);
            $table->text('stack')->nullable();
            $table->boolean('fatal')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crash_reports');
        Schema::dropIfExists('device_blocks');
        Schema::table('reports', function (Blueprint $table) {
            $table->dropColumn('reason');
        });
    }
};
