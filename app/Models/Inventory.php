<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::updated(function (Inventory $inventory): void {
            if (! $inventory->wasChanged('curr_stock')) {
                return;
            }
            $previousStock = $inventory->getRawOriginal('curr_stock');
            $currentStock = (float) $inventory->curr_stock;
            if (
                $currentStock > 10
                || ($previousStock !== null && (float) $previousStock <= 10)
            ) {
                return;
            }

            $productName = $inventory->product()->firstOrFail()->name;

            Notification::create([
                'title' => 'Low Stock Alert',
                'message' => "{$productName} is running low ({$inventory->curr_stock} left)",
                'type' => 'low_stock',
            ]);
        });
    }

    protected $primaryKey = 'inv_id';

    protected $fillable = [
        'prod_id',
        'curr_stock',
        'move_type',
        'stock_in',
        'stock_out',
        'move_date',
    ];

    protected $casts = [
        'move_date' => 'date',
        'curr_stock' => 'decimal:2',
        'stock_in' => 'decimal:2',
        'stock_out' => 'decimal:2',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'prod_id', 'prod_id');
    }
}
