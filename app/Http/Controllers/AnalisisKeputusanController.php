<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AnalisisKeputusanController extends Controller
{
    /**
     * Mengambil pengaturan AHP dari database.
     */
    private function ambilPengaturanAHP()
    {
        return DB::table('ahp_settings')->first()
            ?? (object) [
                'c1_c2' => 1 / 3,
                'c1_c3' => 3,
                'c2_c3' => 5,
            ];
    }

    /**
     * Menghitung bobot AHP berdasarkan nilai Saaty.
     */
    private function hitungDataAHP()
    {
        $setting = $this->ambilPengaturanAHP();

        $x = (float) $setting->c1_c2;
        $y = (float) $setting->c1_c3;
        $z = (float) $setting->c2_c3;

        if ($x <= 0 || $y <= 0 || $z <= 0) {
            throw new \RuntimeException('Nilai Saaty harus lebih besar dari nol.');
        }

        $matriks = [
            [1, $x, $y],
            [1 / $x, 1, $z],
            [1 / $y, 1 / $z, 1],
        ];

        $jumlahKolom = [];

        for ($j = 0; $j < 3; $j++) {
            $jumlahKolom[$j] = 0;

            for ($i = 0; $i < 3; $i++) {
                $jumlahKolom[$j] += $matriks[$i][$j];
            }
        }

        $normalisasi = [];
        $bobot = [];

        for ($i = 0; $i < 3; $i++) {
            for ($j = 0; $j < 3; $j++) {
                $normalisasi[$i][$j] =
                    $matriks[$i][$j] / $jumlahKolom[$j];
            }

            $bobot[$i] = array_sum($normalisasi[$i]) / 3;
        }

        // Menampilkan nilai sebagai pecahan (1/2 sampai 1/9) atau bilangan bulat.
        $formatNilai = function ($value) {
            if (abs($value - round($value)) < 0.000001) {
                return (string) (int) round($value);
            }

            for ($p = 2; $p <= 9; $p++) {
                if (abs($value - 1 / $p) < 0.000001) {
                    return '1/' . $p;
                }
            }

            return rtrim(
                rtrim(number_format($value, 4, '.', ''), '0'),
                '.'
            );
        };

        $teksMatriks = [];

        for ($i = 0; $i < 3; $i++) {
            for ($j = 0; $j < 3; $j++) {
                $teksMatriks[$i][$j] =
                    $formatNilai($matriks[$i][$j]);
            }
        }

        return [
            'setting' => $setting,
            'matriks' => $matriks,
            'teksMatriks' => $teksMatriks,
            'jumlahKolom' => $jumlahKolom,
            'normalisasi' => $normalisasi,

            'bobot' => [
                'terakhir_belanja' => $bobot[0],
                'jumlah_pesanan' => $bobot[1],
                'total_belanja' => $bobot[2],
            ],
        ];
    }

    /**
     * Menampilkan halaman utama analisis.
     */
    public function index(Request $request)
    {
        $bulan = $request->input('bulan', now()->format('Y-m'));

        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            abort(400, 'Format bulan tidak valid.');
        }

        $data = $this->hitungPerangkingan($bulan);

        return view('analisis.index', [
            'bulan' => $bulan,
            'ranking' => $data,
            'topFive' => $data->take(5),
            'totalPelanggan' => $data->count(),
            'totalTransaksi' => $data->sum('jumlah_pesanan'),
            'totalBelanja' => $data->sum('total_belanja'),
            'pemenang' => $data->first(),
        ]);
    }

    /**
     * Menampilkan detail perhitungan AHP dan SAW.
     */
    public function detail(Request $request)
    {
        $bulan = $request->input('bulan', now()->format('Y-m'));

        if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            abort(400, 'Format bulan tidak valid.');
        }

        $ahp = $this->hitungDataAHP();
        $data = $this->hitungPerangkingan($bulan);

        return view('analisis.detail', [
            'bulan' => $bulan,
            'ranking' => $data,
            'bobot' => $ahp['bobot'],
            'setting' => $ahp['setting'],
            'matriks' => $ahp['matriks'],
            'teksMatriks' => $ahp['teksMatriks'],
            'jumlahKolom' => $ahp['jumlahKolom'],
            'normalisasi' => $ahp['normalisasi'],
        ]);
    }

    /**
     * Mengubah input seperti "1/3" atau "3" menjadi angka desimal.
     */
    private function ubahPecahan($nilai)
    {
        $nilai = trim(str_replace(',', '.', (string) $nilai));

        if (preg_match('/^(\d+(?:\.\d+)?)\s*\/\s*(\d+(?:\.\d+)?)$/', $nilai, $m)
            && (float) $m[2] > 0) {
            return (float) $m[1] / (float) $m[2];
        }

        return $nilai;
    }

    /**
     * Menyimpan nilai perbandingan Saaty.
     */
    public function simpanPerbandinganAHP(Request $request)
    {
        // Ubah "1/3" menjadi desimal sebelum divalidasi
        $request->merge([
            'c1_c2' => $this->ubahPecahan($request->input('c1_c2')),
            'c1_c3' => $this->ubahPecahan($request->input('c1_c3')),
            'c2_c3' => $this->ubahPecahan($request->input('c2_c3')),
        ]);

        $validated = $request->validate([
            'c1_c2' => ['required', 'numeric', 'gt:0', 'between:0.111111,9'],
            'c1_c3' => ['required', 'numeric', 'gt:0', 'between:0.111111,9'],
            'c2_c3' => ['required', 'numeric', 'gt:0', 'between:0.111111,9'],
            'bulan' => ['nullable', 'date_format:Y-m'],
        ]);

        DB::table('ahp_settings')->updateOrInsert(
            ['id' => 1],
            [
                'c1_c2' => $validated['c1_c2'],
                'c1_c3' => $validated['c1_c3'],
                'c2_c3' => $validated['c2_c3'],
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return redirect()
            ->route('admin.analisis.detail', [
                'bulan' => $validated['bulan'] ?? now()->format('Y-m')
            ])
            ->with('success', 'Nilai Saaty berhasil disimpan dan perhitungan diperbarui.');
    }

    /**
     * Mengambil transaksi dibayar dan menghitung nilai SAW.
     */
    private function hitungPerangkingan($bulan)
    {
        $tanggal = Carbon::createFromFormat('!Y-m', $bulan);

        $awalBulan = $tanggal->copy()->startOfMonth();

        // Untuk bulan berjalan, gunakan tanggal hari ini.
        // Untuk bulan sebelumnya, gunakan akhir bulan.
        $akhirPeriode = $tanggal->format('Y-m') === now()->format('Y-m')
            ? now()->endOfDay()
            : $tanggal->copy()->endOfMonth()->endOfDay();

        $pembeli = DB::table('pembeli as p')
            ->join('pesanans as ps', 'ps.pembeli_id', '=', 'p.id_pembeli')
            ->where('ps.status_pembayaran', 'Dibayar')
            ->whereBetween('ps.dibayar_pada', [
                $awalBulan->toDateTimeString(),
                $akhirPeriode->toDateTimeString()
            ])
            ->select(
                'p.id_pembeli',
                'p.nama',
                'p.email',
                'p.no_telp',
                DB::raw('COUNT(*) as jumlah_pesanan'),
                DB::raw('SUM(ps.total_harga) as total_belanja'),
                DB::raw('MAX(ps.dibayar_pada) as terakhir_belanja')
            )
            ->groupBy('p.id_pembeli', 'p.nama', 'p.email', 'p.no_telp')
            ->get();

        // Belum ada transaksi dibayar pada periode ini.
        if ($pembeli->isEmpty()) {
            return collect();
        }

        // Menghitung kriteria C1: jarak hari sejak belanja terakhir.
        foreach ($pembeli as $item) {
            $hari = Carbon::parse($item->terakhir_belanja)
                ->startOfDay()
                ->diffInDays($akhirPeriode->copy()->startOfDay());

            $item->jarak_hari = $hari + 1;
        }

        // Nilai maksimum dan minimum untuk normalisasi SAW.
        $minHari = $pembeli->min('jarak_hari');
        $maxPesanan = $pembeli->max('jumlah_pesanan');
        $maxBelanja = $pembeli->max('total_belanja');

        // Mengambil bobot AHP terbaru.
        $bobot = $this->hitungDataAHP()['bobot'];

        foreach ($pembeli as $item) {

            // C1: Cost.
            $item->normalisasi_c1 = $minHari / $item->jarak_hari;

            // C2: Benefit.
            $item->normalisasi_c2 = $maxPesanan > 0
                ? $item->jumlah_pesanan / $maxPesanan
                : 0;

            // C3: Benefit.
            $item->normalisasi_c3 = $maxBelanja > 0
                ? $item->total_belanja / $maxBelanja
                : 0;

            // Menghitung nilai akhir SAW.
            $item->nilai_akhir =
                ($bobot['terakhir_belanja'] * $item->normalisasi_c1) +
                ($bobot['jumlah_pesanan'] * $item->normalisasi_c2) +
                ($bobot['total_belanja'] * $item->normalisasi_c3);
        }

        // Urutkan dari nilai tertinggi.
        $ranking = $pembeli->sortByDesc('nilai_akhir')
            ->values();

        // Berikan nomor peringkat.
        foreach ($ranking as $index => $item) {
            $item->peringkat = $index + 1;
        }

        return $ranking;
    }
}