<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory;

    public const LOW_STOCK_THRESHOLD = 10;

    public const UPDATED_AT = null;

    protected $fillable = [
        'material_id',
        'user_id',
        'type',
        'quantity',
        'stock_after',
        'reference_code',
        'note',
    ];

    protected $casts = [
        'material_id' => 'integer',
        'user_id' => 'integer',
        'quantity' => 'integer',
        'stock_after' => 'integer',
        'created_at' => 'datetime',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
