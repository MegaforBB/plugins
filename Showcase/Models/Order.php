<?php

declare(strict_types=1);

namespace Plugins\Showcase\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    protected $table = 'showcase_orders';
    protected $fillable = ['item_id', 'buyer_id', 'seller_id', 'mode', 'price_cents', 'currency', 'commission_cents', 'seller_earn_cents', 'status', 'buyer_note', 'confirmed_by', 'confirmed_at'];
    protected $casts = ['confirmed_at' => 'datetime'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }
}
