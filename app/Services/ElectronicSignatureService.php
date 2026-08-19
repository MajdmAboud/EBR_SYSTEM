<?php

namespace App\Services;

use App\Exceptions\DuplicateSignatureException;
use App\Models\Batch;
use App\Models\BatchReview;
use App\Models\BatchStepExecution;
use App\Models\Deviation;
use App\Models\ElectronicSignature;
use App\Models\QcResult;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Electronic Signature — contextual, role-bound, workflow-aware signatures.
 *
 * Every signature is created through this service only. The service derives
 * nothing from the HTTP request: signature type, signable type/id and batch are
 * passed from the actual operation, the user comes from the authenticated
 * session, and the password is re-verified server-side with Hash::check.
 *
 * Signature type / role / permission / context matrix:
 *
 *   execution        -> Operator, batches.execute, BatchStepExecution (in_progress)
 *   qc               -> QC,        batches.qc,        QcResult            (qc)
 *   approval         -> QA,        batches.review,    BatchReview         (qa_review)
 *   rejection        -> QA,        batches.review,    BatchReview         (qa_review)
 *   deviation_closure-> QA,        deviations.manage, Deviation           (any batch state)
 *   batch_closure    -> QA,        batches.review,    Batch               (approved)
 *
 * The Administrator role is deliberately absent from every row: admin is
 * technical/system administration only and must never produce manufacturing,
 * QC or QA signatures even though it holds broad permissions.
 *
 * Duplicates are prevented twice: a context-scoped service check
 * (batch + user + type + signable) before insert, and the existing database
 * unique index (batch_id, user_id, signature_type) as a second line of
 * defence. Every successful signature produces a single "sign" audit event.
 */
class ElectronicSignatureService
{
    private const TYPE_RULES = [
        ElectronicSignature::TYPE_EXECUTION => [
            'roles' => ['operator'],
            'permission' => 'batches.execute',
            'signable' => [BatchStepExecution::class],
            'statuses' => [Batch::STATUS_IN_PROGRESS],
        ],
        ElectronicSignature::TYPE_QC => [
            'roles' => ['qc'],
            'permission' => 'batches.qc',
            'signable' => [QcResult::class],
            'statuses' => [Batch::STATUS_QC],
        ],
        ElectronicSignature::TYPE_APPROVAL => [
            'roles' => ['qa'],
            'permission' => 'batches.review',
            'signable' => [BatchReview::class],
            'statuses' => [Batch::STATUS_QA_REVIEW],
        ],
        ElectronicSignature::TYPE_REJECTION => [
            'roles' => ['qa'],
            'permission' => 'batches.review',
            'signable' => [BatchReview::class],
            'statuses' => [Batch::STATUS_QA_REVIEW],
        ],
        ElectronicSignature::TYPE_DEVIATION_CLOSURE => [
            'roles' => ['qa'],
            'permission' => 'deviations.manage',
            'signable' => [Deviation::class],
            'statuses' => null,
        ],
        ElectronicSignature::TYPE_BATCH_CLOSURE => [
            'roles' => ['qa'],
            'permission' => 'batches.review',
            'signable' => [Batch::class],
            'statuses' => [Batch::STATUS_APPROVED],
        ],
    ];

    private const DEFAULT_PURPOSES = [
        ElectronicSignature::TYPE_EXECUTION => 'توقيع تنفيذ خطوة عمل',
        ElectronicSignature::TYPE_QC => 'توقيع مراجعة نتائج الجودة',
        ElectronicSignature::TYPE_APPROVAL => 'توقيع اعتماد التشغيلة',
        ElectronicSignature::TYPE_REJECTION => 'توقيع رفض التشغيلة',
        ElectronicSignature::TYPE_DEVIATION_CLOSURE => 'توقيع إغلاق انحراف',
        ElectronicSignature::TYPE_BATCH_CLOSURE => 'توقيع إغلاق السجل',
    ];

    public function __construct(private readonly AuditTrailService $audit) {}

