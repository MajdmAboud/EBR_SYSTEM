<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchReconciliation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Batch reconciliation — comparing the actual output against the expected
 * output and deciding whether the difference falls within the allowed tolerance.
 *
 * All derived values (actual_output fallback, difference, difference_pct,
 * result) are ALWAYS computed server-side from the raw inputs. The user can
 * never submit difference/difference_pct/result as trusted values, so a forged
 * request cannot flip a FLAGGED reconciliation into ACCEPTABLE.
 */
class ReconciliationService
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function store(Batch $batch, array $data, User $user): BatchReconciliation
    {
        if ($batch->status !== Batch::STATUS_QA_REVIEW) {
            throw new \RuntimeException('لا يمكن تسجيل الموازنة إلا أثناء مراجعة QA (qa_review)');
        }

        $input = $this->requireNumber($data, 'input_quantity');
        $output = $this->requireNumber($data, 'output_quantity');
        $waste = $this->nullableNumber($data, 'waste_quantity', 0);
        $expected = $this->requireNumber($data, 'expected_output');
        $tolerance = $this->requireNumber($data, 'allowed_tolerance');

        if ($expected <= 0) {
            throw new \RuntimeException('الكمية المتوقعة يجب أن تكون أكبر من صفر');
        }

        $actualOutput = $this->nullableNumber($data, 'actual_output', null);
        if ($actualOutput === null) {
            $actualOutput = round($output - $waste, 3);
        }
        if ($actualOutput < 0) {
            throw new \RuntimeException('الكمية الفعلية لا يمكن أن تكون سالبة');
        }

        $difference = round($actualOutput - $expected, 3);
        $differencePct = round(($difference / $expected) * 100, 2);
        $result = abs($differencePct) <= $tolerance
            ? BatchReconciliation::RESULT_ACCEPTABLE
            : BatchReconciliation::RESULT_FLAGGED;

        return DB::transaction(function () use ($batch, $user, $input, $output, $waste, $expected, $tolerance, $actualOutput, $difference, $differencePct, $result) {
            $reconciliation = BatchReconciliation::create([
                'batch_id' => $batch->id,
                'input_quantity' => $input,
                'output_quantity' => $output,
                'waste_quantity' => $waste,
                'expected_output' => $expected,
                'allowed_tolerance' => $tolerance,
                'actual_output' => $actualOutput,
                'difference' => $difference,
                'difference_pct' => $differencePct,
                'result' => $result,
                'created_by' => $user->id,
            ]);

            $label = $result === BatchReconciliation::RESULT_ACCEPTABLE ? 'مقبولة' : 'خارج الحدود';
            $this->audit->record(
                $reconciliation,
                'reconciliation_recorded',
                "تسجيل موازنة التشغيلة — النتيجة: {$label} (الفرق {$differencePct}%)",
                [],
                ['result' => $result, 'difference' => $difference, 'difference_pct' => $differencePct],
            );

            return $reconciliation;
        });
    }

    /**
     * Server-side re-computation of the reconciliation decision from the raw
     * stored inputs. The stored result must match this decision; a mismatch
     * means the record was tampered with.
     */
    public function verify(BatchReconciliation $reconciliation): bool
    {
        $expected = (float) $reconciliation->expected_output;
        if ($expected <= 0) {
            return false;
        }

        $tolerance = (float) $reconciliation->allowed_tolerance;
        $difference = round((float) $reconciliation->actual_output - $expected, 3);
        $differencePct = round(($difference / $expected) * 100, 2);
        $result = abs($differencePct) <= $tolerance
            ? BatchReconciliation::RESULT_ACCEPTABLE
            : BatchReconciliation::RESULT_FLAGGED;

        return (float) $reconciliation->difference === $difference
            && (float) $reconciliation->difference_pct === $differencePct
            && $reconciliation->result === $result;
    }

    private function requireNumber(array $data, string $key): float
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '' || ! is_numeric($value) || (float) $value < 0) {
            throw new \RuntimeException("القيمة {$key} مطلوبة ويجب أن تكون رقماً غير سالب");
        }

        return (float) $value;
    }

    private function nullableNumber(array $data, string $key, ?float $default): ?float
    {
        $value = $data[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }

        if (! is_numeric($value) || (float) $value < 0) {
            throw new \RuntimeException("القيمة {$key} يجب أن تكون رقماً غير سالب");
        }

        return (float) $value;
    }
}
