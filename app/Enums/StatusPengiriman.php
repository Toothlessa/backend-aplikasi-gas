<?php

namespace App\Enums;

enum StatusPengiriman: string
{
    case PENDING = 'pending';
    case SEBAGIAN = 'sebagian';
    case SELESAI = 'selesai';
    case DIBATALKAN = 'dibatalkan';
    case VOID = 'VOID';

    public static function fromJumlah(int $jumlahTerkirim, int $jumlah): self
    {
        if ($jumlahTerkirim <= 0) {
            return self::PENDING;
        }

        if ($jumlahTerkirim < $jumlah) {
            return self::SEBAGIAN;
        }

        return self::SELESAI;
    }

    public function canRecordFulfillment(): bool
    {
        return in_array($this, [self::PENDING, self::SEBAGIAN], true);
    }

    public function canBeCancelled(): bool
    {
        return in_array($this, [self::PENDING, self::SEBAGIAN], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Menunggu Pengiriman',
            self::SEBAGIAN => 'Dikirim Sebagian',
            self::SELESAI => 'Selesai',
            self::DIBATALKAN => 'Dibatalkan',
            self::VOID => 'Void',
        };
    }
}
