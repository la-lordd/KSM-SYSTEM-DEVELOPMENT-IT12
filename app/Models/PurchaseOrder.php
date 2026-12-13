<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use HasFactory;

    protected $primaryKey = 'purchase_order_id';

    protected $fillable = [
        'supp_id',
        'order_date',
        'expected_date',
        'status',
        'notes',
    ];

    protected $casts = [
        'order_date' => 'date',
        'expected_date' => 'date',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supp_id', 'supp_id');
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id', 'purchase_order_id');
    }

    public function getPoNumberAttribute(): string
    {
        return 'PO-'.str_pad((string) $this->purchase_order_id, 6, '0', STR_PAD_LEFT);
    }
}
