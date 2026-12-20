<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('path', 255);
            $table->json('variants');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->string('alt', 200)->nullable();
            $table->string('source', 32);
            $table->string('license', 100)->nullable();
            $table->string('credit', 200)->nullable();
            $table->string('credit_url', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
