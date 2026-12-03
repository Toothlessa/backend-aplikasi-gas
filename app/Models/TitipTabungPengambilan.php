<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TitipTabungPengambilan extends Model
{
    use HasFactory;

    protected $table = 'titip_tabung_pengambilan';

    protected $primaryKey = 'id';

    protected $keyType = 'int';

    public $timestamps = true;

    public $incrementing = true;

    protected $fillable = [
        'titip_tabung_id',
        'jumlah',
        'tanggal_ambil',
        'catatan',
        'user_id',
        'voided_at',
        'void_reason',
        'voided_by',
    ];

    public function titipTabung(): BelongsTo
    {
        return $this->belongsTo(TitipTabung::class, 'titip_tabung_id', 'id');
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
            'titip_tabung_id' => 'integer',
            'jumlah' => 'integer',
            'tanggal_ambil' => 'date:Y-m-d',
            'user_id' => 'integer',
            'voided_at' => 'datetime',
            'voided_by' => 'integer',
        ];
    }
}
