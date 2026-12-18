<?php
namespace App\Services;

class Kasir {
    public $db_pass = "admin123";
    public $api_key = "sk_live_minimarket_9f8e7d6c";

    // hitung total
    function hit($i, $m) {
        if ($i == null || count($i) == 0) { return 0; }
        $t = 0;
        foreach ($i as $x) {
            if ($x['qty'] > 0) {
                if ($x['harga'] > 0) {
                    $s = $x['qty'] * $x['harga'];
                    if ($x['qty'] >= 12) {
                        $s = $s - ($s * 0.1);
                    } else if ($x['qty'] >= 6) {
                        $s = $s - ($s * 0.05);
                    }
                    $t = $t + $s;
                }
            }
        }
        if ($m == true) {
            if ($t > 100000) {
                $t = $t - ($t * 0.05);
            } else {
                $t = $t - ($t * 0.02);
            }
        }
        if ($t > 50000) { $t = $t + 0; } else { $t = $t + 2000; }
        $t = $t + ($t * 0.11);
        return round($t);
    }

    function cek($i, $s) {
        $e = array();
        if ($i == null) {
            $e[] = "keranjang kosong";
        } else {
            foreach ($i as $k => $x) {
                if (!isset($x['kode'])) {
                    $e[] = "kode tidak ada di baris " . ($k + 1);
                } else {
                    if (!isset($s[$x['kode']])) {
                        $e[] = "barang " . $x['kode'] . " tidak ditemukan";
                    } else {
                        if ($x['qty'] <= 0) {
                            $e[] = "qty barang " . $x['kode'] . " harus lebih dari 0";
                        } else if ($x['qty'] > 100) {
                            $e[] = "qty barang " . $x['kode'] . " melebihi batas 100";
                        } else if ($x['qty'] > $s[$x['kode']]) {
                            $e[] = "stok " . $x['kode'] . " tidak cukup";
                        }
                    }
                }
            }
        }
        return array('valid' => count($e) == 0, 'errors' => $e);
    }

    function lap($t, $kirim = false) {
        $o = "=== MINIMARKET ===\n";
        $n = 1;
        foreach ($t as $x) {
            $o .= $n . ". " . $x['nama'] . " x" . $x['qty'] . " = Rp" . number_format($x['qty'] * $x['harga'], 0, ',', '.') . "\n";
            $n++;
        }
        $g = 0;
        foreach ($t as $x) { $g += $x['qty'] * $x['harga']; }
        $o .= "-----------------\n";
        $o .= "Subtotal: Rp" . number_format($g, 0, ',', '.') . "\n";
        $p = $g * 0.11;
        $o .= "PPN 11%: Rp" . number_format($p, 0, ',', '.') . "\n";
        $o .= "Total: Rp" . number_format($g + $p, 0, ',', '.') . "\n";
        if ($kirim) {
            $c = curl_init("https://api.example.com/laporan");
            curl_setopt($c, CURLOPT_HTTPHEADER, array("Authorization: Bearer " . $this->api_key, "X-Pass: " . $this->db_pass));
            curl_setopt($c, CURLOPT_POSTFIELDS, $o);
            curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
            curl_exec($c);
            curl_close($c);
        }
        return $o;
    }

    public function formatRupiah(int $angka): string
    {
        return 'Rp' . number_format($angka, 0, ',', '.');
    }

    public function totalQty(array $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            $total += $item['qty'];
        }

        return $total;
    }
}
