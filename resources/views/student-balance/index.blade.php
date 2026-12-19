<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cek Saldo Santri - {{ config('app.name', 'Sirkah') }}</title>
    <style>
        :root { color-scheme: light; --navy: #0b1f3a; --blue: #164b82; --line: #d8e3ef; --muted: #64748b; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; padding: 28px 16px; background: #f3f7fb; color: var(--navy); font-family: Arial, sans-serif; }
        .container { width: min(720px, 100%); margin: 0 auto; }
        .brand { text-align: center; margin-bottom: 22px; }
        .brand h1 { margin: 0; font-size: 25px; }
        .brand p { margin: 7px 0 0; color: var(--muted); }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 16px; padding: 24px; box-shadow: 0 12px 30px rgba(11, 31, 58, .08); }
        .form-title { margin: 0 0 7px; font-size: 19px; }
        .hint { margin: 0 0 17px; color: var(--muted); font-size: 14px; }
        label { display: block; font-weight: 700; margin-bottom: 8px; }
        input { width: 100%; border: 1px solid #b9c9da; border-radius: 10px; padding: 13px 14px; font-size: 16px; color: var(--navy); }
        input:focus { outline: 3px solid rgba(22, 75, 130, .14); border-color: var(--blue); }
        button { width: 100%; margin-top: 12px; border: 0; border-radius: 10px; padding: 13px; background: var(--navy); color: #fff; font-size: 16px; font-weight: 700; cursor: pointer; }
        .alert { margin-bottom: 16px; border-radius: 10px; padding: 12px 14px; background: #fff1f2; color: #b42318; font-size: 14px; }
        .result { margin-top: 22px; border-top: 1px solid var(--line); padding-top: 22px; }
        .student-name { margin: 0; font-size: 23px; }
        .student-meta { margin: 6px 0 18px; color: var(--muted); }
        .balance { border-radius: 14px; padding: 20px; background: linear-gradient(135deg, var(--navy), var(--blue)); color: #fff; }
        .balance small { opacity: .8; }
        .balance strong { display: block; margin-top: 5px; font-size: 32px; }
        .stats { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-top: 13px; }
        .stat { border: 1px solid var(--line); border-radius: 11px; padding: 14px; }
        .stat small { display: block; color: var(--muted); margin-bottom: 5px; }
        .stat strong { font-size: 17px; }
        .history { margin-top: 20px; }
        .history h3 { margin: 0 0 10px; font-size: 17px; }
        .history table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .history th, .history td { text-align: left; padding: 10px 6px; border-bottom: 1px solid var(--line); }
        .history th { color: var(--muted); font-weight: 600; }
        .history td:last-child, .history th:last-child { text-align: right; }
        .footer { text-align: center; margin-top: 18px; color: var(--muted); font-size: 12px; }
        @media (max-width: 520px) { .card { padding: 18px; } .stats { grid-template-columns: 1fr; } .balance strong { font-size: 28px; } }
    </style>
</head>
<body>
    <main class="container">
        <header class="brand">
            <h1>Cek Saldo Santri</h1>
            <p>Humaira Quran Center</p>
        </header>

        <section class="card">
            @if ($errors->any())
                <div class="alert">{{ $errors->first() }}</div>
            @endif

            <h2 class="form-title">Scan kartu santri</h2>
            <p class="hint">Gunakan scanner pada barcode kartu, atau masukkan kode kartu lalu tekan cek saldo.</p>
            <form method="POST" action="{{ route('student-balance.check') }}">
                @csrf
                <label for="card_token">Kode barcode kartu</label>
                <input id="card_token" name="card_token" value="{{ old('card_token') }}" placeholder="Scan barcode kartu santri..." autocomplete="off" autofocus required>
                <button type="submit">Cek Saldo</button>
            </form>

            @isset($student)
                <div class="result">
                    <h2 class="student-name">{{ $student->name }}</h2>
                    <p class="student-meta">{{ $student->student_number }}{{ $student->classroom ? ' · ' . $student->classroom : '' }}</p>
                    <div class="balance">
                        <small>Saldo saat ini</small>
                        <strong>Rp {{ number_format((float) $student->balance, 0, ',', '.') }}</strong>
                    </div>
                    <div class="stats">
                        <div class="stat"><small>Belanja hari ini</small><strong>Rp {{ number_format($spentToday, 0, ',', '.') }}</strong></div>
                        <div class="stat"><small>Sisa limit hari ini</small><strong>Rp {{ number_format($remainingToday, 0, ',', '.') }}</strong></div>
                    </div>
                    <div class="history">
                        <h3>5 transaksi terakhir</h3>
                        @if ($recentTransactions->isEmpty())
                            <p class="hint">Belum ada transaksi.</p>
                        @else
                            <table>
                                <thead><tr><th>Waktu</th><th>Nomor</th><th>Total</th></tr></thead>
                                <tbody>
                                @foreach ($recentTransactions as $transaction)
                                    <tr>
                                        <td>{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
                                        <td>{{ $transaction->transaction_code }}</td>
                                        <td>Rp {{ number_format((float) $transaction->total, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            @endisset
        </section>
        <p class="footer">Informasi saldo diperbarui dari sistem kasir secara langsung.</p>
    </main>
</body>
</html>
