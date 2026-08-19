<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P9.5 — make signature uniqueness contextual.
 *
 * The historical UNIQUE(batch_id, user_id, signature_type) is too narrow now
 * that signatures are context-bound via signable_type/signable_id: the same QA
 * may legitimately close two different deviations on the same batch. Replace it
 * with the contextual unique index. A short explicit index name is used because
 * the auto-generated name exceeds MySQL's 64-character identifier limit.
 *
 * Ordering matters: the batch_id foreign key requires an index with batch_id as
 * its leftmost column (MySQL error 1553 otherwise), so the new contextual
 * unique index — which is also batch_id-leading — is created BEFORE the
 * historical unique index is dropped. down() reverses in the same order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('electronic_signatures', function (Blueprint $table) {
            $table->unique(
                ['batch_id', 'user_id', 'signature_type', 'signable_type', 'signable_id'],
                'electronic_signatures_contextual_unique'
            );
        });

        Schema::table('electronic_signatures', function (Blueprint $table) {
            $table->dropUnique('electronic_signatures_batch_id_user_id_signature_type_unique');
        });
    }

    public function down(): void
    {
        Schema::table('electronic_signatures', function (Blueprint $table) {
            $table->unique(
                ['batch_id', 'user_id', 'signature_type'],
                'electronic_signatures_batch_id_user_id_signature_type_unique'
            );
        });

        Schema::table('electronic_signatures', function (Blueprint $table) {
            $table->dropUnique('electronic_signatures_contextual_unique');
        });
    }
};
