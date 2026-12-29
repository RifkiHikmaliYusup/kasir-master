<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('sales.view_all') || $user->hasPermissionTo('sales.view_own');
    }

    public function view(User $user, Sale $sale): bool
    {
        return $user->hasPermissionTo('sales.view_all')
            || ($user->hasPermissionTo('sales.view_own') && $sale->cashier_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('sales.create');
    }

    public function cancel(User $user): bool
    {
        return $user->hasRole('Super Admin', 'Admin');
    }
}
