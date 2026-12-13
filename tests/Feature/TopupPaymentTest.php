<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\TopupPayment;
use App\Models\User;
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
            'amount' => 100000,
            'bank' => 'bca',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('topup_payments', [
            'student_id' => $student->id,
            'amount' => 100000,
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
            'amount' => 100000,
            'payment_method' => 'bca',
            'virtual_account' => '8800123456',
            'status' => 'pending',
        ]);
        $grossAmount = '100000.00';
        $signature = hash('sha512', 'TOPUP-TEST-1' . '200' . $grossAmount . 'sandbox-server-key');
        $payload = [
            'order_id' => 'TOPUP-TEST-1', 'status_code' => '200',
            'gross_amount' => $grossAmount, 'transaction_status' => 'settlement',
            'signature_key' => $signature,
        ];

        $this->postJson('/api/payments/midtrans/notification', $payload)->assertOk();
        $this->postJson('/api/payments/midtrans/notification', $payload)->assertOk();

        $this->assertDatabaseHas('topup_payments', ['id' => $payment->id, 'status' => 'paid']);
        $this->assertSame(125000.0, (float) $student->fresh()->balance);
        $this->assertDatabaseCount('balance_mutations', 1);
    }
}
