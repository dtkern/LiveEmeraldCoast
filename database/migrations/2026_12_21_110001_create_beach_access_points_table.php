<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beach_access_points', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 32);
            $table->string('external_id', 64)->nullable();
            $table->foreignId('beach_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('area_name', 160)->nullable();
            $table->string('access_number', 16)->nullable();
            $table->boolean('is_regional')->nullable();
            $table->string('address', 255)->nullable();
            $table->string('county', 32);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->boolean('has_parking')->nullable();
            $table->boolean('parking_fee')->nullable();
            $table->boolean('has_restrooms')->nullable();
            $table->boolean('has_showers')->nullable();
            $table->boolean('has_walkover')->nullable();
            $table->boolean('is_ada')->nullable();
            $table->boolean('has_lifeguard')->nullable();
            $table->boolean('allows_dogs')->nullable();
            $table->unsignedSmallInteger('parking_spaces')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->timestamp('missing_since')->nullable();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('beach_access_points')->nullOnDelete();
            $table->json('locked_fields')->nullable();
            $table->timestamps();

            $table->unique(['source', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beach_access_points');
    }
};
