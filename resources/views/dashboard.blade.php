<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard | Kasir</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-3">
    <a class="navbar-brand" href="{{ route('dashboard') }}">Kasir</a>
    <div>
        <a class="btn btn-outline-light btn-sm" href="{{ route('pos.index') }}">POS</a>
        <form class="d-inline" method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-outline-light btn-sm">Keluar</button></form>
    </div>
</nav>
<main class="container py-4">
    <h1 class="h3 mb-4">Dashboard</h1>
    <div class="row g-3">
        @foreach([
            'Penjualan hari ini' => 'Rp ' . number_format($salesToday, 0, ',', '.'),
            'Transaksi hari ini' => $transactionsToday,
            'Pendapatan bulan ini' => 'Rp ' . number_format($revenueMonth, 0, ',', '.'),
            'Jumlah produk' => $productCount,
            'Stok hampir habis' => $lowStockCount,
            'Stok habis' => $outOfStockCount,
        ] as $label => $value)
        <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-secondary">{{ $label }}</div><div class="h4 mb-0">{{ $value }}</div></div></div></div>
        @endforeach
    </div>
    <div class="card border-0 shadow-sm mt-4">
        <div class="card-header bg-white">Transaksi terbaru</div>
        <div class="table-responsive"><table class="table mb-0"><thead><tr><th>Nomor</th><th>Kasir</th><th>Total</th><th>Status</th></tr></thead><tbody>
        @forelse($recentSales as $sale)<tr><td>{{ $sale->transaction_number }}</td><td>{{ $sale->cashier?->name }}</td><td>Rp {{ number_format($sale->total, 0, ',', '.') }}</td><td>{{ $sale->status }}</td></tr>@empty<tr><td colspan="4" class="text-center py-4">Belum ada transaksi</td></tr>@endforelse
        </tbody></table></div>
    </div>
</main>
</body>
</html>
