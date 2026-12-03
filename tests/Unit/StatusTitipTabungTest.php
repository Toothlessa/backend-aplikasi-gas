<?php

namespace Tests\Unit;

use App\Enums\StatusTitipTabung;
use PHPUnit\Framework\TestCase;

class StatusTitipTabungTest extends TestCase
{
    public function test_penurunan_status_dari_jumlah_diambil(): void
    {
        $this->assertSame(StatusTitipTabung::DITITIPKAN, StatusTitipTabung::fromJumlah(0, 40));
        $this->assertSame(StatusTitipTabung::SEBAGIAN, StatusTitipTabung::fromJumlah(1, 40));
        $this->assertSame(StatusTitipTabung::SEBAGIAN, StatusTitipTabung::fromJumlah(25, 40));
        $this->assertSame(StatusTitipTabung::SEBAGIAN, StatusTitipTabung::fromJumlah(39, 40));
        $this->assertSame(StatusTitipTabung::SELESAI, StatusTitipTabung::fromJumlah(40, 40));
        $this->assertSame(StatusTitipTabung::SELESAI, StatusTitipTabung::fromJumlah(1, 1));
    }

    public function test_aturan_edit_hapus_dan_catat_pengambilan(): void
    {
        $this->assertTrue(StatusTitipTabung::DITITIPKAN->canBeEdited());
        $this->assertTrue(StatusTitipTabung::SEBAGIAN->canBeEdited());
        $this->assertFalse(StatusTitipTabung::SELESAI->canBeEdited());
        $this->assertFalse(StatusTitipTabung::DIBATALKAN->canBeEdited());

        $this->assertTrue(StatusTitipTabung::DITITIPKAN->canBeDeleted());
        $this->assertTrue(StatusTitipTabung::DIBATALKAN->canBeDeleted());
        $this->assertFalse(StatusTitipTabung::SEBAGIAN->canBeDeleted());
        $this->assertFalse(StatusTitipTabung::SELESAI->canBeDeleted());

        $this->assertTrue(StatusTitipTabung::DITITIPKAN->canRecordPickup());
        $this->assertTrue(StatusTitipTabung::SEBAGIAN->canRecordPickup());
        $this->assertFalse(StatusTitipTabung::SELESAI->canRecordPickup());
        $this->assertFalse(StatusTitipTabung::DIBATALKAN->canRecordPickup());
    }
}
