<?php

namespace App\Enums;

enum StatusTitipTabung: string
{
    case DITITIPKAN = 'dititipkan';
    case SEBAGIAN = 'sebagian';
    case SELESAI = 'selesai';
    case DIBATALKAN = 'dibatalkan';
    case VOID = 'VOID';

    /**
     * Turunkan status berdasarkan jumlah_diambil dan jumlah awal.
     * Status dibatalkan bersifat final dan tidak ikut diturunkan.
     */
    public static function fromJumlah(int $jumlahDiambil, int $jumlah): self
    {
        if ($jumlahDiambil <= 0) {
            return self::DITITIPKAN;
        }

        if ($jumlahDiambil < $jumlah) {
            return self::SEBAGIAN;
        }

        return self::SELESAI;
    }

    /**
     * Cek apakah data boleh diubah (PUT) pada status ini.
     */
    public function canBeEdited(): bool
    {
        return in_array($this, [self::DITITIPKAN, self::SEBAGIAN], true);
    }

    /**
     * Cek apakah data boleh dihapus (soft delete) pada status ini.
     */
    public function canBeDeleted(): bool
    {
        return in_array($this, [self::DITITIPKAN, self::DIBATALKAN], true);
    }

    /**
     * Cek apakah pengambilan baru dapat dicatat pada status ini.
     */
    public function canRecordPickup(): bool
    {
        return in_array($this, [self::DITITIPKAN, self::SEBAGIAN], true);
    }

    /**
     * Label status dalam bahasa Indonesia.
     */
    public function label(): string
    {
        return match ($this) {
            self::DITITIPKAN => 'Dititipkan',
            self::SEBAGIAN => 'Diambil Sebagian',
            self::SELESAI => 'Selesai',
            self::DIBATALKAN => 'Dibatalkan',
            self::VOID => 'Void',
        };
    }
}
