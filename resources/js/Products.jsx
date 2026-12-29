import React, { useEffect, useState } from 'react';
import axios from 'axios';
import {
    ArrowDown, Coffee, Grid2X2, Home, Package, Pencil, Plus, Search, Trash2,
    Upload, X,
} from 'lucide-react';

const api = axios.create({
    withCredentials: true,
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
});

const money = (amount) => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
}).format(Number(amount || 0));

export default function ProductManagement({ user }) {
    const [products, setProducts] = useState([]);
    const [categories, setCategories] = useState([]);
    const [search, setSearch] = useState('');
    const [stockFilter, setStockFilter] = useState('');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [editing, setEditing] = useState(null);
    const [stockTarget, setStockTarget] = useState(null);
    const [saving, setSaving] = useState(false);
    const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0 });

    async function refresh(page = pagination.current_page) {
        setLoading(true);
        try {
            const [{ data: result }, { data: catalog }] = await Promise.all([
                api.get('/api/products', { params: { search: search || undefined, stock: stockFilter || undefined, page } }),
                api.get('/api/pos/catalog'),
            ]);
            setProducts(result.data);
            setCategories(catalog.categories);
            setPagination({ current_page: result.current_page, last_page: result.last_page, total: result.total });
            setError('');
        } catch (exception) {
            setError(exception.response?.data?.message || 'Gagal memuat produk.');
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        const timer = window.setTimeout(() => refresh(1), search ? 180 : 0);
        return () => window.clearTimeout(timer);
    }, [search, stockFilter]);

    async function saveProduct(event) {
        event.preventDefault();
        const formData = new FormData(event.currentTarget);
        if (!formData.get('category_id')) formData.delete('category_id');
        formData.set('is_active', formData.get('is_active') ? '1' : '0');
        setSaving(true);
        try {
            if (editing?.id) {
                formData.append('_method', 'PUT');
                await api.post(`/api/products/${editing.id}`, formData);
            } else {
                await api.post('/api/products', formData);
            }
            setEditing(null);
            await refresh();
        } catch (exception) {
            setError(validationMessage(exception, 'Produk tidak dapat disimpan.'));
        } finally {
            setSaving(false);
        }
    }

    async function deleteProduct(product) {
        if (!window.confirm(`Hapus produk "${product.name}"?`)) return;
        try {
            await api.delete(`/api/products/${product.id}`);
            await refresh();
        } catch (exception) {
            setError(exception.response?.data?.message || 'Produk yang pernah terjual tidak dapat dihapus.');
        }
    }

    async function saveStock(event) {
        event.preventDefault();
        setSaving(true);
        try {
            await api.post(`/api/products/${stockTarget.id}/stock`, Object.fromEntries(new FormData(event.currentTarget).entries()));
            setStockTarget(null);
            await refresh();
        } catch (exception) {
            setError(validationMessage(exception, 'Stok tidak dapat diperbarui.'));
        } finally {
            setSaving(false);
        }
    }

    return (
        <div className="dashboard-shell">
            <aside className="rail">
                <a className="brand-mark" href="/pos"><Coffee size={21} /></a>
                <div className="rail-links">
                    <a className="rail-link" href="/dashboard" title="Dashboard"><Home size={19} /></a>
                    <a className="rail-link" href="/pos" title="Kasir"><Grid2X2 size={19} /></a>
                    <a className="rail-link active" href="/products" title="Produk"><Package size={19} /></a>
                </div>
                <div className="rail-bottom"><form method="post" action="/logout"><input type="hidden" name="_token" value={window.csrfToken} /><button className="rail-link" title="Keluar"><X size={18} /></button></form></div>
            </aside>
            <main className="dashboard-main">
                <header className="dashboard-topbar"><div><span className="eyebrow">{user.role}</span><h1>Manajemen produk</h1></div><div className="user-chip"><span className="avatar small">{(user.name || 'K').slice(0, 1)}</span>{user.name}</div></header>
                <section className="product-management">
                    <div className="management-heading"><div><h2>Produk</h2><p>Kelola katalog, harga, barcode, dan ketersediaan stok.</p></div><button className="checkout-button add-product-button" onClick={() => setEditing({})}><Plus size={16} /> Tambah produk</button></div>
                    <div className="management-toolbar">
                        <label className="management-search"><Search size={16} /><input placeholder="Cari nama, SKU, barcode..." value={search} onChange={(event) => setSearch(event.target.value)} /></label>
                        <select value={stockFilter} onChange={(event) => setStockFilter(event.target.value)} aria-label="Filter stok">
                            <option value="">Semua stok</option><option value="available">Tersedia</option><option value="low">Hampir habis</option><option value="out">Habis</option>
                        </select>
                    </div>
                    {error && <div className="inline-alert"><span>{error}</span><button type="button" onClick={() => setError('')} aria-label="Tutup"><X size={15} /></button></div>}
                    <div className="management-table-wrap">
                        <table className="management-table">
                            <thead><tr><th>Produk</th><th>SKU / Barcode</th><th>Kategori</th><th>HPP</th><th>Harga jual</th><th>Stok</th><th>Status</th><th></th></tr></thead>
                            <tbody>
                                {loading && <tr><td className="table-empty" colSpan="8">Memuat produk…</td></tr>}
                                {!loading && products.map((product) => (
                                    <tr key={product.id}>
                                        <td><div className="product-table-name"><ProductImage image={product.image} name={product.name} /><strong>{product.name}</strong></div></td>
                                        <td><span>{product.sku}</span><small>{product.barcode || '—'}</small></td>
                                        <td>{product.category || '—'}</td>
                                        <td>{money(product.cost)}</td><td className="price-cell">{money(product.price)}</td>
                                        <td><span className={`stock-pill ${product.stock <= product.minimum_stock ? 'low' : ''}`}>{product.stock}</span><small>min. {product.minimum_stock}</small></td>
                                        <td><span className={`status-pill ${product.is_active ? 'on' : ''}`}>{product.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                                        <td><div className="row-actions"><button title="Ubah stok" onClick={() => setStockTarget(product)}><ArrowDown size={14} /></button><button title="Edit produk" onClick={() => setEditing(product)}><Pencil size={14} /></button><button title="Hapus produk" onClick={() => deleteProduct(product)}><Trash2 size={14} /></button></div></td>
                                    </tr>
                                ))}
                                {!loading && !products.length && <tr><td className="table-empty" colSpan="8">Belum ada produk yang sesuai.</td></tr>}
                            </tbody>
                        </table>
                    </div>
                    <div className="table-pagination"><span>{pagination.total} produk · halaman {pagination.current_page} dari {pagination.last_page}</span><div><button disabled={pagination.current_page <= 1} onClick={() => refresh(pagination.current_page - 1)}>Sebelumnya</button><button disabled={pagination.current_page >= pagination.last_page} onClick={() => refresh(pagination.current_page + 1)}>Berikutnya</button></div></div>
                </section>
            </main>
            {editing && <div className="modal-backdrop" onMouseDown={(event) => event.target === event.currentTarget && setEditing(null)}><form className="management-modal" onSubmit={saveProduct}>
                <button className="modal-close" type="button" onClick={() => setEditing(null)} aria-label="Tutup"><X size={18} /></button><p className="overline">{editing.id ? 'PERBARUI KATALOG' : 'KATALOG BARU'}</p><h2>{editing.id ? 'Edit produk' : 'Tambah produk'}</h2>
                <div className="form-grid">
                    <label>Nama produk<input name="name" defaultValue={editing.name || ''} required /></label>
                    <label>SKU<input name="sku" defaultValue={editing.sku || ''} required /></label>
                    <label>Barcode<input name="barcode" defaultValue={editing.barcode || ''} /></label>
                    <label>Kategori<select name="category_id" defaultValue={editing.category_id || ''}><option value="">Tanpa kategori</option>{categories.map((category) => <option value={category.id} key={category.id}>{category.name}</option>)}</select></label>
                    <label>Harga modal / HPP<input name="cost" type="number" min="0" step="0.01" defaultValue={editing.cost || ''} required /></label>
                    <label>Harga jual<input name="price" type="number" min="0.01" step="0.01" defaultValue={editing.price || ''} required /></label>
                    {!editing.id && <label>Stok awal<input name="stock" type="number" min="0" defaultValue="0" /></label>}
                    <label>Stok minimum<input name="minimum_stock" type="number" min="0" defaultValue={editing.minimum_stock ?? 0} required /></label>
                    <label className="file-field">Foto produk<span><Upload size={15} /> Pilih gambar</span><input name="image" type="file" accept="image/jpeg,image/png,image/webp" /></label>
                    <label className="checkbox-field"><input name="is_active" type="checkbox" value="1" defaultChecked={editing.is_active ?? true} /> Produk aktif</label>
                    <label className="description-field">Deskripsi<textarea name="description" rows="3" defaultValue={editing.description || ''} /></label>
                </div>
                <button className="checkout-button" type="submit" disabled={saving}>{saving ? 'Menyimpan…' : 'Simpan produk'}</button>
            </form></div>}
            {stockTarget && <div className="modal-backdrop" onMouseDown={(event) => event.target === event.currentTarget && setStockTarget(null)}><form className="management-modal compact-modal" onSubmit={saveStock}>
                <button className="modal-close" type="button" onClick={() => setStockTarget(null)} aria-label="Tutup"><X size={18} /></button><p className="overline">INVENTARIS</p><h2>Perbarui stok</h2><p className="modal-subtitle">{stockTarget.name} · saat ini {stockTarget.stock}</p>
                <label>Jenis perubahan<select name="type"><option value="stock-in">Stok masuk</option><option value="stock-out">Stok keluar</option><option value="damaged">Rusak</option><option value="lost">Hilang</option><option value="adjustment">Stock opname (jumlah akhir)</option></select></label>
                <label>Jumlah / stok terhitung<input name="quantity" type="number" min="0" defaultValue="1" required /></label>
                <label>Alasan<textarea name="reason" rows="2" required placeholder="Contoh: penerimaan barang atau hasil stock opname" /></label>
                <button className="checkout-button" type="submit" disabled={saving}>{saving ? 'Menyimpan…' : 'Simpan perubahan stok'}</button>
            </form></div>}
        </div>
    );
}

function ProductImage({ image, name }) {
    const [failed, setFailed] = useState(false);
    return image && !failed
        ? <img className="product-thumb compact" src={image} alt="" onError={() => setFailed(true)} />
        : <span className="table-product-fallback" aria-label={name}><Coffee size={17} /></span>;
}

function validationMessage(exception, fallback) {
    const errors = exception.response?.data?.errors;
    return errors ? Object.values(errors).flat().join(' ') : exception.response?.data?.message || fallback;
}
