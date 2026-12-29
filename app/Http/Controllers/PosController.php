<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Services\PosService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::where('is_active', true)->where('stock', '>', 0);
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            });
        }
        return view('pos', ['products' => $query->orderBy('name')->paginate(24)->withQueryString()]);
    }

    public function checkout(Request $request, PosService $posService)
    {
        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'payment_method' => ['required', 'string', 'max:50'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'amount_received' => ['required', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $sale = $posService->checkout($validated, $request->user()->id);
            return redirect()->route('pos.index')->with('sale_id', $sale->id);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['items' => $exception->getMessage()]);
        }
    }

    public function dashboard()
    {
        $today = now()->toDateString();
        return view('dashboard', [
            'salesToday' => Sale::whereDate('completed_at', $today)->where('status', 'completed')->sum('total'),
            'transactionsToday' => Sale::whereDate('completed_at', $today)->where('status', 'completed')->count(),
            'revenueMonth' => Sale::where('completed_at', '>=', now()->startOfMonth())->where('status', 'completed')->sum('total'),
            'productCount' => Product::where('is_active', true)->count(),
            'lowStockCount' => Product::whereColumn('stock', '<=', 'minimum_stock')->count(),
            'outOfStockCount' => Product::where('stock', '<=', 0)->count(),
            'recentSales' => Sale::with('cashier')->latest()->limit(10)->get(),
        ]);
    }
}
