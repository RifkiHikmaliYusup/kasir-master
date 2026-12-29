<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Services\PosService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosApiController extends Controller
{
    public function catalog(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $products = Product::query()
            ->with('category:id,name')
            ->where('is_active', true)
            ->when($validated['category_id'] ?? null, fn (Builder $query, $categoryId) => $query->where('category_id', $categoryId))
            ->when($validated['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('barcode', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->limit(100)
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'price' => $product->price,
                'stock' => $product->stock,
                'image' => $product->image ? asset('img-makanan/'.basename($product->image)) : null,
                'category_id' => $product->category_id,
                'category' => $product->category?->name,
                'description' => $product->description,
            ]);

        return response()->json([
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => $products,
            'store_name' => DB::table('store_settings')->where('key', 'store_name')->value('value') ?: config('app.name'),
            'tax_percent' => DB::table('store_settings')->where('key', 'tax_percent')->value('value') ?: '0',
        ]);
    }

    public function checkout(Request $request, PosService $posService): JsonResponse
    {
        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'payment_method' => ['required', 'in:cash,card,e-wallet,qris'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'amount_received' => ['required', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'order_type' => ['required', 'in:dine-in,pick-up,delivery'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        try {
            $sale = $posService->checkout($validated, $request->user()->id);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['items' => $exception->getMessage()]);
        }

        return response()->json([
            'message' => 'Transaksi berhasil.',
            'sale' => $sale,
        ], 201);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = $validated['from'] ?? now()->startOfMonth()->toDateString();
        $to = $validated['to'] ?? now()->toDateString();

        $sales = Sale::query()->where('status', 'completed')->whereBetween('completed_at', [
            $from.' 00:00:00',
            $to.' 23:59:59',
        ]);
        $profit = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->whereBetween('sales.completed_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->selectRaw('COALESCE(SUM((sale_items.price_snapshot - sale_items.cost_snapshot) * sale_items.quantity), 0) as gross_profit')
            ->value('gross_profit');

        return response()->json([
            'sales_total' => (float) (clone $sales)->sum('total'),
            'transaction_count' => (clone $sales)->count(),
            'month_total' => Sale::where('status', 'completed')
                ->whereBetween('completed_at', [now()->startOfMonth(), now()->endOfDay()])
                ->sum('total'),
            'gross_profit' => (float) $profit - (float) (clone $sales)->sum('discount'),
            'product_count' => Product::where('is_active', true)->count(),
            'low_stock_count' => Product::whereColumn('stock', '<=', 'minimum_stock')->where('stock', '>', 0)->count(),
            'out_of_stock_count' => Product::where('stock', '<=', 0)->count(),
            'customer_count' => DB::table('customers')->where('is_active', true)->count(),
            'expenses_total' => DB::table('expenses')->whereBetween('expense_date', [$from, $to])->sum('amount'),
            'store_name' => DB::table('store_settings')->where('key', 'store_name')->value('value') ?: config('app.name'),
            'recent_sales' => (clone $sales)->with('cashier:id,name')->latest('completed_at')->limit(8)->get(),
            'top_products' => DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.status', 'completed')
                ->whereBetween('sales.completed_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->select('sale_items.product_name')
                ->selectRaw('SUM(sale_items.quantity) as quantity')
                ->groupBy('sale_items.product_name')
                ->orderByDesc('quantity')
                ->limit(5)
                ->get(),
            'daily_sales' => (clone $sales)
                ->selectRaw('DATE(completed_at) as date, SUM(total) as total')
                ->groupByRaw('DATE(completed_at)')
                ->orderBy('date')
                ->get(),
            'low_stock_products' => Product::whereColumn('stock', '<=', 'minimum_stock')
                ->where('stock', '>', 0)
                ->orderBy('stock')
                ->limit(5)
                ->get(['id', 'name', 'stock', 'minimum_stock']),
        ]);
    }
}
