<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QcReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function batchInQc(User $user): Batch
    {
        return Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-REV-'.uniqid(),
            'product_id' => Product::first()->id,
            'status' => Batch::STATUS_QC,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $user->id,
        ]);
    }

    private function resultFor(Batch $batch, User $qc): QcResult
    {
        return QcResult::create([
            'batch_id' => $batch->id,
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
            'tested_by' => $qc->id,
            'tested_at' => now(),
        ]);
    }

    public function test_qc_can_review_result(): void
    {
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batchInQc($qc);
        $result = $this->resultFor($batch, $qc);

        $response = $this->actingAs($qc)->post(route('batches.qc.review', [$batch, $result]));

        $response->assertRedirect();
        $this->assertSame($qc->id, $result->fresh()->reviewed_by);
        $this->assertNotNull($result->fresh()->reviewed_at);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => QcResult::class, 'entity_id' => $result->id, 'action' => 'qc_review']);
    }

    public function test_review_stamps_are_never_taken_from_request(): void
    {
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batchInQc($qc);
        $result = $this->resultFor($batch, $qc);

        $this->actingAs($qc)->post(route('batches.qc.review', [$batch, $result]), [
            'reviewed_by' => 999,
            'reviewed_at' => '2030-01-01 00:00:00',
        ]);

        $this->assertSame($qc->id, $result->fresh()->reviewed_by);
        $this->assertNotEquals('2030-01-01 00:00:00', $result->fresh()->reviewed_at?->toDateTimeString());
    }

    public function test_result_cannot_be_reviewed_twice(): void
    {
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batchInQc($qc);
        $result = $this->resultFor($batch, $qc);
        $result->update(['reviewed_by' => $qc->id, 'reviewed_at' => now()]);

        $response = $this->actingAs($qc)->post(route('batches.qc.review', [$batch, $result]));
        $response->assertSessionHas('error');
    }

    public function test_cannot_review_result_of_other_batch(): void
    {
        $qc = $this->user('qc@ebr.local');
        $batchA = $this->batchInQc($qc);
        $batchB = $this->batchInQc($qc);
        $result = $this->resultFor($batchA, $qc);

        $response = $this->actingAs($qc)->post(route('batches.qc.review', [$batchB, $result]));
        $response->assertNotFound();
        $this->assertNull($result->fresh()->reviewed_by);
    }

    public function test_cannot_review_when_batch_not_in_qc(): void
    {
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batchInQc($qc);
        $batch->update(['status' => Batch::STATUS_IN_PROGRESS]);
        $result = $this->resultFor($batch, $qc);

        $response = $this->actingAs($qc)->post(route('batches.qc.review', [$batch, $result]));
        $response->assertSessionHas('error');
        $this->assertNull($result->fresh()->reviewed_by);
    }

    public function test_operator_cannot_review_result(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batchInQc($qc);
        $result = $this->resultFor($batch, $qc);

        $response = $this->actingAs($operator)->post(route('batches.qc.review', [$batch, $result]));
        $response->assertForbidden();
        $this->assertNull($result->fresh()->reviewed_by);
    }
}
