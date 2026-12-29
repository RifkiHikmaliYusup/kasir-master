import React, { useEffect, useMemo, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { create } from 'zustand';
import axios from 'axios';
import ProductManagement from './Products.jsx';
import {
    Activity, ArrowDown, ArrowUpRight, Bell, Bookmark, Check, ChevronDown, CircleDollarSign,
    Clock3, Coffee, CreditCard, Grid2X2, Home, Minus, MoreHorizontal, Package, Plus,
    LogOut, Printer, Search, Settings, ShoppingBag, ShoppingCart, SlidersHorizontal, Sparkles,
    Trash2, Truck, Wallet, X,
} from 'lucide-react';
import {
    Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis,
} from 'recharts';

const api = axios.create({
    withCredentials: true,
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
});

const useCart = create((set) => ({
    items: [],
    add: (product) => set((state) => {
        const found = state.items.find((item) => item.id === product.id);
        return {
            items: found
                ? state.items.map((item) => item.id === product.id ? { ...item, quantity: Math.min(item.quantity + 1, product.stock) } : item)
                : [...state.items, { ...product, quantity: 1 }],
        };
    }),
    quantity: (id, value) => set((state) => ({
        items: value < 1 ? state.items.filter((item) => item.id !== id) : state.items.map((item) => item.id === id ? { ...item, quantity: Math.min(value, item.stock) } : item),
    })),
    remove: (id) => set((state) => ({ items: state.items.filter((item) => item.id !== id) })),
    clear: () => set({ items: [] }),
}));

const money = (amount) => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
}).format(Number(amount || 0));
const newIdempotencyKey = () => globalThis.crypto?.randomUUID?.()
    || `${Date.now()}-${Math.random().toString(36).slice(2)}`;

