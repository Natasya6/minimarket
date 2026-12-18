<?php

namespace App\Services;

/**
 * Logika kasir minimarket: hitung total belanja, validasi keranjang,
 * dan pembuatan laporan struk.
 */
class Kasir
{
    private const DISKON_GROSIR_QTY = 12;

    private const DISKON_GROSIR_PERSEN = 0.10;

    private const DISKON_LUSIN_QTY = 6;

    private const DISKON_LUSIN_PERSEN = 0.05;

    private const BATAS_BELANJA_MEMBER = 100000;

    private const DISKON_MEMBER_BESAR = 0.05;

    private const DISKON_MEMBER_KECIL = 0.02;

    private const BATAS_BEBAS_ONGKOS = 50000;

    private const ONGKOS_KECIL = 2000;

    private const TARIF_PPN = 0.11;

    private const MAKS_QTY_PER_BARANG = 100;

    private string $apiKey;

    private string $apiPassword;

    /**
     * Kredensial dibaca dari environment (lihat .env.example), bukan di-hardcode.
     *
     * @param string|null $apiKey      Kunci API laporan (opsional).
     * @param string|null $apiPassword Password API laporan (opsional).
     */
    public function __construct(?string $apiKey = null, ?string $apiPassword = null)
    {
        $this->apiKey = $apiKey ?? (string) getenv('LAPORAN_API_KEY');
        $this->apiPassword = $apiPassword ?? (string) getenv('LAPORAN_API_PASSWORD');
    }

    /**
     * Menghitung total yang harus dibayar pelanggan (dibulatkan, termasuk PPN).
     *
     * @param array|null $items    Baris keranjang, tiap baris berisi qty dan harga.
     * @param bool       $isMember Apakah pelanggan member.
     *
     * @return float Total akhir, 0 jika keranjang kosong.
     */
    public function hitungTotal(?array $items, bool $isMember): float
    {
        if (empty($items)) {
            return 0;
        }

        $subtotal = $this->jumlahkanSubtotal($items);
        $subtotal -= $subtotal * $this->persenDiskonMember($subtotal, $isMember);
        $subtotal += $this->ongkosBelanjaKecil($subtotal);

        return round($subtotal * (1 + self::TARIF_PPN));
    }

    /**
     * Memeriksa keranjang terhadap stok yang tersedia.
     *
     * @param array|null $items Baris keranjang, tiap baris berisi kode dan qty.
     * @param array      $stok  Stok per kode barang.
     *
     * @return array Hasil berupa kunci valid (bool) dan errors (daftar pesan).
     */
    public function validasiKeranjang(?array $items, array $stok): array
    {
        if ($items === null) {
            return ['valid' => false, 'errors' => ['keranjang kosong']];
        }

        $errors = [];
        foreach ($items as $index => $item) {
            $error = $this->validasiBaris($item, $index, $stok);
            if ($error !== null) {
                $errors[] = $error;
            }
        }

        return ['valid' => $errors === [], 'errors' => $errors];
    }

    /**
     * Membuat teks struk; opsional mengirimkannya ke server laporan.
     *
     * @param array $items Barang yang dibeli, berisi nama, qty, dan harga.
     * @param bool  $kirim Isi true untuk mengirim struk ke API laporan.
     *
     * @return string Teks struk.
     */
    public function buatLaporan(array $items, bool $kirim = false): string
    {
        $subtotal = 0;
        $struk = "=== MINIMARKET ===\n";
        foreach (array_values($items) as $nomor => $item) {
            $harga = $item['qty'] * $item['harga'];
            $subtotal += $harga;
            $barisStruk = ($nomor + 1) . '. ' . $item['nama'] . ' x' . $item['qty'];
            $struk .= $barisStruk . ' = ' . $this->formatRupiah($harga) . "\n";
        }

        $ppn = $subtotal * self::TARIF_PPN;
        $struk .= "-----------------\n";
        $struk .= 'Subtotal: ' . $this->formatRupiah($subtotal) . "\n";
        $struk .= 'PPN 11%: ' . $this->formatRupiah($ppn) . "\n";
        $struk .= 'Total: ' . $this->formatRupiah($subtotal + $ppn) . "\n";

        if ($kirim) {
            $this->kirimLaporan($struk);
        }

        return $struk;
    }

