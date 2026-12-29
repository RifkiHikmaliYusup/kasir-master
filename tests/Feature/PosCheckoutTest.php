<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $role = Role::where('name', 'Kasir')->firstOrFail();
        $this->cashier = User::create([
            'name' => 'Kasir Uji',
            'username' => 'kasir-uji',
            'email' => 'kasir-uji@example.test',
            'password' => 'password',
            'role_id' => $role->id,
            'is_active' => true,
        ]);
        $category = Category::firstOrCreate(['name' => 'Uji']);
        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Kopi Uji',
            'sku' => 'TEST-COFFEE',
            'cost' => '4000.00',
            'price' => '10000.00',
            'stock' => 2,
            'minimum_stock' => 1,
            'is_active' => true,
        ]);
    }

    public function test_checkout_records_sale_and_stock_movement_atomically(): void
    {
        $payload = $this->checkoutPayload();

        $this->actingAs($this->cashier)->postJson('/api/pos/checkout', $payload)->assertCreated();
        $this->actingAs($this->cashier)->postJson('/api/pos/checkout', $payload)->assertCreated();

        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_items', 1);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('products', ['id' => $this->product->id, 'stock' => 1]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->product->id,
            'quantity_change' => -1,
            'stock_before' => 2,
            'stock_after' => 1,
        ]);
    }

    public function test_checkout_rejects_insufficient_stock_without_partial_writes(): void
    {
        $payload = $this->checkoutPayload();
        $payload['items'][0]['quantity'] = 3;
        $payload['amount_received'] = 30000;

        $this->actingAs($this->cashier)->postJson('/api/pos/checkout', $payload)->assertUnprocessable();

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('products', ['id' => $this->product->id, 'stock' => 2]);
    }

    public function test_cashier_cannot_open_admin_dashboard(): void
    {
        $this->actingAs($this->cashier)->getJson('/api/dashboard')->assertForbidden();
    }

    public function test_checkout_calculates_tax_and_discount_from_server_values(): void
    {
        DB::table('store_settings')->where('key', 'tax_percent')->update(['value' => '11.00']);
        $payload = $this->checkoutPayload();
        $payload['discount'] = 1000;
        $payload['amount_received'] = 12000;

        $this->actingAs($this->cashier)
            ->postJson('/api/pos/checkout', $payload)
            ->assertCreated()
            ->assertJsonPath('sale.subtotal', '10000.00')
            ->assertJsonPath('sale.discount', '1000.00')
            ->assertJsonPath('sale.tax', '990.00')
            ->assertJsonPath('sale.total', '9990.00')
            ->assertJsonPath('sale.change_amount', '2010.00');
    }

    public function test_admin_can_create_product_and_record_stock_movements(): void
    {
        $adminRole = Role::where('name', 'Admin')->firstOrFail();
        $admin = User::create([
            'name' => 'Admin Uji',
            'username' => 'admin-uji',
            'email' => 'admin-uji@example.test',
            'password' => 'password',
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);
        $category = Category::firstOrCreate(['name' => 'Minuman']);

        $response = $this->actingAs($admin)->postJson('/api/products', [
            'category_id' => $category->id,
            'name' => 'Teh Uji',
            'sku' => 'TEST-TEA',
            'cost' => '2000.00',
            'price' => '5000.00',
            'stock' => 6,
            'minimum_stock' => 2,
            'is_active' => true,
        ])->assertCreated();

        $productId = $response->json('product.id');
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $productId,
            'type' => 'initial',
            'quantity_change' => 6,
            'stock_before' => 0,
            'stock_after' => 6,
        ]);

        $this->actingAs($admin)->postJson("/api/products/{$productId}/stock", [
            'type' => 'damaged',
            'quantity' => 1,
            'reason' => 'Kemasan rusak',
        ])->assertOk()->assertJsonPath('product.stock', 5);
    }

    private function checkoutPayload(): array
    {
        return [
            'idempotency_key' => 'checkout-test-key',
            'order_type' => 'dine-in',
            'payment_method' => 'cash',
            'amount_received' => 10000,
            'discount' => 0,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ];
    }
}
