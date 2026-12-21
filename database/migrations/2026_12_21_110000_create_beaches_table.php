<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beaches', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 140)->unique();
            $table->string('name', 120);
            $table->foreignId('town_id')->constrained()->restrictOnDelete();
            $table->string('county', 32);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->boolean('is_visible')->default(true);
            $table->foreignId('merged_into_id')->nullable()->constrained('beaches')->nullOnDelete();
            $table->decimal('assign_radius_miles', 4, 2)->default(1.00);
            $table->json('assign_keywords')->nullable();
            $table->string('nws_office', 3)->nullable();
            $table->unsignedSmallInteger('nws_grid_x')->nullable();
            $table->unsignedSmallInteger('nws_grid_y')->nullable();
            $table->string('nws_zone', 8)->nullable();
            $table->string('nws_station', 8)->nullable();
            $table->timestamp('nws_linked_at')->nullable();
            $table->string('tide_station', 16)->nullable();
            $table->string('water_temp_station', 16)->nullable();
            $table->char('uv_zip', 5)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beaches');
    }
};
