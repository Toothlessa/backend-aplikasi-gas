<?php

namespace App\Models;

use App\Models\Traits\Blameable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Asset extends Model
{
    use Blameable;

    protected $table = "assets";
    protected $primaryKey = "id";
    protected $keyType = "int";
    public $timestamps = true;
    public $incrementing = true;

    protected $fillable = [
        'owner_id',
        'item_id',
        'quantity',
        'flag',
        'cogs',
        'selling_price',
        'description',
        'created_by',
        'updated_by',
    ];

    protected $appends = [
        'flag',
    ];

    public function assetOwner(): BelongsTo
    {
        return $this->belongsTo(AssetOwner::class, "owner_id", "id");
    }

    public function asset_owner(): BelongsTo
    {
        return $this->assetOwner();
    }

    public function masterItem(): BelongsTo
    {
        return $this->belongsTo(MasterItem::class, 'item_id', 'id');
    }

    public function master_item(): BelongsTo
    {
        return $this->masterItem();
    }

    public function getFlagAttribute(): string
    {
        if (!empty($this->attributes['flag'])) {
            return $this->attributes['flag'];
        }

        return $this->quantity < 0 ? 'KELUAR' : 'MASUK';
    }

    public function getCogsPerUnitAttribute(): float
    {
        return $this->quantity ? $this->cogs / $this->quantity : 0;
    }

    public function getSellingPricePerUnitAttribute(): float
    {
        return $this->quantity ? $this->selling_price / $this->quantity : 0;
    }

    protected function casts(): array
    {
        return [
            'owner_id'      => 'integer',
            'item_id'       => 'integer',
            'quantity'      => 'integer',
            'cogs'          => 'integer',
            'selling_price' => 'integer',
        ];
    }
}
