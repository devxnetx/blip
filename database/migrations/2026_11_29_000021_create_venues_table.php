<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('oink_id')->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('url');
            $table->text('description')->nullable();
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('reviews_count')->default(0);
            $table->json('categories');
            $table->string('city')->nullable()->index();
            $table->string('district')->nullable();
            $table->string('address')->nullable();
            $table->string('postal_code', 16)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->json('hours');
            $table->json('photos');
            $table->string('price_level', 8)->nullable();
            $table->json('features');
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('facebook')->nullable();
            $table->string('instagram')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('phone_type', 32)->nullable();
            $table->boolean('phone_visible')->nullable();
            $table->boolean('claimed')->default(false);
            $table->json('operational_status')->nullable();
            $table->json('ranking')->nullable();
            $table->json('ratings');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venues');
    }
};
