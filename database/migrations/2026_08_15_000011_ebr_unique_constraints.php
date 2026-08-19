<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P10 — Database Uniqueness Hardening (2026-08-15).
 *
 * Enforces the domain invariant "one row per (entity, child) per batch" at the
 * database level for the four tables whose services previously had no
 * duplicate exists-check:
 *
 *   batch_materials(batch_id, raw_material_id)   one material row per batch
 *   batch_equipment(batch_id, equipment_id)      one equipment row per batch
 *   workflow_steps(batch_id, step_number)        one template step per number
 *   line_clearances(batch_id)                    1:1 with the batch
 *
 * Every composite index LEADS with batch_id so the index still supports the
 * batch_id foreign key (avoids MySQL error 1553). The pre-migration read-only
 * duplicate audit reported zero duplicates in ebr_db, so the constraints are
 * applied without any data cleanup.
 *
 * Deliberately NOT constrained (multiple historical rows are legitimate in the
 * current business model):
 *   batch_reviews(batch_id)          re-review after on_hold bounce
 *   batch_reconciliations(batch_id)  re-record; latestOfMany() is authoritative
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('batch_materials', function (Blueprint $table) {
            $table->unique(['batch_id', 'raw_material_id'], 'batch_materials_batch_material_unique');
        });

        Schema::table('batch_equipment', function (Blueprint $table) {
            $table->unique(['batch_id', 'equipment_id'], 'batch_equipment_batch_equipment_unique');
        });

        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->unique(['batch_id', 'step_number'], 'workflow_steps_batch_step_unique');
        });

        Schema::table('line_clearances', function (Blueprint $table) {
            $table->unique('batch_id', 'line_clearances_batch_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('line_clearances', function (Blueprint $table) {
            $table->dropUnique('line_clearances_batch_unique');
        });

        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->dropUnique('workflow_steps_batch_step_unique');
        });

        Schema::table('batch_equipment', function (Blueprint $table) {
            $table->dropUnique('batch_equipment_batch_equipment_unique');
        });

        Schema::table('batch_materials', function (Blueprint $table) {
            $table->dropUnique('batch_materials_batch_material_unique');
        });
    }
};
