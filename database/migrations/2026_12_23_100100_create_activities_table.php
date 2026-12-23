<?php

declare(strict_types=1);

use App\Support\SeoColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 32);
            $table->string('external_id', 64);
            $table->string('title', 255);
            $table->string('slug', 190)->unique();
            $table->string('category', 32);
            $table->text('summary')->nullable();

            $table->string('image_url', 500)->nullable();
            $table->decimal('rating', 2, 1)->nullable();
            $table->unsignedInteger('review_count')->default(0);
            $table->decimal('price_from', 10, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('booking_url', 1000);

            $table->foreignId('town_id')->constrained('towns')->restrictOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);

            $table->boolean('is_visible')->default(true);
            $table->timestamp('missing_since')->nullable();
            $table->json('locked_fields')->nullable();

            SeoColumns::add($table);
            $table->timestamps();

            $table->unique(['source', 'external_id']);
            $table->index(['category', 'town_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
