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
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 220)->unique();
            $table->string('title', 200);
            $table->text('description')->nullable();

            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('end_is_estimated')->default(false);
            $table->boolean('is_all_day')->default(false);
            $table->string('status', 32)->default('scheduled');

            $table->string('venue_name', 160)->nullable();
            $table->string('address', 255)->nullable();
            $table->foreignId('town_id')->constrained('towns')->restrictOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);

            $table->string('url', 500)->nullable();
            $table->foreignId('image_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('image_url', 500)->nullable();
            $table->string('price_text', 80)->nullable();

            $table->string('import_source', 32)->nullable();
            $table->string('external_id', 191)->nullable();
            $table->foreignId('submitted_by_id')->nullable()->constrained('users')->restrictOnDelete();

            $table->string('review_status', 32)->default('approved');
            $table->string('review_note', 500)->nullable();
            $table->timestamp('reviewed_at')->nullable();

            $table->boolean('is_visible')->default(true);
            $table->timestamp('missing_since')->nullable();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('events')->nullOnDelete();
            $table->json('locked_fields')->nullable();

            SeoColumns::add($table);
            $table->timestamps();

            $table->unique(['import_source', 'external_id']);
            $table->index('starts_at');
            $table->index('ends_at');
            $table->index(['town_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