    /**
     * Create a contextual electronic signature. Throws \RuntimeException on any
     * failed validation and DuplicateSignatureException when the operation was
     * already signed.
     */
    public function create(
        string $signatureType,
        Model $signable,
        Batch $batch,
        User $user,
        string $password,
        ?string $purpose = null,
        ?string $ipAddress = null,
    ): ElectronicSignature {
        $rules = self::TYPE_RULES[$signatureType] ?? null;
        if ($rules === null) {
            throw new \RuntimeException('نوع التوقيع غير معروف');
        }

        $this->assertSignableType($rules['signable'], $signable);
        $this->assertRole($rules['roles'], $user);
        $this->assertPermission($rules['permission'], $user);
        $this->assertPassword($password, $user);
        $this->assertContext($signable, $batch);
        $this->assertWorkflowState($rules['statuses'], $batch);
        $this->assertNoDuplicate($signatureType, $signable, $batch, $user);

        $purpose = trim((string) $purpose) !== '' ? $purpose : (self::DEFAULT_PURPOSES[$signatureType] ?? null);

        try {
            return DB::transaction(function () use ($signatureType, $signable, $batch, $user, $purpose, $ipAddress) {
                $signature = ElectronicSignature::create([
                    'user_id' => $user->getKey(),
                    'batch_id' => $batch->getKey(),
                    'signature_type' => $signatureType,
                    'name' => $user->name,
                    'purpose' => $purpose,
                    'ip_address' => $ipAddress,
                    'signed_at' => now(),
                    'signable_type' => $signable->getMorphClass(),
                    'signable_id' => $signable->getKey(),
                ]);

                $this->audit->record(
                    $signature,
                    'sign',
                    'توقيع إلكتروني: '.$signatureType
                    .' (سياق: '.class_basename($signable).' #'.$signable->getKey()
                    .' — تشغيلة #'.$batch->getKey().')'
                    .(trim((string) $purpose) !== '' ? ' — '.$purpose : ''),
                );
                Log::info('electronic_signature.created', [
                    'id' => $signature->id,
                    'batch_id' => $batch->getKey(),
                    'type' => $signatureType,
                    'user_id' => $user->getKey(),
                    'signable' => $signable->getMorphClass().'#'.$signable->getKey(),
                ]);

                return $signature;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                Log::warning('electronic_signature.duplicate', ['type' => $signatureType, 'batch_id' => $batch->getKey(), 'user_id' => $user->getKey()]);

                throw new DuplicateSignatureException('التوقيع مسجل مسبقاً لهذه العملية');
            }

            throw $e;
        }
    }

    /**
     * Whether the signable is a legitimate context for the signature type.
     */
    private function assertSignableType(array $allowed, Model $signable): void
    {
        if (! in_array($signable::class, $allowed, true)) {
            throw new \RuntimeException('سياق التوقيع غير صالح لهذا النوع');
        }
    }

    /**
     * The role is enforced server-side from the matrix — a broad permission or
     * a manipulated request can never promote the actor to another role.
     */
    private function assertRole(array $roles, User $user): void
    {
        if (! $user->hasRole($roles)) {
            throw new \RuntimeException('غير مخول لهذا النوع من التوقيع');
        }
    }

    private function assertPermission(string $permission, User $user): void
    {
        if (! $user->hasPermission($permission)) {
            throw new \RuntimeException('الصلاحية المطلوبة لهذا التوقيع غير متوفرة');
        }
    }

    /**
     * Password re-authentication: the acting user must prove knowledge of the
     * current password before the signature is recorded.
     */
    private function assertPassword(string $password, User $user): void
    {
        if (! Hash::check($password, $user->getAuthPassword())) {
            throw new \RuntimeException('كلمة المرور غير صحيحة');
        }
    }

    /**
     * The signable must belong to the given batch (or BE the batch for the
     * batch closure type). A signature can never cross batch boundaries.
     */
    private function assertContext(Model $signable, Batch $batch): void
    {
        if ($signable instanceof Batch) {
            if ((int) $signable->getKey() !== (int) $batch->getKey()) {
                throw new \RuntimeException('سياق التوقيع لا يخص نفس السجل');
            }

            return;
        }

        if ((int) $signable->getAttribute('batch_id') !== (int) $batch->getKey()) {
            throw new \RuntimeException('سياق التوقيع لا يخص نفس السجل');
        }
    }

    /**
     * The batch must be in a workflow state that allows this signature type.
     */
    private function assertWorkflowState(?array $statuses, Batch $batch): void
    {
        if ($statuses !== null && ! in_array($batch->status, $statuses, true)) {
            throw new \RuntimeException('لا يمكن التوقيع إلا في المرحلة المناسبة من السجل');
        }
    }

    /**
     * Context-scoped duplicate prevention: the exact same operation
     * (batch + user + type + signable) may only be signed once.
     */
    private function assertNoDuplicate(string $signatureType, Model $signable, Batch $batch, User $user): void
    {
        $exists = ElectronicSignature::where('batch_id', $batch->getKey())
            ->where('user_id', $user->getKey())
            ->where('signature_type', $signatureType)
            ->where('signable_type', $signable->getMorphClass())
            ->where('signable_id', $signable->getKey())
            ->exists();

        if ($exists) {
            throw new DuplicateSignatureException('التوقيع مسجل مسبقاً لهذه العملية');
        }
    }
}
