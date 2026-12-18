<?php

namespace Tests\Unit;

use App\Services\Kasir;
use PHPUnit\Framework\TestCase;

class KasirTest extends TestCase
{
    private Kasir $kasir;

    protected function setUp(): void
    {
        $this->kasir = new Kasir();
    }

    public function test_hit_returns_zero_for_empty_cart(): void
    {
        $this->assertSame(0, (int) $this->kasir->hit([], false));
        $this->assertSame(0, (int) $this->kasir->hit(null, false));
    }

    public function test_hit_adds_shipping_fee_and_ppn_below_threshold(): void
    {
        $items = [['qty' => 1, 'harga' => 10000]];
        // (10000 + 2000) * 1.11 = 13320
        $this->assertEquals(13320, $this->kasir->hit($items, false));
    }

    public function test_hit_no_fee_above_threshold(): void
    {
        $items = [['qty' => 1, 'harga' => 60000]];
        // 60000 * 1.11 = 66600
        $this->assertEquals(66600, $this->kasir->hit($items, false));
    }

    public function test_hit_item_discount_by_quantity(): void
    {
        $items = [['qty' => 6, 'harga' => 10000]]; // 60000 - 5% = 57000
        $this->assertEquals(63270, $this->kasir->hit($items, false));
        $items = [['qty' => 12, 'harga' => 10000]]; // 120000 - 10% = 108000
        $this->assertEquals(119880, $this->kasir->hit($items, false));
    }

    public function test_hit_member_discount(): void
    {
        $items = [['qty' => 1, 'harga' => 200000]];
        // 200000 - 5% = 190000, *1.11 = 210900
        $this->assertEquals(210900, $this->kasir->hit($items, true));
        $items = [['qty' => 1, 'harga' => 60000]];
        // 60000 - 2% = 58800, *1.11 = 65268
        $this->assertEquals(65268, $this->kasir->hit($items, true));
    }

    public function test_hit_ignores_invalid_rows(): void
    {
        $items = [['qty' => 0, 'harga' => 10000], ['qty' => 2, 'harga' => -5]];
        $this->assertEquals(2220, $this->kasir->hit($items, false));
    }

    public function test_cek_valid_cart(): void
    {
        $result = $this->kasir->cek([['kode' => 'A1', 'qty' => 2]], ['A1' => 10]);
        $this->assertTrue($result['valid']);
        $this->assertSame([], $result['errors']);
    }

    public function test_cek_reports_all_error_kinds(): void
    {
        $stok = ['A1' => 5, 'B2' => 500];
        $this->assertContains('keranjang kosong', $this->kasir->cek(null, $stok)['errors']);
        $this->assertContains('kode tidak ada di baris 1', $this->kasir->cek([['qty' => 1]], $stok)['errors']);
        $this->assertContains('barang Z9 tidak ditemukan', $this->kasir->cek([['kode' => 'Z9', 'qty' => 1]], $stok)['errors']);
        $this->assertContains('qty barang A1 harus lebih dari 0', $this->kasir->cek([['kode' => 'A1', 'qty' => 0]], $stok)['errors']);
        $this->assertContains('qty barang B2 melebihi batas 100', $this->kasir->cek([['kode' => 'B2', 'qty' => 101]], $stok)['errors']);
        $this->assertContains('stok A1 tidak cukup', $this->kasir->cek([['kode' => 'A1', 'qty' => 6]], $stok)['errors']);
    }

    public function test_lap_builds_receipt(): void
    {
        $out = $this->kasir->lap([['nama' => 'Beras', 'qty' => 2, 'harga' => 15000]]);
        $this->assertStringContainsString('=== MINIMARKET ===', $out);
        $this->assertStringContainsString('1. Beras x2 = Rp30.000', $out);
        $this->assertStringContainsString('Subtotal: Rp30.000', $out);
        $this->assertStringContainsString('PPN 11%: Rp3.300', $out);
        $this->assertStringContainsString('Total: Rp33.300', $out);
    }

    public function test_format_rupiah_and_total_qty(): void
    {
        $this->assertSame('Rp1.500.000', $this->kasir->formatRupiah(1500000));
        $this->assertSame(5, $this->kasir->totalQty([['qty' => 2], ['qty' => 3]]));
    }
}
