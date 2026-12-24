<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A delivery's home area becomes a RESTRICT foreign key like the rest: every
 * issue already keeps a row per area, so an area that was ever mailed can't
 * be deleted anyway, and the key keeps old deliveries pointing at an area.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->foreign('home_area_id')->references('id')->on('areas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->dropForeign(['home_area_id']);
        });
    }
};
