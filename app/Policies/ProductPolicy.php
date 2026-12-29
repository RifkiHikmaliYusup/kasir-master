<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('Super Admin', 'Admin', 'Kasir');
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('products.manage');
    }

    public function update(User $user, Product $product): bool
    {
        return $user->hasPermissionTo('products.manage');
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->hasPermissionTo('products.manage')
            && ! $product->saleItems()->exists();
    }
}
