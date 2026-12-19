<?php

namespace App\Http\Controllers;

use App\Jobs\SendWhatsAppNotification;
use App\Models\AuditLog;
use App\Models\BalanceMutation;
use App\Models\Student;
use App\Models\TopupPayment;
use App\Models\WhatsAppNotification;
use App\Support\PhoneNumber;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class TopupPaymentController extends Controller
{
    public function create(Request $request, Student $student)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:10000', 'max:50000000'],
            'bank' => ['required', 'in:bca,bni,bri,mandiri,permata,cimb'],
        ]);

        $serverKey = config('services.midtrans.server_key');
        if (blank($serverKey)) {
            return back()->withErrors(['payment' => 'Midtrans belum dikonfigurasi. Isi MIDTRANS_SERVER_KEY terlebih dahulu.']);
        }

        $orderId = 'TOPUP-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(5));
        $amount = (int) $data['amount'];
        if ((float) $student->balance + $amount > (float) config('services.sirkah.card_max_balance', 100000)) {
            return back()->withErrors(['amount' => 'Top-up ditolak karena saldo kartu akan melebihi Rp100.000.']);
        }
        $payment = TopupPayment::create([
            'student_id' => $student->id,
            'order_id' => $orderId,
            'amount' => $amount,
            'payment_method' => $data['bank'],
            'status' => 'pending',
            'expired_at' => now()->addHours(24),
        ]);

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(20)
                ->post($this->apiUrl('/v2/charge'), [
                    'payment_type' => 'bank_transfer',
                    'transaction_details' => [
                        'order_id' => $orderId,
                        'gross_amount' => $amount,
                    ],
                    'bank_transfer' => ['bank' => $data['bank']],
                ])
                ->throw()
                ->json();

            $virtualAccount = data_get($response, 'va_numbers.0.va_number')
                ?? data_get($response, 'permata_va_number');

            if (blank($virtualAccount)) {
                throw new \RuntimeException('Midtrans tidak mengembalikan nomor Virtual Account.');
            }

            $payment->update([
                'virtual_account' => $virtualAccount,
                'provider_response' => $response,
            ]);
        } catch (RequestException $exception) {
            $payment->update([
                'status' => 'failed',
                'provider_response' => $exception->response?->json(),
            ]);

            return back()->withErrors(['payment' => $exception->response?->json('error_messages.0') ?? 'Gagal membuat pembayaran Midtrans.']);
        } catch (\Throwable $exception) {
            $payment->update(['status' => 'failed']);
            return back()->withErrors(['payment' => $exception->getMessage()]);
        }

        return redirect()->route('topup-payments.show', $payment);
    }

    public function show(Request $request, TopupPayment $topupPayment)
    {
        abort_unless($request->user()?->isAdmin(), 403);
        return view('topup-payments.show', ['payment' => $topupPayment->load('student')]);
    }

    public function notification(Request $request)
    {
        $payload = $request->all();
        $serverKey = config('services.midtrans.server_key');
        $expectedSignature = hash('sha512', implode('', [
            (string) ($payload['order_id'] ?? ''),
            (string) ($payload['status_code'] ?? ''),
            (string) ($payload['gross_amount'] ?? ''),
            (string) $serverKey,
        ]));

        abort_unless(
            filled($serverKey) && hash_equals($expectedSignature, (string) ($payload['signature_key'] ?? '')),
            403,
            'Signature pembayaran tidak valid.'
        );

        $payment = TopupPayment::where('order_id', $payload['order_id'] ?? '')->first();
        if (! $payment) {
            return response()->json(['message' => 'Pembayaran tidak ditemukan.'], 404);
        }

        $status = $payload['transaction_status'] ?? null;
        if (in_array($status, ['settlement', 'capture'], true)) {
            $this->settle($payment, $payload);
        } elseif ($status === 'expire') {
            $payment->update(['status' => 'expired', 'provider_response' => $payload]);
        } elseif (in_array($status, ['deny', 'cancel'], true)) {
            $payment->update(['status' => 'failed', 'provider_response' => $payload]);
        }

        return response()->json(['success' => true]);
    }

    private function settle(TopupPayment $payment, array $payload): void
    {
        DB::transaction(function () use ($payment, $payload) {
            $payment = TopupPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status === 'paid') {
                return;
            }

            $student = Student::whereKey($payment->student_id)->lockForUpdate()->firstOrFail();
            $before = (float) $student->balance;
            $maximumBalance = (float) config('services.sirkah.card_max_balance', 100000);
            if ($before + (float) $payment->amount > $maximumBalance) {
                $payment->update([
                    'status' => 'failed',
                    'error_message' => 'Saldo kartu akan melebihi batas maksimal Rp ' . number_format($maximumBalance, 0, ',', '.') . '.',
                    'provider_response' => $payload,
                ]);
                return;
            }
            $student->increment('balance', $payment->amount);

            BalanceMutation::create([
                'student_id' => $student->id,
                'user_id' => null,
                'type' => 'topup',
                'amount' => $payment->amount,
                'balance_before' => $before,
                'balance_after' => $before + (float) $payment->amount,
                'description' => 'Top-up otomatis melalui Midtrans',
                'reference_type' => 'topup_payment',
                'reference_id' => $payment->id,
            ]);

            $payment->update([
                'status' => 'paid',
                'paid_at' => now(),
                'provider_response' => $payload,
            ]);

            AuditLog::create([
                'user_id' => null,
                'action' => 'student.topup_paid',
                'auditable_type' => TopupPayment::class,
                'auditable_id' => $payment->id,
                'new_values' => ['student_id' => $student->id, 'amount' => (float) $payment->amount],
                'ip_address' => request()->ip(),
            ]);

            $phone = PhoneNumber::normalize($student->parent_phone);
            if ($phone) {
                $message = "Sirkah - Top Up Berhasil\nSantri: {$student->name}\nNominal: Rp " . number_format($payment->amount, 0, ',', '.') . "\nSaldo sekarang: Rp " . number_format($student->balance, 0, ',', '.');
                $notification = WhatsAppNotification::firstOrCreate([
                    'message_hash' => hash('sha256', $phone . '|' . $message),
                ], [
                    'student_id' => $student->id,
                    'phone_number' => $phone,
                    'message' => $message,
                    'status' => 'pending',
                ]);
                if ($notification->wasRecentlyCreated) {
                    SendWhatsAppNotification::dispatch($notification);
                }
            }
        });
    }

    private function apiUrl(string $path): string
    {
        $base = config('services.midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';

        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}
