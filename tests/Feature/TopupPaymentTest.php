<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\TopupPayment;
use App\Models\User;
use App\Models\BalanceMutation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TopupPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_virtual_account_payment(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);
        Http::fake([
            'https://api.sandbox.midtrans.com/*' => Http::response([
                'status_code' => '201',
                'transaction_status' => 'pending',
                'va_numbers' => [['bank' => 'bca', 'va_number' => '8800123456']],
            ], 201),
        ]);

        $admin = User::factory()->create(['username' => 'admin-va-1', 'role' => 'admin']);
        $student = Student::create([
            'student_number' => 'S-VA-1', 'name' => 'Adit', 'classroom' => 'X-A',
            'status' => 'active', 'balance' => 0, 'daily_limit' => 50000,
        ]);

        $response = $this->actingAs($admin)->post(route('students.topup-payment', $student), [
            'amount' => 75000,
            'bank' => 'bca',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('topup_payments', [
            'student_id' => $student->id,
            'amount' => 75000,
            'virtual_account' => '8800123456',
            'status' => 'pending',
        ]);
    }

    public function test_midtrans_webhook_adds_balance_only_once(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);
        $admin = User::factory()->create(['username' => 'admin-va-2', 'role' => 'admin']);
        $student = Student::create([
            'student_number' => 'S-VA-2', 'name' => 'Budi', 'classroom' => 'X-B',
            'status' => 'active', 'balance' => 25000, 'daily_limit' => 50000,
        ]);
        $payment = TopupPayment::create([
            'student_id' => $student->id,
            'order_id' => 'TOPUP-TEST-1',
            'amount' => 75000,
            'payment_method' => 'bca',
            'virtual_account' => '8800123456',
            'status' => 'pending',
        ]);
        $grossAmount = '75000.00';
        $signature = hash('sha512', 'TOPUP-TEST-1' . '200' . $grossAmount . 'sandbox-server-key');
        $payload = [
            'order_id' => 'TOPUP-TEST-1', 'status_code' => '200',
            'gross_amount' => $grossAmount, 'transaction_status' => 'settlement',
            'signature_key' => $signature,
        ];

        $this->postJson('/api/payments/midtrans/notification', $payload)->assertOk();
        $this->postJson('/api/payments/midtrans/notification', $payload)->assertOk();

        $this->assertDatabaseHas('topup_payments', ['id' => $payment->id, 'status' => 'paid']);
        $this->assertSame(100000.0, (float) $student->fresh()->balance);
        $this->assertDatabaseCount('balance_mutations', 1);
    }

    public function test_manual_topup_cannot_exceed_card_balance_limit(): void
    {
        config(['services.sirkah.card_max_balance' => 100000]);
        $admin = User::factory()->create(['username' => 'admin-va-limit', 'role' => 'admin']);
        $student = Student::create([
            'student_number' => 'S-VA-3', 'name' => 'Citra', 'classroom' => 'X-C',
            'status' => 'active', 'balance' => 95000, 'daily_limit' => 10000,
        ]);

        $this->actingAs($admin)->post(route('students.topup', $student), [
            'amount' => 5000,
            'description' => 'Uji batas saldo',
        ])->assertRedirect();
        $this->assertSame(100000.0, (float) $student->fresh()->balance);

        $this->actingAs($admin)->post(route('students.topup', $student), [
            'amount' => 1000,
            'description' => 'Melewati batas saldo',
        ])->assertSessionHasErrors('amount');
        $this->assertSame(100000.0, (float) $student->fresh()->balance);
        $this->assertSame(1, BalanceMutation::count());
    }
}
