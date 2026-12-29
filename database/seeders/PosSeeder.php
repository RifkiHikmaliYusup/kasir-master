<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class PosSeeder extends Seeder
{
    public function run(): void
    {
        $roleNames = [
            'Super Admin',
            'Admin',
            'Kasir',
        ];

        foreach ($roleNames as $roleName) {
            Role::firstOrCreate(['name' => $roleName]);
        }

        $permissionNames = [
            'dashboard.view',
            'pos.use',
            'sales.create',
            'sales.view_all',
            'sales.view_own',
            'products.manage',
            'categories.manage',
            'inventory.manage',
            'customers.manage',
            'suppliers.manage',
            'purchases.manage',
            'expenses.manage',
            'reports.view',
            'users.manage',
            'settings.manage',
            'activity.view',
        ];
        foreach ($permissionNames as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName]);
        }

        $adminPermissions = array_diff($permissionNames, ['users.manage', 'settings.manage', 'activity.view']);
        $permissionMap = Permission::whereIn('name', $permissionNames)->pluck('id', 'name');
        Role::where('name', 'Super Admin')->firstOrFail()->permissions()->sync($permissionMap->values());
        Role::where('name', 'Admin')->firstOrFail()->permissions()->sync(
            collect($adminPermissions)->map(fn (string $name) => $permissionMap[$name])->all()
        );
        Role::where('name', 'Kasir')->firstOrFail()->permissions()->sync(
            collect(['pos.use', 'sales.create', 'sales.view_own'])->map(fn (string $name) => $permissionMap[$name])->all()
        );

        $superAdmin = Role::where('name', 'Super Admin')->firstOrFail();
        User::firstOrCreate(
            ['email' => 'admin@kasir.test'],
            [
                'name' => 'Super Admin',
                'username' => 'admin',
                'password' => Hash::make('password'),
                'role_id' => $superAdmin->id,
                'is_active' => true,
            ]
        );

        foreach ([
            'tax_percent' => '0',
            'transaction_prefix' => 'TRX',
            'store_name' => 'Bisa Ngopi',
        ] as $key => $value) {
            DB::table('store_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        if (Schema::hasTable('rifki_kategori') && Schema::hasTable('rifki_menu_kasir')) {
            $categories = [];
            foreach (DB::table('rifki_kategori')->get() as $legacyCategory) {
                $categories[$legacyCategory->rifki_id_kategori] = Category::firstOrCreate(
                    ['name' => $legacyCategory->rifki_nama_kategori],
                    ['is_active' => true]
                )->id;
            }

            foreach (DB::table('rifki_menu_kasir')->get() as $legacyProduct) {
                Product::firstOrCreate(
                    ['sku' => 'OLD-'.$legacyProduct->rifki_id_menu],
                    [
                        'category_id' => $categories[$legacyProduct->rifki_id_kategori] ?? null,
                        'name' => $legacyProduct->rifki_nama_menu,
                        'cost' => '0.00',
                        'price' => number_format((float) $legacyProduct->rifki_harga, 2, '.', ''),
                        'stock' => 0,
                        'minimum_stock' => 0,
                        'image' => $legacyProduct->rifki_image ?: null,
                        'is_active' => $legacyProduct->rifki_status_menu === 'tersedia',
                    ]
                );
            }
        }

        if (Product::count() === 0) {
            $legacyMenu = [
                [9, 'Makanan', 'Seblak', '623449a46ea3d.jpg', '11000.00'],
                [10, 'desert', 'Franch Fries', '62344a16d9bdc.jpg', '14000.00'],
                [11, 'desert', 'Pisang Keju', '62344958eed82.jpg', '12000.00'],
                [12, 'Minuman', 'Juice', '62344a7d79a11.jpg', '8000.00'],
                [13, 'Makanan', 'Cireng', '623a98208f468.jpg', '13000.00'],
                [14, 'Minuman', 'Cappucion Latte', '623d588ff3c16.jpg', '23000.00'],
            ];

            foreach ($legacyMenu as [$legacyId, $categoryName, $name, $image, $price]) {
                $category = Category::firstOrCreate(['name' => $categoryName], ['is_active' => true]);
                Product::firstOrCreate(
                    ['sku' => 'OLD-'.$legacyId],
                    [
                        'category_id' => $category->id,
                        'name' => $name,
                        'cost' => '0.00',
                        'price' => $price,
                        'stock' => 0,
                        'minimum_stock' => 0,
                        'image' => $image,
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
