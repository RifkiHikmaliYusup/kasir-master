<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>POS | Kasir</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-3"><a class="navbar-brand" href="{{ route('dashboard') }}">Kasir</a><a class="btn btn-outline-light btn-sm" href="{{ route('dashboard') }}">Dashboard</a></nav>
<main class="container-fluid py-3">
    @if(session('sale_id'))<div class="alert alert-success">Transaksi berhasil. ID: {{ session('sale_id') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <form method="get" class="mb-3"><div class="input-group"><input class="form-control" name="search" value="{{ request('search') }}" placeholder="Cari nama, SKU, atau barcode"><button class="btn btn-primary">Cari</button></div></form>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="row g-2">
                @forelse($products as $product)
                <div class="col-6 col-md-4 col-xl-3">
                    <button type="button" class="card border-0 shadow-sm w-100 text-start h-100 product" data-id="{{ $product->id }}" data-name="{{ $product->name }}" data-price="{{ $product->price }}">
                        <div class="card-body"><div class="fw-semibold">{{ $product->name }}</div><div class="small text-secondary">{{ $product->sku }}</div><div class="mt-2">Rp {{ number_format($product->price, 0, ',', '.') }}</div><div class="small">Stok {{ $product->stock }}</div></div>
                    </button>
                </div>
                @empty <div class="col-12 text-center py-5 text-secondary">Produk tidak ditemukan</div>@endforelse
            </div>
            {{ $products->links() }}
        </div>
        <div class="col-lg-4">
            <form method="post" action="{{ route('pos.checkout') }}" class="card border-0 shadow-sm p-3" id="checkout">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ now()->format('His') . '-' . bin2hex(random_bytes(8)) }}">
                <h2 class="h5">Keranjang</h2>
                <div id="cart" class="mb-3"></div>
                <input type="hidden" name="discount" value="0">
                <label class="form-label">Metode pembayaran</label>
                <select class="form-control mb-3" name="payment_method"><option value="cash">Tunai</option><option value="qris">QRIS</option><option value="card">Kartu</option></select>
                <label class="form-label">Uang diterima</label>
                <input class="form-control mb-3" name="amount_received" type="number" min="0" step="0.01" required>
                <button class="btn btn-success w-100" type="submit">Proses pembayaran</button>
            </form>
        </div>
    </div>
</main>
<script>
const cart = new Map();
function renderCart() {
    const box = document.getElementById('cart');
    box.innerHTML = '';
    cart.forEach((item, id) => {
        box.insertAdjacentHTML('beforeend', `<div class="d-flex justify-content-between align-items-center border-bottom py-2"><div><div class="fw-semibold">${item.name}</div><small>Rp ${Number(item.price).toLocaleString('id-ID')}</small></div><input class="form-control form-control-sm qty" style="width:70px" data-id="${id}" type="number" min="1" value="${item.quantity}"><input type="hidden" name="items[]" value="${id}"></div>`);
    });
    const ids = [...cart.keys()];
    box.querySelectorAll('.qty').forEach(input => {
        input.addEventListener('change', () => {
            cart.get(Number(input.dataset.id)).quantity = Math.max(1, Number(input.value));
            renderCart();
        });
    });
    document.querySelectorAll('[name="items[]"]').forEach((input, index) => input.outerHTML = `<input type="hidden" name="items[${index}][product_id]" value="${ids[index]}"><input type="hidden" name="items[${index}][quantity]" value="${cart.get(ids[index]).quantity}">`);
}
document.querySelectorAll('.product').forEach(button => button.addEventListener('click', () => {
    const id = Number(button.dataset.id);
    if (cart.has(id)) cart.get(id).quantity++; else cart.set(id, {name: button.dataset.name, price: button.dataset.price, quantity: 1});
    renderCart();
}));
</script>
</body>
</html>
