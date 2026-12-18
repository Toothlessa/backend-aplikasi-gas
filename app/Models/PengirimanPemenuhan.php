<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengirimanPemenuhan extends Model
{
    use HasFactory;

    protected $table = 'pengiriman_pemenuhan';

    protected $primaryKey = 'id';

    protected $keyType = 'int';

    public $timestamps = true;

    public $incrementing = true;

    protected $fillable = [
        'pengiriman_id',
        'jumlah',
        'tanggal_pemenuhan',
        'catatan',
        'user_id',
        'voided_at',
        'void_reason',
        'voided_by',
    ];

    public function pengiriman(): BelongsTo
    {
        return $this->belongsTo(Pengiriman::class, 'pengiriman_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function voidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by', 'id');
    }

    public function getIsVoidAttribute(): bool
    {
        return $this->voided_at !== null;
    }

    protected function casts(): array
    {
        return [
            'pengiriman_id' => 'integer',
            'jumlah' => 'integer',
            'tanggal_pemenuhan' => 'date:Y-m-d',
            'user_id' => 'integer',
            'voided_at' => 'datetime',
            'voided_by' => 'integer',
        ];
    }
}
