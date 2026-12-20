<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('area_town', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('town_id')->constrained()->cascadeOnDelete();
            $table->unique(['area_id', 'town_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('area_town');
    }
};
