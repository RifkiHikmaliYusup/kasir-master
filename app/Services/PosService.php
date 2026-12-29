<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PosService
{
    public function checkout(array $data, int $cashierId): Sale
    {
        $idempotencyKey = $data['idempotency_key'];

        $existingSale = Sale::with('items')->where('idempotency_key', $idempotencyKey)->first();
        if ($existingSale) {
            return $existingSale;
        }

        try {
            return DB::transaction(function () use ($data, $cashierId, $idempotencyKey) {
            $subtotal = 0;
            $saleItems = [];

            $items = $data['items'];
            usort($items, fn (array $left, array $right) => (int) $left['product_id'] <=> (int) $right['product_id']);
            foreach ($items as $item) {
                $product = Product::whereKey((int) $item['product_id'])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $product) {
                    throw new RuntimeException('Produk tidak ditemukan.');
                }

                $quantity = (int) $item['quantity'];
                if ($quantity < 1) {
                    throw new RuntimeException('Kuantitas harus minimal 1.');
                }
                if ($product->stock < $quantity) {
                    throw new RuntimeException("Stok {$product->name} tidak mencukupi.");
                }

                $lineSubtotal = $this->toMinorUnits((string) $product->price) * $quantity;
                $subtotal += $lineSubtotal;
                $saleItems[] = [$product, $quantity, $lineSubtotal];
            }

            $discount = $this->toMinorUnits((string) ($data['discount'] ?? '0'));
            if ($discount > $subtotal) {
                throw new RuntimeException('Diskon tidak boleh melebihi subtotal.');
            }

            $taxPercent = (string) (DB::table('store_settings')->where('key', 'tax_percent')->value('value') ?? '0');
            $taxBasisPoints = $this->toMinorUnits($taxPercent);
            $tax = intdiv((($subtotal - $discount) * $taxBasisPoints) + 5000, 10000);
            $total = $subtotal - $discount + $tax;
            $paymentMethod = $data['payment_method'] ?? 'cash';
            $amountReceived = $paymentMethod === 'cash'
                ? $this->toMinorUnits((string) $data['amount_received'])
                : $total;

            if ($amountReceived < $total) {
                throw new RuntimeException('Jumlah pembayaran tidak mencukupi.');
            }

            $sale = Sale::create([
                'transaction_number' => $this->generateTransactionNumber(),
                'customer_id' => $data['customer_id'] ?? null,
                'cashier_id' => $cashierId,
                'subtotal' => $this->toDecimal($subtotal),
                'discount' => $this->toDecimal($discount),
                'tax' => $this->toDecimal($tax),
                'total' => $this->toDecimal($total),
                'amount_received' => $this->toDecimal($amountReceived),
                'change_amount' => $this->toDecimal($amountReceived - $total),
                'payment_method' => $paymentMethod,
                'order_type' => $data['order_type'] ?? 'dine-in',
                'status' => 'completed',
                'idempotency_key' => $idempotencyKey,
                'completed_at' => now(),
            ]);

            foreach ($saleItems as [$product, $quantity, $lineSubtotal]) {
                $stockBefore = $product->stock;
                $stockAfter = $stockBefore - $quantity;

                $sale->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'cost_snapshot' => $product->cost,
                    'price_snapshot' => $product->price,
                    'quantity' => $quantity,
                    'discount' => 0,
                    'subtotal' => $this->toDecimal($lineSubtotal),
                ]);

                $product->update(['stock' => $stockAfter]);
                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $cashierId,
                    'quantity_change' => -$quantity,
                    'stock_before' => $stockBefore,
                    'stock_after' => $stockAfter,
                    'type' => 'sale',
                    'reason' => 'Penjualan',
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                ]);
            }

            DB::table('payments')->insert([
                'sale_id' => $sale->id,
                'method' => $paymentMethod,
                'amount' => $this->toDecimal($amountReceived),
                'reference' => $data['payment_reference'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('activity_logs')->insert([
                'user_id' => $cashierId,
                'action' => 'sale.completed',
                'subject_type' => Sale::class,
                'subject_id' => $sale->id,
                'properties' => json_encode(['transaction_number' => $sale->transaction_number, 'total' => $sale->total]),
                'ip_address' => request()->ip(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $sale->load('items');
            }, 3);
        } catch (QueryException $exception) {
            $existingSale = Sale::with('items')->where('idempotency_key', $idempotencyKey)->first();
            if ($existingSale) {
                return $existingSale;
            }
            throw $exception;
        }
    }

    private function toMinorUnits(string $amount): int
    {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
            throw new RuntimeException('Format nilai uang tidak valid.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function toDecimal(int $minorUnits): string
    {
        return intdiv($minorUnits, 100).'.'.str_pad((string) ($minorUnits % 100), 2, '0', STR_PAD_LEFT);
    }

    private function generateTransactionNumber(): string
    {
        $prefix = DB::table('store_settings')->where('key', 'transaction_prefix')->value('value') ?: 'TRX';
        return $prefix . '-' . now()->format('YmdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }
}
