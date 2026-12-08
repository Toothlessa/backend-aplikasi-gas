<?php

namespace App\Models;

use App\Enums\StatusPengiriman;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pengiriman extends Model
{
    use HasFactory;

    protected $table = 'pengiriman';

    protected $primaryKey = 'id';

    protected $keyType = 'int';

    public $timestamps = true;

    public $incrementing = true;

    protected $fillable = [
        'transaction_id',
        'customer_id',
        'item_id',
        'tanggal_kirim',
        'jumlah',
        'jumlah_terkirim',
        'status',
        'catatan',
        'user_id',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id', 'id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function masterItem(): BelongsTo
    {
        return $this->belongsTo(MasterItem::class, 'item_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function pemenuhan(): HasMany
    {
        return $this->hasMany(PengirimanPemenuhan::class, 'pengiriman_id', 'id')
            ->orderByDesc('tanggal_pemenuhan')
            ->orderByDesc('id');
    }

    public function getSisaAttribute(): int
    {
        if ($this->status === StatusPengiriman::VOID) {
            return 0;
        }

        return max(0, (int) $this->jumlah - (int) $this->jumlah_terkirim);
    }

    protected function casts(): array
    {
        return [
            'transaction_id' => 'integer',
            'customer_id' => 'integer',
            'item_id' => 'integer',
            'user_id' => 'integer',
            'jumlah' => 'integer',
            'jumlah_terkirim' => 'integer',
            'tanggal_kirim' => 'date:Y-m-d',
            'status' => StatusPengiriman::class,
        ];
    }
}
