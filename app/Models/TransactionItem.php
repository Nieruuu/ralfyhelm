<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionItem extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'transaction_id',
        'product_id',
        'quantity',
        'unit_price',
        'cost_at_sale',
        'discount_amount',
        'service_fee',
        'service_note',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'unit_price'      => 'decimal:2',
            'cost_at_sale'    => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'service_fee'     => 'decimal:2',
            'subtotal'        => 'decimal:2',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
