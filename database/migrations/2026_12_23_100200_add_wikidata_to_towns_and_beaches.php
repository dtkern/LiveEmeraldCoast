<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wikidata ids on towns and beaches, so their Wikimedia Commons picture
 * can be found, and on all three subjects the time the pictures import
 * last looked one up.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['towns', 'beaches'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('wikidata', 20)->nullable();
                $table->timestamp('wikimedia_checked_at')->nullable();
            });
        }

        Schema::table('places', function (Blueprint $table): void {
            $table->timestamp('wikimedia_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $table): void {
            $table->dropColumn('wikimedia_checked_at');
        });

        foreach (['towns', 'beaches'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn(['wikidata', 'wikimedia_checked_at']);
            });
        }
    }
};