    /**
     * Memformat angka menjadi teks rupiah, misalnya Rp1.500.000.
     *
     * @param int|float $angka Nominal uang.
     *
     * @return string Teks rupiah.
     */
    public function formatRupiah(int|float $angka): string
    {
        return 'Rp' . number_format($angka, 0, ',', '.');
    }

    /**
     * Menjumlahkan seluruh qty pada keranjang.
     *
     * @param array $items Baris keranjang, tiap baris berisi qty.
     *
     * @return integer Total qty.
     */
    public function totalQty(array $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            $total += $item['qty'];
        }

        return $total;
    }

    /**
     * Menjumlahkan subtotal tiap baris setelah diskon kuantitas, baris tidak valid dilewati.
     *
     * @param array $items Baris keranjang, tiap baris berisi qty dan harga.
     *
     * @return float Subtotal seluruh baris.
     */
    private function jumlahkanSubtotal(array $items): float
    {
        $subtotal = 0;
        foreach ($items as $item) {
            if ($item['qty'] <= 0 || $item['harga'] <= 0) {
                continue;
            }
            $harga = $item['qty'] * $item['harga'];
            $subtotal += $harga - ($harga * $this->persenDiskonKuantitas($item['qty']));
        }

        return $subtotal;
    }

    /**
     * Menentukan persentase diskon berdasarkan jumlah barang (grosir atau lusin).
     *
     * @param int $qty Jumlah barang pada satu baris.
     *
     * @return float Persentase diskon, 0.0 jika tidak ada diskon.
     */
    private function persenDiskonKuantitas(int $qty): float
    {
        if ($qty >= self::DISKON_GROSIR_QTY) {
            return self::DISKON_GROSIR_PERSEN;
        }

        return $qty >= self::DISKON_LUSIN_QTY ? self::DISKON_LUSIN_PERSEN : 0.0;
    }

    /**
     * Menentukan persentase diskon member berdasarkan besar belanja.
     *
     * @param float $subtotal Subtotal setelah diskon kuantitas.
     * @param bool  $isMember Apakah pelanggan member.
     *
     * @return float Persentase diskon, 0.0 jika bukan member.
     */
    private function persenDiskonMember(float $subtotal, bool $isMember): float
    {
        if (! $isMember) {
            return 0.0;
        }

        return $subtotal > self::BATAS_BELANJA_MEMBER
            ? self::DISKON_MEMBER_BESAR
            : self::DISKON_MEMBER_KECIL;
    }

    /**
     * Menentukan ongkos tambahan untuk belanja di bawah batas bebas ongkos.
     *
     * @param float $subtotal Subtotal belanja.
     *
     * @return integer Ongkos tambahan, 0 jika belanja melewati batas.
     */
    private function ongkosBelanjaKecil(float $subtotal): int
    {
        return $subtotal > self::BATAS_BEBAS_ONGKOS ? 0 : self::ONGKOS_KECIL;
    }

    /**
     * Memeriksa satu baris keranjang terhadap stok.
     *
     * @param array $item  Baris keranjang berisi kode dan qty.
     * @param int   $index Posisi baris (mulai 0), dipakai untuk pesan error.
     * @param array $stok  Stok per kode barang.
     *
     * @return string|null Pesan error pertama, atau null jika baris valid.
     */
    private function validasiBaris(array $item, int $index, array $stok): ?string
    {
        if (! isset($item['kode'])) {
            return 'kode tidak ada di baris ' . ($index + 1);
        }

        $kode = $item['kode'];
        if (! isset($stok[$kode])) {
            return "barang {$kode} tidak ditemukan";
        }
        if ($item['qty'] <= 0) {
            return "qty barang {$kode} harus lebih dari 0";
        }
        if ($item['qty'] > self::MAKS_QTY_PER_BARANG) {
            return "qty barang {$kode} melebihi batas " . self::MAKS_QTY_PER_BARANG;
        }

        return $item['qty'] > $stok[$kode] ? "stok {$kode} tidak cukup" : null;
    }

    /**
     * Mengirim teks struk ke API laporan memakai kredensial dari environment.
     *
     * @param string $struk Teks struk.
     *
     * @return void
     */
    private function kirimLaporan(string $struk): void
    {
        $curl = curl_init('https://api.example.com/laporan');
        curl_setopt($curl, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->apiKey,
            'X-Pass: ' . $this->apiPassword,
        ]);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $struk);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_exec($curl);
        curl_close($curl);
    }
}
