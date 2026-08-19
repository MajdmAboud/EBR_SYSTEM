<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P6 — deviation review stage documentation. The review step records the
     * reviewer and their notes so the lifecycle (investigation → resolution →
     * review → closure) is traceable in both status and data.
     */
    public function up(): void
    {
        Schema::table('deviations', function (Blueprint $table) {
            $table->text('review_notes')->nullable()->after('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('deviations', function (Blueprint $table) {
            $table->dropColumn('review_notes');
        });
    }
};
