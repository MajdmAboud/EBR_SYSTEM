<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Professional EBR enhancements — P0: domain model.
     */
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->string('qualification_status')->default('not_qualified')->after('calibration_due_date')->index();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->json('qc_requirements')->nullable()->after('description');
        });

        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->decimal('acceptance_min', 12, 3)->nullable()->after('instructions');
            $table->decimal('acceptance_max', 12, 3)->nullable()->after('acceptance_min');
            $table->json('ipc_requirements')->nullable()->after('acceptance_max');
        });

        Schema::table('batch_materials', function (Blueprint $table) {
            $table->decimal('theoretical_quantity', 12, 3)->nullable()->after('lot_number');
            $table->decimal('tolerance', 8, 2)->nullable()->after('theoretical_quantity');
            $table->string('verification_status')->default('pending')->after('tolerance')->index();
            $table->foreignId('verified_by')->nullable()->after('verification_status')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->after('verified_by');
            $table->decimal('required_quantity', 12, 3)->nullable()->after('verified_at');
            $table->decimal('actual_quantity', 12, 3)->nullable()->after('required_quantity');
            $table->decimal('difference', 12, 3)->nullable()->after('actual_quantity');
            $table->decimal('difference_pct', 8, 2)->nullable()->after('difference');
            $table->foreignId('dispensed_by')->nullable()->after('difference_pct')->constrained('users')->nullOnDelete();
            $table->timestamp('dispensed_at')->nullable()->after('dispensed_by');
        });

        Schema::table('batch_equipment', function (Blueprint $table) {
            $table->string('verification_status')->default('pending')->after('usage_date')->index();
            $table->foreignId('verified_by')->nullable()->after('verification_status')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->after('verified_by');
        });

        Schema::table('batches', function (Blueprint $table) {
            $table->json('snapshot')->nullable()->after('notes');
        });

        Schema::table('qc_results', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->after('tested_at')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });

        Schema::table('deviations', function (Blueprint $table) {
            $table->nullableMorphs('relatable');
            $table->text('investigation_notes')->nullable()->after('resolution_notes');
            $table->foreignId('reviewed_by')->nullable()->after('investigation_notes')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->foreignId('closed_by')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable()->after('closed_by');
        });

        Schema::table('electronic_signatures', function (Blueprint $table) {
            $table->nullableMorphs('signable');
        });

        Schema::create('batch_step_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->foreignId('workflow_step_id')->nullable()->constrained('workflow_steps')->nullOnDelete();
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->decimal('input_quantity', 12, 3)->nullable();
            $table->decimal('output_quantity', 12, 3)->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->decimal('temperature', 8, 2)->nullable();
            $table->foreignId('equipment_id')->nullable()->constrained('equipment')->nullOnDelete();
            $table->decimal('actual_value', 12, 3)->nullable();
            $table->string('validation_status')->default('within')->index();
            $table->text('input_notes')->nullable();
            $table->text('output_notes')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['batch_id', 'workflow_step_id']);
        });

        Schema::create('line_clearances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->string('status')->default('pending')->index();
            $table->json('checklist')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('ipc_controls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->foreignId('workflow_step_id')->nullable()->constrained('workflow_steps')->nullOnDelete();
            $table->string('parameter');
            $table->decimal('target', 12, 3)->nullable();
            $table->decimal('min_value', 12, 3)->nullable();
            $table->decimal('max_value', 12, 3)->nullable();
            $table->decimal('actual_value', 12, 3)->nullable();
            $table->string('result')->default('pass')->index();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('performed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['batch_id', 'workflow_step_id']);
        });

        Schema::create('batch_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->string('status')->default('in_review')->index();
            $table->string('decision')->nullable();
            $table->text('notes')->nullable();
            $table->json('review_summary')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('batch_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->decimal('input_quantity', 12, 3)->nullable();
            $table->decimal('output_quantity', 12, 3)->nullable();
            $table->decimal('waste_quantity', 12, 3)->nullable();
            $table->decimal('expected_output', 12, 3)->nullable();
            $table->decimal('allowed_tolerance', 8, 2)->default(0);
            $table->decimal('actual_output', 12, 3)->nullable();
            $table->decimal('difference', 12, 3)->nullable();
            $table->decimal('difference_pct', 8, 2)->nullable();
            $table->string('result')->default('acceptable')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('batch_reconciliations');
        Schema::dropIfExists('batch_reviews');
        Schema::dropIfExists('ipc_controls');
        Schema::dropIfExists('line_clearances');
        Schema::dropIfExists('batch_step_executions');

        Schema::table('electronic_signatures', function (Blueprint $table) {
            $table->dropMorphs('signable');
        });

        Schema::table('deviations', function (Blueprint $table) {
            $table->dropForeign(['closed_by']);
            $table->dropForeign(['reviewed_by']);
            $table->dropMorphs('relatable');
            $table->dropColumn(['investigation_notes', 'reviewed_by', 'reviewed_at', 'closed_by', 'closed_at']);
        });

        Schema::table('qc_results', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);
            $table->dropColumn(['reviewed_by', 'reviewed_at']);
        });

        Schema::table('batches', function (Blueprint $table) {
            $table->dropColumn('snapshot');
        });

        Schema::table('batch_equipment', function (Blueprint $table) {
            $table->dropForeign(['verified_by']);
            $table->dropColumn(['verification_status', 'verified_by', 'verified_at']);
        });

        Schema::table('batch_materials', function (Blueprint $table) {
            $table->dropForeign(['dispensed_by']);
            $table->dropForeign(['verified_by']);
            $table->dropColumn([
                'theoretical_quantity', 'tolerance', 'verification_status', 'verified_by', 'verified_at',
                'required_quantity', 'actual_quantity', 'difference', 'difference_pct', 'dispensed_by', 'dispensed_at',
            ]);
        });

        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->dropColumn(['acceptance_min', 'acceptance_max', 'ipc_requirements']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('qc_requirements');
        });

        Schema::table('equipment', function (Blueprint $table) {
            $table->dropColumn('qualification_status');
        });
    }
};
