<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every Facebook event that was looked at, also those that did not become a pin. None is paid for twice.
        Schema::create('facebook_reads', function (Blueprint $table): void {
            $table->string('external_id', 40)->primary();
            $table->timestamp('starts_at')->nullable();
            $table->string('outcome', 20);
            $table->timestamps();
            $table->index('updated_at');
        });

        // The whole span of an event whose source has one page for each day.
        Schema::table('pins', function (Blueprint $table): void {
            $table->timestamp('run_starts_at')->nullable();
            $table->timestamp('run_ends_at')->nullable();
        });

        Setting::put('import_facebook_enabled', '1');
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_reads');
        Schema::table('pins', function (Blueprint $table): void {
            $table->dropColumn(['run_starts_at', 'run_ends_at']);
        });
    }
};
