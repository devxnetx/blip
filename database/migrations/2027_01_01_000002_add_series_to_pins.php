<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The films of one festival, or the dates of one play. They keep their own pins and share one card in a list.
        Schema::table('pins', function (Blueprint $table): void {
            $table->string('series_key', 40)->nullable()->index();
            $table->string('series_name', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pins', function (Blueprint $table): void {
            $table->dropIndex(['series_key']);
            $table->dropColumn(['series_key', 'series_name']);
        });
    }
};
