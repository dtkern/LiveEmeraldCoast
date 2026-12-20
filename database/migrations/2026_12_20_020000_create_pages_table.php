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
        Schema::create('pages', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 32);
            $table->string('slug', 140)->nullable()->unique();
            $table->string('title', 160);
            $table->json('sections');
            $table->string('status', 32)->default('draft');
            $table->string('subject_type', 64)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->boolean('show_in_nav')->default(false);
            $table->string('nav_label', 40)->nullable();
            $table->smallInteger('nav_position')->default(0);
            $table->string('sponsored_by', 120)->nullable();
            $table->timestamp('published_at')->nullable();
            SeoColumns::add($table);
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id']);
            $table->index(['status', 'show_in_nav']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
    }
};
