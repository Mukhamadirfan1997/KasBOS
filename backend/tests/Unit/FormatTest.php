<?php

namespace Tests\Unit;

use App\Support\Format;
use Tests\TestCase;

class FormatTest extends TestCase
{
    public function test_rupiah(): void
    {
        $this->assertSame('Rp 1.453.500', Format::rupiah(1453500));
        $this->assertSame('Rp 0', Format::rupiah(0));
        $this->assertSame('Rp -250.000', Format::rupiah(-250000));
        $this->assertSame('1.453.500', Format::angka(1453500));
    }

    public function test_tanggal_indo(): void
    {
        $this->assertSame('3 Februari 2026', Format::tanggalIndo('2026-02-03'));
        $this->assertSame('', Format::tanggalIndo(null));
    }

    public function test_terbilang(): void
    {
        $this->assertSame('nol', Format::terbilang(0));
        $this->assertSame('seratus', Format::terbilang(100));
        $this->assertSame('seribu', Format::terbilang(1000));
        $this->assertSame('satu juta empat ratus lima puluh tiga ribu lima ratus', Format::terbilang(1453500));
        $this->assertSame('dua belas', Format::terbilang(12));
        $this->assertSame('sebelas', Format::terbilang(11));
    }
}
