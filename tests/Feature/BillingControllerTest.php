<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_resident_partial_payments_require_confirmation_and_securely_serve_proofs(): void
    {
        Storage::fake('local');
        [$kosId, $invoiceId, $owner, $resident] = $this->createBillingSetup();

        $paymentId = $this->actingAs($resident)
            ->post("/api/kos/{$kosId}/my/invoices/{$invoiceId}/pay", [
                'amount' => 400000,
                'proof' => UploadedFile::fake()->image('transfer.jpg'),
            ])
            ->assertCreated()
            ->json('data.id');
        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'kos_id' => $kosId,
            'type' => 'payment',
            'title' => 'Pembayaran menunggu konfirmasi · Kos Pembayaran',
            'link' => "/kos/{$kosId}/billing",
        ]);

        $proofName = DB::table('payments')->where('id', $paymentId)->value('proof_url');
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\.jpg\z/', $proofName);
        Storage::disk('local')->assertExists('payment-proofs/'.$proofName);
        $proofResponse = $this->get("/api/kos/{$kosId}/payments/{$paymentId}/proof");
        $proofResponse
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheControl = (string) $proofResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);
        $this->getJson("/api/kos/{$kosId}/payments")
            ->assertForbidden();
        $this->getJson("/api/kos/{$kosId}/my/payments")
            ->assertOk()
            ->assertJsonPath('data.0.has_proof', true)
            ->assertJsonPath('data.0.status', 'pending');
        $this->actingAs($owner)
            ->getJson("/api/kos/{$kosId}/my/payments")
            ->assertForbidden();
        $this->actingAs($owner)
            ->get("/kos/{$kosId}/billing")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Billing'));
        $this->actingAs($resident)
            ->get("/kos/{$kosId}/billing")
            ->assertForbidden();

        $this->actingAs($owner)
            ->getJson("/api/kos/{$kosId}/payments")
            ->assertOk()
            ->assertJsonPath('data.0.has_proof', true)
            ->assertJsonPath('data.0.status', 'pending');
        $this->postJson("/api/kos/{$kosId}/payments/{$paymentId}/confirm", [])
            ->assertNoContent();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'status' => 'partial',
        ]);
        $this->getJson("/api/kos/{$kosId}/invoices")
            ->assertOk()
            ->assertJsonPath('data.0.paid', 400000)
            ->assertJsonPath('data.0.remaining', 600000);
        $this->postJson("/api/kos/{$kosId}/payments/{$paymentId}/confirm", [])
            ->assertStatus(409);

        $this->actingAs($resident)
            ->post("/api/kos/{$kosId}/my/invoices/{$invoiceId}/pay", [
                'amount' => 600000,
                'proof' => UploadedFile::fake()->image('last-payment.jpg'),
            ])
            ->assertCreated();
        $secondPaymentId = (int) DB::table('payments')->orderByDesc('id')->value('id');
        $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/payments/{$secondPaymentId}/confirm", [])
            ->assertNoContent();
        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'status' => 'paid',
        ]);
    }

    public function test_payment_proof_and_payment_actions_are_scoped_to_the_kos_and_resident(): void
    {
        Storage::fake('local');
        [$kosId, $invoiceId, $owner, $resident] = $this->createBillingSetup();
        $paymentId = $this->actingAs($resident)
            ->post("/api/kos/{$kosId}/my/invoices/{$invoiceId}/pay", [
                'amount' => 100000,
                'proof' => UploadedFile::fake()->image('transfer.jpg'),
            ])
            ->assertCreated()
            ->json('data.id');
        $otherResident = User::factory()->create();

        $this->actingAs($otherResident)
            ->get("/api/kos/{$kosId}/payments/{$paymentId}/proof")
            ->assertForbidden();
        $this->getJson("/api/kos/{$kosId}/payments")
            ->assertForbidden();
        $this->actingAs($owner)
            ->postJson('/api/kos/99999/payments/'.$paymentId.'/confirm', [])
            ->assertForbidden();
    }

    public function test_invoice_adjustments_follow_manager_and_owner_approval_rules(): void
    {
        [$kosId, $invoiceId, $owner] = $this->createBillingSetup();
        $manager = User::factory()->create();
        DB::table('kos_members')->insert([
            'kos_id' => $kosId,
            'user_id' => $manager->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);

        $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/invoices/{$invoiceId}/adjust", [
                'type' => 'reduce',
                'amount' => 100000,
                'reason' => 'Diskon langsung pemilik',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $pendingAdjustmentId = $this->actingAs($manager)
            ->postJson("/api/kos/{$kosId}/invoices/{$invoiceId}/adjust", [
                'type' => 'reduce',
                'amount' => 100000,
                'reason' => 'Permintaan diskon',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->json('data.id');

        $this->getJson("/api/kos/{$kosId}/adjustments?status=pending")
            ->assertOk()
            ->assertJsonPath('data.0.id', $pendingAdjustmentId)
            ->assertJsonPath('data.0.reason', 'Permintaan diskon');
        $this->postJson("/api/kos/{$kosId}/adjustments/{$pendingAdjustmentId}/decide", [
            'approve' => true,
        ])->assertForbidden();

        $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/adjustments/{$pendingAdjustmentId}/decide", [
                'approve' => true,
            ])
            ->assertNoContent();
        $this->getJson("/api/kos/{$kosId}/invoices")
            ->assertOk()
            ->assertJsonPath('data.0.reduced', 200000)
            ->assertJsonPath('data.0.remaining', 800000);

        $this->actingAs($manager)
            ->postJson("/api/kos/{$kosId}/invoices/{$invoiceId}/adjust", [
                'type' => 'extend',
                'promised_date' => '2026-11-10',
                'reason' => 'Menunggu gajian',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'promised_date' => '2026-11-10',
        ]);
    }

    public function test_cash_payment_updates_invoice_and_invoice_generation_is_idempotent(): void
    {
        [$kosId, $invoiceId, $owner] = $this->createBillingSetup();
        $this->actingAs($owner)
            ->post("/api/kos/{$kosId}/invoices/{$invoiceId}/cash", [
                'amount' => 200000,
                'note' => 'Tunai sebagian',
                'proof' => UploadedFile::fake()->image('bukti.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'partial']);

        [$kosId, , $owner] = $this->createBillingSetup(withInvoice: false);
        $this->actingAs($owner)
            ->postJson("/api/kos/{$kosId}/invoices/generate", ['period' => '2026-12'])
            ->assertOk()
            ->assertJsonPath('data.created', 1);
        $this->postJson("/api/kos/{$kosId}/invoices/generate", ['period' => '2026-12'])
            ->assertOk()
            ->assertJsonPath('data.created', 0);
        $this->assertDatabaseHas('invoices', [
            'kos_id' => $kosId,
            'period' => '2026-12-01',
            'due_date' => '2026-12-05',
            'amount' => 1000000,
        ]);
    }

    public function test_resident_cannot_pay_more_than_the_remaining_invoice_balance(): void
    {
        [$kosId, $invoiceId, , $resident] = $this->createBillingSetup();

        $this->actingAs($resident)
            ->post("/api/kos/{$kosId}/my/invoices/{$invoiceId}/pay", [
                'amount' => 1000001,
                'proof' => UploadedFile::fake()->image('too-much.jpg'),
            ])
            ->assertUnprocessable();
        $this->assertDatabaseCount('payments', 0);
    }

    /**
     * @return array{int, int|null, User, User}
     */
    private function createBillingSetup(bool $withInvoice = true): array
    {
        $kosId = (int) DB::table('kos')->insertGetId([
            'name' => 'Kos Pembayaran',
            'slug' => 'kos-pembayaran-'.bin2hex(random_bytes(3)),
            'address' => 'Jl. Bayar 1',
            'city' => 'Bandung',
            'gender_type' => 'campur',
            'status' => 'verified',
            'is_listed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $owner = User::factory()->create();
        $resident = User::factory()->create();
        DB::table('kos_members')->insert([
            [
                'kos_id' => $kosId,
                'user_id' => $owner->id,
                'role' => 'owner',
                'created_at' => now(),
            ],
            [
                'kos_id' => $kosId,
                'user_id' => $resident->id,
                'role' => 'resident',
                'created_at' => now(),
            ],
        ]);
        $typeId = (int) DB::table('room_types')->insertGetId([
            'kos_id' => $kosId,
            'name' => 'Standar',
            'price_monthly' => 1000000,
            'created_at' => now(),
        ]);
        $roomId = (int) DB::table('rooms')->insertGetId([
            'kos_id' => $kosId,
            'room_type_id' => $typeId,
            'number' => 'A1',
            'status' => 'occupied',
            'created_at' => now(),
        ]);
        $tenancyId = (int) DB::table('tenancies')->insertGetId([
            'kos_id' => $kosId,
            'room_id' => $roomId,
            'user_id' => $resident->id,
            'start_date' => '2026-11-01',
            'lease_type' => 'monthly',
            'due_day' => 5,
            'monthly_price' => 1000000,
            'deposit_amount' => 0,
            'deposit_status' => 'none',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $invoiceId = null;
        if ($withInvoice) {
            $invoiceId = (int) DB::table('invoices')->insertGetId([
                'kos_id' => $kosId,
                'tenancy_id' => $tenancyId,
                'period' => '2026-11-01',
                'amount' => 1000000,
                'due_date' => '2026-11-05',
                'created_at' => now(),
            ]);
        }

        return [$kosId, $invoiceId, $owner, $resident];
    }
}
