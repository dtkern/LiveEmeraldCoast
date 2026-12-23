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
        Schema::create('places', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 32);
            $table->string('category', 32);
            $table->string('name', 160);
            $table->string('slug', 190)->unique();

            $table->string('osm_type', 8)->nullable();
            $table->unsignedBigInteger('osm_id')->nullable();

            $table->json('cuisine')->nullable();
            $table->string('brand', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('website', 500)->nullable();
            $table->string('opening_hours', 255)->nullable();
            $table->string('wikidata', 20)->nullable();
            $table->string('google_place_id', 255)->nullable();
            $table->text('description')->nullable();

            $table->foreignId('town_id')->constrained('towns')->restrictOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);

            $table->foreignId('main_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignId('claimed_by_id')->nullable()->constrained('users')->restrictOnDelete();

            $table->boolean('is_visible')->default(true);
            $table->timestamp('missing_since')->nullable();
            $table->timestamp('hidden_by_reports_at')->nullable();
            $table->json('locked_fields')->nullable();

            SeoColumns::add($table);
            $table->timestamps();

            $table->unique(['osm_type', 'osm_id']);
            $table->index(['category', 'town_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('places');
    }
};
