<?php

namespace App\Models;

use App\Models\Traits\Blameable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssetOwner extends Model
{
    use Blameable;

    protected $table = "asset_owners";
    protected $primaryKey = "id";
    protected $keyType = "int";
    public $timestamps = true;
    public $incrementing = true;

    protected $fillable = [
        'name',
        'active_flag',
        'inactive_date',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'inactive_date' => 'datetime', // pakai 'date' kalau kolomnya bertipe DATE
    ];

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, "owner_id", "id");
    }
}
