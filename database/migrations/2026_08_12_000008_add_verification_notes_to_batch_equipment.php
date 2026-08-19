<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P2: equipment verification rejection reason (minimum necessary).
     */
    public function up(): void
    {
        Schema::table('batch_equipment', function (Blueprint $table) {
            $table->text('verification_notes')->nullable()->after('verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('batch_equipment', function (Blueprint $table) {
            $table->dropColumn('verification_notes');
        });
    }
};
