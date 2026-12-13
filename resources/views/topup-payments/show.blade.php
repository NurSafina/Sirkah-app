@extends('layouts.app')

@section('title', 'Pembayaran Top-up')

@section('content')
    <div class="card" style="max-width: 680px;">
        <h2>Pembayaran Top-up</h2>
        <p class="muted">Kirim nomor Virtual Account ini kepada wali santri.</p>
        <table>
            <tr><th>Siswa</th><td>{{ $payment->student->name }}</td></tr>
            <tr><th>Nomor Transaksi</th><td>{{ $payment->order_id }}</td></tr>
            <tr><th>Nominal</th><td>Rp {{ number_format($payment->amount, 0, ',', '.') }}</td></tr>
            <tr><th>Bank</th><td>{{ strtoupper($payment->payment_method) }}</td></tr>
            <tr><th>Virtual Account</th><td><strong style="font-size: 20px;">{{ $payment->virtual_account }}</strong></td></tr>
            <tr><th>Status</th><td>{{ strtoupper($payment->status) }}</td></tr>
            <tr><th>Batas Pembayaran</th><td>{{ optional($payment->expired_at)->format('d/m/Y H:i') }}</td></tr>
        </table>
        <a class="btn btn-secondary" href="{{ route('students.index') }}">Kembali ke Data Siswa</a>
    </div>
@endsection
