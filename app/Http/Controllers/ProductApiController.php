<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'stock' => ['nullable', Rule::in(['low', 'out', 'available'])],
            'sort' => ['nullable', Rule::in(['name', 'price', 'stock', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $products = Product::with('category:id,name')
            ->when($validated['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%");
                });
            })
            ->when($validated['category_id'] ?? null, fn (Builder $query, $categoryId) => $query->where('category_id', $categoryId))
            ->when(($validated['stock'] ?? null) === 'low', fn (Builder $query) => $query->whereColumn('stock', '<=', 'minimum_stock')->where('stock', '>', 0))
            ->when(($validated['stock'] ?? null) === 'out', fn (Builder $query) => $query->where('stock', '<=', 0))
            ->when(($validated['stock'] ?? null) === 'available', fn (Builder $query) => $query->where('stock', '>', 0))
            ->orderBy($validated['sort'] ?? 'name', $validated['direction'] ?? 'asc')
            ->paginate(20)
            ->through(fn (Product $product) => $this->serialize($product));

        return response()->json($products);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $validated = $this->validateProduct($request);

        $product = DB::transaction(function () use ($validated, $request) {
            $initialStock = (int) ($validated['stock'] ?? 0);
            unset($validated['stock']);
            if ($request->hasFile('image')) {
                $validated['image'] = $request->file('image')->store('products', 'public');
            }

            $product = Product::create($validated + ['stock' => 0]);
            if ($initialStock > 0) {
                $product->update(['stock' => $initialStock]);
                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'quantity_change' => $initialStock,
                    'stock_before' => 0,
                    'stock_after' => $initialStock,
                    'type' => 'initial',
                    'reason' => 'Stok awal produk',
                ]);
            }

            return $product;
        });

        return response()->json(['product' => $this->serialize($product->load('category'))], 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        Gate::authorize('update', $product);
        $validated = $this->validateProduct($request, $product);
        unset($validated['stock']);

        if ($request->hasFile('image')) {
            $newImage = $request->file('image')->store('products', 'public');
            if ($product->image && str_starts_with($product->image, 'products/')) {
                Storage::disk('public')->delete($product->image);
            }
            $validated['image'] = $newImage;
        }

        $product->update($validated);

        return response()->json(['product' => $this->serialize($product->fresh('category'))]);
    }

    public function destroy(Product $product): JsonResponse
    {
        Gate::authorize('delete', $product);
        if ($product->image && str_starts_with($product->image, 'products/')) {
            Storage::disk('public')->delete($product->image);
        }
        $product->delete();

        return response()->json(['message' => 'Produk berhasil dihapus.']);
    }

    public function adjustStock(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['stock-in', 'stock-out', 'adjustment', 'damaged', 'lost'])],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        if ($validated['type'] !== 'adjustment' && $validated['quantity'] < 1) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah perubahan stok harus minimal 1.']);
        }

        $product = DB::transaction(function () use ($validated, $product, $request) {
            $lockedProduct = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $before = $lockedProduct->stock;
            $change = match ($validated['type']) {
                'stock-in' => $validated['quantity'],
                'adjustment' => $validated['quantity'] - $before,
                default => -$validated['quantity'],
            };
            $after = $before + $change;

            if ($after < 0) {
                throw ValidationException::withMessages(['quantity' => 'Stok tidak boleh menjadi negatif.']);
            }

            $lockedProduct->update(['stock' => $after]);
            StockMovement::create([
                'product_id' => $lockedProduct->id,
                'user_id' => $request->user()->id,
                'quantity_change' => $change,
                'stock_before' => $before,
                'stock_after' => $after,
                'type' => $validated['type'],
                'reason' => $validated['reason'],
            ]);

            return $lockedProduct->load('category');
        });

        return response()->json(['product' => $this->serialize($product)]);
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->ignore($product?->id)],
            'cost' => ['required', 'numeric', 'min:0'],
            'price' => ['required', 'numeric', 'min:0.01'],
            'stock' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'minimum_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function serialize(Product $product): array
    {
        /** @var FilesystemAdapter $publicStorage */
        $publicStorage = Storage::disk('public');
        $image = $product->image
            ? (str_starts_with($product->image, 'products/')
                ? $publicStorage->url($product->image)
                : asset('img-makanan/'.basename($product->image)))
            : null;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'category_id' => $product->category_id,
            'category' => $product->category?->name,
            'cost' => $product->cost,
            'price' => $product->price,
            'stock' => $product->stock,
            'minimum_stock' => $product->minimum_stock,
            'image' => $image,
            'description' => $product->description,
            'is_active' => $product->is_active,
        ];
    }
}