function App() {
    const user = window.kasirUser || { name: 'Kasir', role: 'Kasir' };
    const isDashboard = window.location.pathname === '/dashboard';
    const isProducts = window.location.pathname === '/products';
    const [catalog, setCatalog] = useState([]);
    const [categories, setCategories] = useState([]);
    const [selectedCategory, setSelectedCategory] = useState('');
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [storeName, setStoreName] = useState('Kasir');
    const [taxPercent, setTaxPercent] = useState(0);
    const [orderType, setOrderType] = useState('dine-in');
    const [paymentMethod, setPaymentMethod] = useState('cash');
    const [discount, setDiscount] = useState('');
    const [amountReceived, setAmountReceived] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [sale, setSale] = useState(null);
    const [toast, setToast] = useState('');
    const [dashboard, setDashboard] = useState(null);
    const [dateRange, setDateRange] = useState('week');
    const barcodeRef = useRef(null);
    const idempotencyKey = useRef(newIdempotencyKey());
    const items = useCart((state) => state.items);
    const add = useCart((state) => state.add);
    const changeQuantity = useCart((state) => state.quantity);
    const remove = useCart((state) => state.remove);
    const clearCart = useCart((state) => state.clear);

    const subtotal = useMemo(() => items.reduce((sum, item) => sum + Number(item.price) * item.quantity, 0), [items]);
    const discountValue = Math.min(Math.max(0, Number(discount || 0)), subtotal);
    const taxableSubtotal = Math.max(0, subtotal - discountValue);
    const tax = Math.round(taxableSubtotal * Number(taxPercent || 0) / 100);
    const total = taxableSubtotal + tax;
    const itemCount = items.reduce((count, item) => count + item.quantity, 0);

    useEffect(() => {
        if (isDashboard) {
            api.get('/api/dashboard')
                .then(({ data }) => {
                    setDashboard(data);
                    setStoreName(data.store_name || 'Kasir');
                })
                .catch(handleError)
                .finally(() => setLoading(false));
            return;
        }

        if (isProducts) return;

        const timer = window.setTimeout(() => {
            setLoading(true);
            api.get('/api/pos/catalog', {
                params: { search: search || undefined, category_id: selectedCategory || undefined },
            })
                .then(({ data }) => {
                    setCatalog(data.products);
                    setCategories(data.categories);
                    setStoreName(data.store_name || 'Kasir');
                    setTaxPercent(data.tax_percent || 0);
                    setError('');
                })
                .catch(handleError)
                .finally(() => setLoading(false));
        }, search ? 180 : 0);

        return () => window.clearTimeout(timer);
    }, [isDashboard, search, selectedCategory]);

    function handleError(exception) {
        if (exception.response?.status === 401) {
            window.location.assign('/login');
            return;
        }
        const message = exception.response?.data?.message || 'Tidak dapat memuat data. Coba lagi.';
        setError(message);
    }

    function addProduct(product) {
        if (product.stock < 1) return;
        add(product);
        setToast(`${product.name} ditambahkan`);
        window.setTimeout(() => setToast(''), 1800);
    }

    async function scanBarcode(event) {
        event.preventDefault();
        const code = search.trim();
        if (!code) return;
        try {
            const { data } = await api.get('/api/pos/catalog', { params: { search: code } });
            const match = data.products.find((product) => product.barcode === code || product.sku === code);
            if (match) {
                addProduct(match);
                setSearch('');
                setSelectedCategory('');
            } else {
                setError('Barcode tidak ditemukan.');
            }
        } catch (exception) {
            handleError(exception);
        }
    }

    async function checkout(event) {
        event.preventDefault();
        if (!items.length || submitting) return;
        const received = paymentMethod === 'cash' ? Number(amountReceived || 0) : total;
        if (received < total) {
            setError('Uang yang diterima kurang dari total pembayaran.');
            return;
        }
        setSubmitting(true);
        setError('');
        try {
            const { data } = await api.post('/api/pos/checkout', {
                idempotency_key: idempotencyKey.current,
                order_type: orderType,
                payment_method: paymentMethod,
                amount_received: received,
                discount: discountValue,
                items: items.map(({ id, quantity }) => ({ product_id: id, quantity })),
            });
            setSale(data.sale);
            clearCart();
            setDiscount('');
            setAmountReceived('');
            idempotencyKey.current = newIdempotencyKey();
            const refreshed = await api.get('/api/pos/catalog', {
                params: { search: search || undefined, category_id: selectedCategory || undefined },
            });
            setCatalog(refreshed.data.products);
        } catch (exception) {
            handleError(exception);
        } finally {
            setSubmitting(false);
        }
    }

    useEffect(() => {
        function onKeyDown(event) {
            if (event.key === '/' && document.activeElement?.tagName !== 'INPUT') {
                event.preventDefault();
                barcodeRef.current?.focus();
            }
            if (event.key === 'Escape') setSale(null);
        }
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    if (isProducts) {
        return <ProductManagement user={user} />;
    }

    if (isDashboard) {
        return <Dashboard data={dashboard} loading={loading} range={dateRange} setRange={setDateRange} user={user} storeName={storeName} setData={setDashboard} />;
    }

    return (
        <div className="pos-shell">
            <aside className="rail">
                <a className="brand-mark" href="/pos" aria-label="Halaman kasir"><Coffee size={21} strokeWidth={2.2} /></a>
                <div className="rail-links">
                    <a className="rail-link" href="/dashboard" title="Dashboard"><Home size={19} /></a>
                    <a className="rail-link active" href="/pos" title="Point of sale"><Grid2X2 size={19} /></a>
                    <button className="rail-link" type="button" title="Riwayat transaksi" onClick={() => setToast('Riwayat transaksi segera tersedia')}><Clock3 size={19} /></button>
                    {user.role !== 'Kasir' && <a className="rail-link" href="/products" title="Produk"><Package size={19} /></a>}
                </div>
                <div className="rail-bottom">
                    <button className="rail-link" type="button" title="Pengaturan" onClick={() => setToast('Pengaturan segera tersedia')}><Settings size={19} /></button>
                    <div className="avatar" title={user.name}>{(user.name || 'K').slice(0, 1).toUpperCase()}</div>
                    <form method="post" action="/logout"><input type="hidden" name="_token" value={window.csrfToken} /><button className="rail-link" type="submit" title="Keluar"><LogOut size={18} /></button></form>
                </div>
            </aside>

            <main className="catalog-panel">
                <header className="topbar">
                    <div className="store-heading">
                        <div className="eyebrow">{new Intl.DateTimeFormat('id-ID', { dateStyle: 'full' }).format(new Date())}</div>
                        <h1>{storeName}</h1>
                    </div>
                    <form className="search-box" onSubmit={scanBarcode}>
                        <Search size={17} />
                        <input
                            ref={barcodeRef}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Cari menu atau scan barcode..."
                            aria-label="Cari menu atau scan barcode"
                        />
                        <kbd>/</kbd>
                        <button type="button" className="filter-button" title="Filter kategori" onClick={() => document.getElementById('categories')?.scrollIntoView({ behavior: 'smooth' })}>
                            <SlidersHorizontal size={16} />
                        </button>
                    </form>
                    <div className="top-actions">
                        <button className="icon-button notification-button" type="button" aria-label="Notifikasi"><Bell size={18} /><i /></button>
                        <div className="user-chip"><span className="avatar small">{(user.name || 'K').slice(0, 1).toUpperCase()}</span><span>{user.name}</span><ChevronDown size={14} /></div>
                    </div>
                </header>

                <div className="catalog-content">
                    <section className="section-heading">
                        <div>
                            <p className="overline"><Sparkles size={14} /> MENU HARI INI</p>
                            <h2>Pilih menu favorit</h2>
                            <p className="section-subtitle">Pilih produk untuk ditambahkan ke pesanan.</p>
                        </div>
                        <button className="soft-button" type="button" onClick={() => { setSearch(''); setSelectedCategory(''); }}>
                            <ArrowUpRight size={15} /> Semua menu
                        </button>
                    </section>

                    <div className="category-row" id="categories">
                        <button className={`category-chip ${selectedCategory === '' ? 'selected' : ''}`} onClick={() => setSelectedCategory('')} type="button">Semua</button>
                        {categories.map((category) => (
                            <button
                                className={`category-chip ${String(selectedCategory) === String(category.id) ? 'selected' : ''}`}
                                key={category.id}
                                onClick={() => setSelectedCategory(String(category.id))}
                                type="button"
                            >
                                {category.name}
                            </button>
                        ))}
                    </div>

                    {error && <div className="inline-alert"><span>{error}</span><button type="button" onClick={() => setError('')} aria-label="Tutup"><X size={15} /></button></div>}

                    <div className="product-grid">
                        {loading
                            ? Array.from({ length: 6 }, (_, index) => <div className="product-skeleton" key={index} />)
                            : catalog.map((product) => <ProductCard key={product.id} product={product} onAdd={() => addProduct(product)} />)}
                    </div>
                    {!loading && !catalog.length && (
                        <div className="empty-state">
                            <div className="empty-icon"><ShoppingBag size={23} /></div>
                            <h3>Menu belum tersedia</h3>
                            <p>Produk aktif akan tampil di sini setelah ditambahkan.</p>
                        </div>
                    )}
                    <div className="catalog-footnote"><span><span className="status-dot" /> Data tersinkron dengan inventaris</span><span>Tekan <kbd>/</kbd> untuk mencari</span></div>
                </div>
            </main>

            <aside className="order-panel">
                <div className="order-heading">
                    <div>
                        <div className="order-title-row"><h2>Pesanan</h2><span className="count-badge">{itemCount}</span></div>
                        <p>#{new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(new Date())}</p>
                    </div>
                    <button className="icon-button muted" type="button" aria-label="Bersihkan keranjang" onClick={clearCart}><Trash2 size={17} /></button>
                </div>

                <div className="order-types" role="group" aria-label="Jenis pesanan">
                    {[
                        ['dine-in', 'Makan di sini'],
                        ['pick-up', 'Bawa pulang'],
                        ['delivery', 'Antar'],
                    ].map(([value, label]) => (
                        <button key={value} type="button" className={orderType === value ? 'chosen' : ''} onClick={() => setOrderType(value)}>
                            {value === 'delivery' && <Truck size={13} />}{label}
                        </button>
                    ))}
                </div>

                <div className="cart-list">
                    {!items.length ? (
                        <div className="cart-empty"><ShoppingCart size={24} /><span>Keranjang masih kosong</span><small>Pilih menu untuk mulai membuat pesanan.</small></div>
                    ) : items.map((item) => (
                        <article className="cart-item" key={item.id}>
                            <ProductThumb image={item.image} name={item.name} compact />
                            <div className="cart-item-copy">
                                <div className="cart-item-name">{item.name}</div>
                                <div className="cart-item-price">{money(item.price)}</div>
                                <div className="quantity-control">
                                    <button type="button" onClick={() => changeQuantity(item.id, item.quantity - 1)} aria-label={`Kurangi ${item.name}`}><Minus size={12} /></button>
                                    <span>{String(item.quantity).padStart(2, '0')}</span>
                                    <button type="button" onClick={() => changeQuantity(item.id, item.quantity + 1)} aria-label={`Tambah ${item.name}`}><Plus size={12} /></button>
                                </div>
                            </div>
                            <button className="remove-item" type="button" onClick={() => remove(item.id)} aria-label={`Hapus ${item.name}`}><X size={14} /></button>
                        </article>
                    ))}
                </div>

                <form className="payment-panel" onSubmit={checkout}>
                    <div className="summary-lines">
                        <div><span>Jumlah item</span><span>{itemCount}</span></div>
                        <div><span>Subtotal</span><span>{money(subtotal)}</span></div>
                        <label className="discount-line"><span>Diskon</span><span className="discount-input-wrap"><span>−</span><input aria-label="Diskon transaksi" type="number" min="0" max={subtotal} step="1000" value={discount} onChange={(event) => setDiscount(event.target.value)} placeholder="Rp 0" /></span></label>
                        {Number(taxPercent) > 0 && <div><span>Pajak ({taxPercent}%)</span><span>{money(tax)}</span></div>}
                        <div className="summary-total"><strong>Total pembayaran</strong><strong>{money(total)}</strong></div>
                    </div>
                    <div className="payment-heading"><h3>Pembayaran</h3><button type="button" className="text-button" onClick={() => setPaymentMethod('cash')}>Pilih metode</button></div>
                    <div className="payment-methods">
                        {[
                            ['cash', 'Tunai', Wallet],
                            ['card', 'Kartu', CreditCard],
                            ['e-wallet', 'E-Wallet', CircleDollarSign],
                        ].map(([value, label, Icon]) => (
                            <button type="button" key={value} className={paymentMethod === value ? 'selected' : ''} onClick={() => setPaymentMethod(value)}>
                                <Icon size={15} /><span>{label}</span>
                            </button>
                        ))}
                    </div>
                    {paymentMethod === 'cash' && (
                        <label className="amount-field"><span>Uang diterima</span><input type="number" min="0" step="1000" value={amountReceived} onChange={(event) => setAmountReceived(event.target.value)} placeholder={money(total)} /></label>
                    )}
                    <button className="checkout-button" type="submit" disabled={!items.length || submitting}>
                        {submitting ? <><span className="spinner" /> Memproses...</> : <><Check size={17} /> Bayar {money(total)}</>}
                    </button>
                    <div className="secure-note"><span className="secure-dot" /> Transaksi tersimpan aman</div>
                </form>
            </aside>

            {toast && <div className="toast-message"><Check size={16} />{toast}</div>}
            {sale && <Receipt sale={sale} onClose={() => setSale(null)} />}
        </div>
    );
}

function ProductCard({ product, onAdd }) {
    return (
        <article className="product-card">
            <div className="product-image-wrap">
                <ProductThumb image={product.image} name={product.name} />
                <button className="favorite-button" type="button" aria-label="Simpan menu" onClick={(event) => event.currentTarget.classList.toggle('saved')}><Bookmark size={15} /></button>
                <span className={`stock-label ${product.stock <= 5 ? 'low' : ''}`}>{product.stock > 0 ? `${product.stock} tersedia` : 'Stok habis'}</span>
            </div>
            <div className="product-card-body">
                <div className="product-name-row"><h3 title={product.name}>{product.name}</h3><span>{money(product.price)}</span></div>
                <p>{product.description || product.category || 'Menu pilihan'}</p>
                <div className="product-card-bottom">
                    <span className="sku-label">SKU {product.sku}</span>
                    <button type="button" className="add-button" onClick={onAdd} disabled={product.stock < 1}><Plus size={14} /> {product.stock > 0 ? 'Tambah' : 'Habis'}</button>
                </div>
            </div>
        </article>
    );
}

function ProductThumb({ image, name, compact = false }) {
    const [failed, setFailed] = useState(false);
    return image && !failed
        ? <img className={`product-thumb ${compact ? 'compact' : ''}`} src={image} alt={name} onError={() => setFailed(true)} />
        : <div className={`product-thumb product-thumb-fallback ${compact ? 'compact' : ''}`} aria-label={name}><Coffee size={compact ? 19 : 28} /></div>;
}

function Receipt({ sale, onClose }) {
    return (
        <div className="modal-backdrop" onMouseDown={(event) => event.target === event.currentTarget && onClose()}>
            <section className="receipt-modal">
                <button className="modal-close" type="button" onClick={onClose} aria-label="Tutup"><X size={18} /></button>
                <div className="receipt-success"><Check size={23} /></div>
                <p className="overline">PEMBAYARAN BERHASIL</p>
                <h2>Pesanan selesai</h2>
                <p className="receipt-number">{sale.transaction_number}</p>
                <div className="receipt-rule" />
                {(sale.items || []).map((item) => (
                    <div className="receipt-line" key={item.id}><span>{item.product_name} × {item.quantity}</span><span>{money(item.subtotal)}</span></div>
                ))}
                <div className="receipt-line"><span>Subtotal</span><span>{money(sale.subtotal)}</span></div>
                <div className="receipt-line"><span>Diskon</span><span>− {money(sale.discount)}</span></div>
                <div className="receipt-line total"><strong>Total</strong><strong>{money(sale.total)}</strong></div>
                <div className="receipt-line"><span>Kembalian</span><span>{money(sale.change_amount)}</span></div>
                <div className="receipt-actions">
                    <button className="soft-button" type="button" onClick={() => window.print()}><Printer size={16} /> Cetak struk</button>
                    <button className="checkout-button" type="button" onClick={onClose}>Pesanan baru</button>
                </div>
                <p className="receipt-thanks">Terima kasih, semoga harimu menyenangkan.</p>
            </section>
        </div>
    );
}

function Dashboard({ data, loading, range, setRange, user, storeName, setData }) {
    useEffect(() => {
        const now = new Date();
        const from = new Date(now);
        if (range === 'week') from.setDate(now.getDate() - 6);
        else if (range === 'month') from.setDate(now.getDate() - 29);
        else from.setDate(now.getDate());
        api.get('/api/dashboard', {
            params: { from: from.toISOString().slice(0, 10), to: now.toISOString().slice(0, 10) },
        }).then(({ data: result }) => setData(result)).catch(() => {});
    }, [range, setData]);

    const metrics = data;

    const statCards = [
        ['Penjualan periode ini', money(metrics?.sales_total), <CircleDollarSign size={17} />, 'Data transaksi aktual'],
        ['Transaksi hari ini', metrics?.transaction_count ?? '—', <ShoppingBag size={17} />, 'Dalam periode'],
        ['Pendapatan bulan ini', money(metrics?.month_total), <Wallet size={17} />, 'Bulan berjalan'],
        ['Estimasi keuntungan', money(metrics?.gross_profit), <ArrowUpRight size={17} />, 'Penjualan − HPP'],
    ];

    return (
        <div className="dashboard-shell">
            <aside className="rail">
                <a className="brand-mark" href="/pos"><Coffee size={21} /></a>
                <div className="rail-links"><a className="rail-link active" href="/dashboard"><Home size={19} /></a><a className="rail-link" href="/pos"><Grid2X2 size={19} /></a>{user.role !== 'Kasir' && <a className="rail-link" href="/products"><Package size={19} /></a>}</div>
                <div className="rail-bottom"><form method="post" action="/logout"><input type="hidden" name="_token" value={window.csrfToken} /><button className="rail-link" title="Keluar"><X size={18} /></button></form></div>
            </aside>
            <main className="dashboard-main">
                <header className="dashboard-topbar"><div><span className="eyebrow">{storeName}</span><h1>Ringkasan bisnis</h1></div><div className="user-chip"><span className="avatar small">{(user.name || 'K').slice(0, 1)}</span>{user.name}</div></header>
                <div className="dashboard-content">
                    <div className="dashboard-welcome"><div><p className="overline">DASHBOARD</p><h2>Selamat datang, {user.name}</h2><p>Pantau performa toko dan aktivitas terbaru.</p></div><a className="checkout-button dash-pos-link" href="/pos"><ShoppingCart size={16} /> Buka kasir</a></div>
                    <div className="filter-toolbar"><span>Performa penjualan</span><div>{[['day', 'Hari ini'], ['week', '7 hari'], ['month', '30 hari']].map(([value, label]) => <button key={value} className={range === value ? 'active' : ''} onClick={() => setRange(value)}>{label}</button>)}</div></div>
                    <div className="stat-grid">{statCards.map(([label, value, icon, caption]) => <div className="stat-card" key={label}><div className="stat-card-top"><span>{label}</span><span className="stat-icon">{icon}</span></div><strong>{loading && !metrics ? '…' : value}</strong><small>{caption}</small></div>)}</div>
                    <div className="dashboard-grid">
                        <section className="chart-card"><div className="card-title-row"><div><h3>Grafik penjualan</h3><p>Nilai penjualan berdasarkan tanggal</p></div><button className="icon-button muted"><MoreHorizontal size={18} /></button></div>
                            <div className="chart-area">{metrics?.daily_sales?.length ? <ResponsiveContainer width="100%" height="100%"><AreaChart data={metrics.daily_sales}><defs><linearGradient id="salesFill" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stopColor="#278b73" stopOpacity={0.2} /><stop offset="100%" stopColor="#278b73" stopOpacity={0} /></linearGradient></defs><CartesianGrid stroke="#edf0ee" vertical={false} /><XAxis dataKey="date" tickLine={false} axisLine={false} tick={{ fill: '#858c88', fontSize: 11 }} /><YAxis tickLine={false} axisLine={false} tick={{ fill: '#858c88', fontSize: 11 }} tickFormatter={(value) => `${Math.round(value / 1000)}k`} /><Tooltip formatter={(value) => money(value)} /><Area type="monotone" dataKey="total" stroke="#278b73" strokeWidth={2.5} fill="url(#salesFill)" /></AreaChart></ResponsiveContainer> : <div className="chart-empty">{loading ? 'Memuat data...' : 'Belum ada transaksi pada periode ini'}</div>}</div>
                        </section>
                        <section className="chart-card"><div className="card-title-row"><div><h3>Produk terlaris</h3><p>Menu yang paling banyak terjual</p></div><Package size={17} /></div>
                            <div className="top-product-list">{(metrics?.top_products || []).map((item, index) => <div className="top-product" key={item.product_name}><span className={`rank rank-${index + 1}`}>{String(index + 1).padStart(2, '0')}</span><span className="top-product-name">{item.product_name}</span><strong>{item.quantity} terjual</strong></div>)}{!metrics?.top_products?.length && <div className="chart-empty">Belum ada data produk terjual</div>}</div>
                        </section>
                    </div>
                    <div className="dashboard-grid bottom-grid">
                        <section className="chart-card"><div className="card-title-row"><div><h3>Transaksi terbaru</h3><p>Aktivitas penjualan terkini</p></div><a href="/pos" className="text-button">Buka POS</a></div>
                            <div className="table-scroll"><table className="sales-table"><thead><tr><th>Transaksi</th><th>Kasir</th><th>Waktu</th><th>Total</th></tr></thead><tbody>{(metrics?.recent_sales || []).map((sale) => <tr key={sale.id}><td>{sale.transaction_number}</td><td>{sale.cashier?.name}</td><td>{new Date(sale.completed_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}</td><td>{money(sale.total)}</td></tr>)}{!metrics?.recent_sales?.length && <tr><td colSpan="4" className="table-empty">Belum ada transaksi.</td></tr>}</tbody></table></div>
                        </section>
                        <section className="chart-card"><div className="card-title-row"><div><h3>Perlu restock</h3><p>Periksa stok produk berikut</p></div><Bell size={17} /></div><div className="restock-list">{(metrics?.low_stock_products || []).map((product) => <div className="restock-item" key={product.id}><span className="restock-mark"><Package size={16} /></span><span>{product.name}</span><strong>{product.stock} / min {product.minimum_stock}</strong></div>)}{!metrics?.low_stock_products?.length && <div className="chart-empty">Tidak ada produk stok menipis.</div>}</div></section>
                    </div>
                    <div className="dashboard-footer"><span><span className="status-dot" /> Data diperbarui langsung dari database</span><span>Pelanggan: {metrics?.customer_count ?? '—'} · Stok habis: {metrics?.out_of_stock_count ?? '—'} · Pengeluaran: {money(metrics?.expenses_total)}</span></div>
                </div>
            </main>
        </div>
    );
}

const rootElement = document.getElementById('app');
if (rootElement) createRoot(rootElement).render(<App />);
