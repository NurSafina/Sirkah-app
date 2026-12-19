<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentBalanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_check_balance_using_active_card_token(): void
    {
        $user = User::factory()->create(['username' => 'cashier-balance', 'role' => 'cashier']);
        $student = Student::create([
            'student_number' => 'S-BAL-1',
            'name' => 'Aisyah',
            'classroom' => 'Tahfidz A',
            'card_token' => 'card-token-aisyah',
            'card_code' => 'SIRKAH-000001',
            'card_status' => 'active',
            'status' => 'active',
            'balance' => 42000,
            'daily_limit' => 10000,
        ]);

        Transaction::create([
            'student_id' => $student->id,
            'user_id' => $user->id,
            'transaction_code' => 'TRX-BAL-1',
            'total' => 3000,
            'payment_type' => 'saldo',
            'status' => 'completed',
        ]);

        $this->post(route('student-balance.check'), ['card_token' => 'card-token-aisyah'])
            ->assertOk()
            ->assertSee('Aisyah')
            ->assertSee('Rp 42.000')
            ->assertSee('Rp 3.000')
            ->assertSee('Rp 7.000');
    }

    public function test_inactive_card_cannot_check_balance(): void
    {
        Student::create([
            'student_number' => 'S-BAL-2',
            'name' => 'Budi',
            'classroom' => 'Tahfidz B',
            'card_token' => 'inactive-card-token',
            'card_status' => 'inactive',
            'status' => 'active',
            'balance' => 42000,
            'daily_limit' => 10000,
        ]);

        $this->from(route('student-balance.index'))
            ->post(route('student-balance.check'), ['card_token' => 'inactive-card-token'])
            ->assertRedirect(route('student-balance.index'))
            ->assertSessionHasErrors('card_token');
    }
}
