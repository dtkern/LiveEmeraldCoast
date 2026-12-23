<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The category pages (AdCategories keys) a category sponsor ad shows on;
 * null or empty: every category page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('house_ads', function (Blueprint $table): void {
            $table->json('categories')->nullable()->after('area_ids');
        });
    }

    public function down(): void
    {
        Schema::table('house_ads', function (Blueprint $table): void {
            $table->dropColumn('categories');
        });
    }
};
