<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('water_quality_sites', function (Blueprint $table): void {
            $table->id();
            $table->string('station_id', 32)->unique();
            $table->string('name', 120);
            $table->string('county', 32);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->boolean('is_active');
            $table->string('results_url', 500);
            $table->timestamp('missing_since')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('water_quality_sites');
    }
};
