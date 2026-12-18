<?php

namespace App\Models;

use App\Enums\StatusTitipTabung;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TitipTabung extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'titip_tabung';

    protected $primaryKey = 'id';

    protected $keyType = 'int';

    public $timestamps = true;

    public $incrementing = true;

    protected $fillable = [
        'customer_id',
        'item_id',
        'jumlah',
        'jumlah_diambil',
        'tanggal_titip',
        'status',
        'biaya',
        'catatan',
        'user_id',
        'transaction_id',
    ];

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

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id', 'id');
    }

    public function pengambilan(): HasMany
    {
        return $this->hasMany(TitipTabungPengambilan::class, 'titip_tabung_id', 'id')
            ->orderByDesc('tanggal_ambil')
            ->orderByDesc('id');
    }

    public function getSisaAttribute(): int
    {
        if ($this->status === StatusTitipTabung::VOID) {
            return 0;
        }

        return max(0, (int) $this->jumlah - (int) $this->jumlah_diambil);
    }

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'item_id' => 'integer',
            'user_id' => 'integer',
            'transaction_id' => 'integer',
            'jumlah' => 'integer',
            'jumlah_diambil' => 'integer',
            'biaya' => 'decimal:2',
            'tanggal_titip' => 'date:Y-m-d',
            'status' => StatusTitipTabung::class,
        ];
    }
}
