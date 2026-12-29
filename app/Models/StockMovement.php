<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id', 'user_id', 'quantity_change', 'stock_before',
        'stock_after', 'type', 'reason', 'reference_type', 'reference_id',
    ];
}
