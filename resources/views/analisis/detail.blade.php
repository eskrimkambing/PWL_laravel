@extends('dashboard.admin')

@section('title', 'Cara Perhitungan Pelanggan Setia')

@section('content')

@php
    // ================= AHP =================
    $kode = ['C1', 'C2', 'C3'];
    $namaKriteria = ['Terakhir Belanja', 'Jumlah Pesanan', 'Total Belanja'];
    $n = 3;

    // Mengambil matriks dan hasil perhitungan dari controller
    $A = $matriks;
    $teksA = $teksMatriks;
    $R = $normalisasi;
    $w = array_values($bobot);

    // Langkah 3: A x w
    $Aw = [];
    $lambda = [];

    for ($i = 0; $i < $n; $i++) {
        $Aw[$i] = 0;

        for ($j = 0; $j < $n; $j++) {
            $Aw[$i] += $A[$i][$j] * $w[$j];
        }

        $lambda[$i] = $Aw[$i] / $w[$i];
    }

    // Langkah 4: Uji konsistensi
    $lamMaks = array_sum($lambda) / $n;
    $CI = ($lamMaks - $n) / ($n - 1);
    $RI = 0.58;
    $CR = $CI / $RI;

    // ================= SAW =================
    $minHari = $ranking->min('jarak_hari');
    $maxPesanan = $ranking->max('jumlah_pesanan');
    $maxBelanja = $ranking->max('total_belanja');

    $namaField = ['01' => 'c1_c2', '02' => 'c1_c3', '12' => 'c2_c3'];

    $f = fn ($x, $d = 4) => number_format($x, $d, ',', '.');
    $rp = fn ($x) => number_format($x, 0, ',', '.');
@endphp

<style>
    /* Jarak antar langkah perhitungan */
    .langkah-judul {
        margin-top: 1.5rem;
        margin-bottom: .75rem;
        padding-top: .9rem;
        border-top: 1px dashed #eadfd9;
    }
    form + .langkah-judul { margin-top: 1.25rem; }
    /* Langkah 1 tepat di bawah judul: tanpa garis & jarak ekstra */
    h5 + .langkah-judul { margin-top: 0; padding-top: 0; border-top: 0; }
    .rumus-singkat { margin-bottom: .75rem; }
    .tabel-hitung { margin-bottom: .5rem; }
    /* Langkah yang langsung setelah tabel: jarak lebih rapat */
    .table-responsive + .langkah-judul,
    .alert + .langkah-judul { margin-top: .75rem; }

    .saaty-box {
        border: 1px solid #eadfd9;
        border-radius: 12px;
        overflow-x: auto;
        overflow-y: hidden;
        -webkit-overflow-scrolling: touch;
        max-width: 720px;
        background: #fff;
    }
    .saaty-table {
        width: 100%;
        min-width: 600px; /* supaya di HP tabel tidak mengecil, tapi bisa digeser */
        margin: 0;
        border-collapse: collapse;
        text-align: center;
    }
    .saaty-table th,
    .saaty-table td {
        padding: 14px 12px;
        border-bottom: 1px solid #f0e6e0;
        border-right: 1px solid #f0e6e0;
        vertical-align: middle;
    }
    .saaty-table tr > *:last-child { border-right: 0; }
    .saaty-table tbody tr:last-child > * { border-bottom: 0; }

    .saaty-table thead th {
        background: #fbeeea;
        color: #8a1c14;
        font-size: .85rem;
        letter-spacing: .03em;
    }
    .saaty-table .kriteria {
        background: #fdf7f4;
        text-align: left;
        min-width: 150px;
        white-space: nowrap;
    }
    .saaty-table .kriteria small {
        display: block;
        font-weight: 400;
        color: #8c7f7a;
    }
    .saaty-table .sel-tetap {
        background: #f7f5f4;
        color: #6b625e;
        font-weight: 600;
    }
    .saaty-table .sel-tetap small {
        display: block;
        font-weight: 400;
        font-size: .72rem;
        color: #a39a96;
        margin-top: 2px;
    }
    .saaty-table .sel-edit { background: #fffaf3; }
    .saaty-table .sel-edit input {
        max-width: 110px;
        margin: 0 auto;
        text-align: center;
        font-weight: 600;
        border: 1.5px solid #e8a33d;
        border-radius: 8px;
    }
    .saaty-table .sel-edit input:focus {
        border-color: #d9381e;
        box-shadow: 0 0 0 .2rem rgba(217, 56, 30, .15);
    }
    .saaty-table .sel-edit small {
        display: block;
        font-size: .72rem;
        color: #c27d12;
        margin-top: 4px;
    }
    .saaty-table .baris-jumlah > * {
        background: #fbeeea;
        font-weight: 700;
        color: #8a1c14;
    }
    .saaty-legend {
        display: flex;
        gap: 18px;
        flex-wrap: wrap;
        font-size: .82rem;
        color: #6b625e;
        margin: 12px 0;
    }
    .saaty-legend span::before {
        content: "";
        display: inline-block;
        width: 12px;
        height: 12px;
        border-radius: 3px;
        margin-right: 6px;
        vertical-align: -1px;
    }
    .saaty-legend .l-edit::before  { background: #fffaf3; border: 1.5px solid #e8a33d; }
    .saaty-legend .l-tetap::before { background: #f7f5f4; border: 1px solid #d5cfcc; }
</style>

<div class="container-fluid">

    {{-- JUDUL --}}
    <div class="mb-4">
        <h3 class="fw-bold mb-1">Cara Perhitungan Pelanggan Setia</h3>
        <p class="text-secondary mb-0">
            Langkah-langkah perhitungan sampai nilai akhir
        </p>
    </div>

    {{-- PERIODE --}}
    <div class="card mb-4">
        <div class="card-body">
            <strong>Periode:</strong>
            {{ \Carbon\Carbon::createFromFormat('!Y-m', $bulan)->translatedFormat('F Y') }}
        </div>
    </div>

    {{-- PESAN BERHASIL --}}
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- PESAN VALIDASI --}}
    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>Pengaturan gagal disimpan:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ===================== 1. AHP ===================== --}}
    <div class="card mb-4">
        <div class="card-body">

            <h5 class="fw-bold mb-3">
                1. Pembobotan Kriteria dengan AHP
            </h5>

            {{-- LANGKAH 1 --}}
            <div class="langkah-judul">
                Langkah 1 — Matriks perbandingan berpasangan
            </div>

            <div class="rumus-singkat mb-3">
                Ubah nilai perbandingan pada tabel, lalu klik Simpan.
                Nilai kebalikan terisi otomatis.
            </div>

            <form action="{{ route('admin.analisis.simpan-saaty') }}" method="POST">
                @csrf
                <input type="hidden" name="bulan" value="{{ $bulan }}">

                <div class="saaty-box table-responsive">
                    <table class="saaty-table">
                        <thead>
                            <tr>
                                <th class="text-start">Kriteria</th>
                                @foreach ($kode as $k)
                                    <th>{{ $k }}</th>
                                @endforeach
                            </tr>
                        </thead>

                        <tbody>
                            @for ($i = 0; $i < $n; $i++)
                                <tr>
                                    <th class="kriteria">
                                        {{ $kode[$i] }}
                                        <small>{{ $namaKriteria[$i] }}</small>
                                    </th>

                                    @for ($j = 0; $j < $n; $j++)

                                        {{-- DIAGONAL --}}
                                        @if ($i === $j)
                                            <td class="sel-tetap">
                                                1
                                                <small>tetap</small>
                                            </td>

                                        {{-- NILAI YANG BISA DIEDIT (segitiga atas) --}}
                                        @elseif ($i < $j)
                                            @php
                                                $field = $namaField[$i . $j];
                                                $nilaiSekarang = (float) old($field, $setting->$field);
                                            @endphp
                                            <td class="sel-edit">
                                                <input type="text" name="{{ $field }}"
                                                       class="form-control form-control-sm"
                                                       value="{{ old($field, $teksA[$i][$j]) }}"
                                                       inputmode="decimal"
                                                       pattern="^\s*\d+([.,]\d+)?\s*(/\s*\d+([.,]\d+)?)?\s*$"
                                                       placeholder="mis. 3 atau 1/3"
                                                       title="Isi angka 1-9 atau pecahan 1/2 sampai 1/9"
                                                       required>
                                                <small>bisa diedit</small>
                                            </td>

                                        {{-- KEBALIKAN OTOMATIS --}}
                                        @else
                                            <td class="sel-tetap">
                                                {{ $f($A[$i][$j], 4) }}
                                                <small>kebalikan otomatis</small>
                                            </td>
                                        @endif

                                    @endfor
                                </tr>
                            @endfor

                            <tr class="baris-jumlah">
                                <td class="text-start">Jumlah</td>
                                @for ($j = 0; $j < $n; $j++)
                                    <td>{{ $f($jumlahKolom[$j]) }}</td>
                                @endfor
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="saaty-legend">
                    <span class="l-edit">Nilai perbandingan (bisa diedit)</span>
                    <span class="l-tetap">Terisi otomatis</span>
                </div>

                <div class="small text-secondary mb-3">
                    Skala Saaty: 1 = sama penting, 3 = sedikit lebih penting, 5 = lebih penting,
                    7 = sangat penting, 9 = mutlak lebih penting. Pakai pecahan (mis. 1/3)
                    jika kriteria baris kurang penting dari kolom.
                </div>

                <button type="submit" class="btn btn-danger">
                    <i class="bi bi-save"></i>
                    Simpan Perubahan Matriks
                </button>
            </form>

            {{-- LANGKAH 2 --}}
            <div class="langkah-judul">
                Langkah 2 — Normalisasi matriks dan bobot kriteria
            </div>

            <div class="rumus-singkat">
                Normalisasi = nilai sel ÷ jumlah kolom.
                Bobot = rata-rata nilai pada baris.
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm text-center align-middle tabel-hitung">
                    <thead>
                        <tr>
                            <th>Kriteria</th>
                            @foreach ($kode as $k)
                                <th>{{ $k }}</th>
                            @endforeach
                            <th>Bobot (rata-rata baris)</th>
                        </tr>
                    </thead>

                    <tbody>
                        @for ($i = 0; $i < $n; $i++)
                            <tr>
                                <th>{{ $kode[$i] }}</th>

                                @for ($j = 0; $j < $n; $j++)
                                    <td>
                                        {{ $f($A[$i][$j]) }}
                                        ÷
                                        {{ $f($jumlahKolom[$j]) }}
                                        =
                                        {{ $f($R[$i][$j]) }}
                                    </td>
                                @endfor

                                <td class="fw-bold">
                                    ({{ $f($R[$i][0]) }}
                                    + {{ $f($R[$i][1]) }}
                                    + {{ $f($R[$i][2]) }})
                                    ÷ 3
                                    =
                                    {{ $f($w[$i]) }}
                                </td>
                            </tr>
                        @endfor

                        <tr class="table-light fw-bold">
                            <td colspan="4" class="text-end">
                                Total bobot
                            </td>
                            <td>{{ $f(array_sum($w)) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- LANGKAH 3 --}}
            <div class="langkah-judul">
                Langkah 3 — Uji konsistensi (λ maks, CI, CR)
            </div>

            <div class="rumus-singkat">
                A × w = Σ (aᵢⱼ × wⱼ)
                | λ = (A × w) ÷ w
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm text-center align-middle tabel-hitung">
                    <thead>
                        <tr>
                            <th>Kriteria</th>
                            <th>A × w</th>
                            <th>Bobot (w)</th>
                            <th>λ = (A × w) ÷ w</th>
                        </tr>
                    </thead>

                    <tbody>
                        @for ($i = 0; $i < $n; $i++)
                            <tr>
                                <th>{{ $kode[$i] }}</th>

                                <td>
                                    ({{ $f($A[$i][0]) }} × {{ $f($w[0]) }})
                                    +
                                    ({{ $f($A[$i][1]) }} × {{ $f($w[1]) }})
                                    +
                                    ({{ $f($A[$i][2]) }} × {{ $f($w[2]) }})
                                    =
                                    {{ $f($Aw[$i]) }}
                                </td>

                                <td>{{ $f($w[$i]) }}</td>

                                <td>
                                    {{ $f($Aw[$i]) }}
                                    ÷
                                    {{ $f($w[$i]) }}
                                    =
                                    <strong>{{ $f($lambda[$i]) }}</strong>
                                </td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>

            <div class="rumus-singkat">
                λ maks = Σλ ÷ n
                | CI = (λ maks − n) ÷ (n − 1)
                | CR = CI ÷ RI
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle tabel-hitung w-auto">
                    <tbody>
                        <tr>
                            <th>λ maks</th>
                            <td>
                                ({{ $f($lambda[0]) }}
                                + {{ $f($lambda[1]) }}
                                + {{ $f($lambda[2]) }})
                                ÷ {{ $n }}
                                =
                                <strong>{{ $f($lamMaks) }}</strong>
                            </td>
                        </tr>

                        <tr>
                            <th>CI</th>
                            <td>
                                ({{ $f($lamMaks) }} − {{ $n }})
                                ÷ ({{ $n }} − 1)
                                =
                                <strong>{{ $f($CI) }}</strong>
                            </td>
                        </tr>

                        <tr>
                            <th>RI (n = {{ $n }})</th>
                            <td>{{ $f($RI, 2) }}</td>
                        </tr>

                        <tr>
                            <th>CR</th>
                            <td>
                                {{ $f($CI) }} ÷ {{ $f($RI, 2) }}
                                =
                                <strong>{{ $f($CR) }}</strong>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="alert {{ $CR < 0.1 ? 'alert-success' : 'alert-danger' }} mb-3">
                <strong>CR = {{ $f($CR) }}</strong> —

                @if ($CR < 0.1)
                    kurang dari 0,1 sehingga penilaian perbandingan
                    berpasangan dinyatakan konsisten.
                @else
                    lebih dari atau sama dengan 0,1 sehingga penilaian
                    perbandingan perlu ditinjau ulang.
                @endif
            </div>

            {{-- HASIL BOBOT --}}
            <div class="langkah-judul">
                Hasil bobot AHP
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Kriteria</th>
                            <th>Bobot AHP</th>
                            <th>Jenis Kriteria</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr>
                            <td>C1</td>
                            <td>Terakhir Belanja</td>
                            <td>{{ number_format($bobot['terakhir_belanja'], 4, ',', '.') }}</td>
                            <td><span class="badge bg-danger">Cost</span></td>
                        </tr>

                        <tr>
                            <td>C2</td>
                            <td>Jumlah Pesanan</td>
                            <td>{{ number_format($bobot['jumlah_pesanan'], 4, ',', '.') }}</td>
                            <td><span class="badge bg-success">Benefit</span></td>
                        </tr>

                        <tr>
                            <td>C3</td>
                            <td>Total Belanja</td>
                            <td>{{ number_format($bobot['total_belanja'], 4, ',', '.') }}</td>
                            <td><span class="badge bg-success">Benefit</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>

        </div>
    </div>

    @if ($ranking->isEmpty())
        <div class="alert alert-info">
            Belum ada data transaksi yang dibayar pada periode ini.
        </div>
    @endif

    @if ($ranking->isNotEmpty())

        {{-- ===================== 2. NORMALISASI SAW ===================== --}}
        <div class="card mb-4">
            <div class="card-body">

                <h5 class="fw-bold mb-3">
                    2. Normalisasi SAW
                </h5>

                <div class="rumus-singkat">
                    <span class="badge bg-danger">C1 Cost</span>
                    r = min ÷ nilai pelanggan
                </div>

                <div class="rumus-singkat">
                    <span class="badge bg-success">C2 dan C3 Benefit</span>
                    r = nilai pelanggan ÷ max
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle tabel-hitung">
                        <thead>
                            <tr>
                                <th>Nama Pelanggan</th>
                                <th>C1 = {{ $minHari }} ÷ jarak hari</th>
                                <th>C2 = pesanan ÷ {{ $maxPesanan }}</th>
                                <th>C3 = belanja ÷ {{ $rp($maxBelanja) }}</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach ($ranking as $item)
                                <tr>
                                    <td>{{ $item->nama ?: $item->email }}</td>

                                    <td>
                                        {{ $minHari }} ÷ {{ $item->jarak_hari }}
                                        =
                                        <strong>{{ $f($item->normalisasi_c1) }}</strong>
                                    </td>

                                    <td>
                                        {{ $item->jumlah_pesanan }} ÷ {{ $maxPesanan }}
                                        =
                                        <strong>{{ $f($item->normalisasi_c2) }}</strong>
                                    </td>

                                    <td>
                                        {{ $rp($item->total_belanja) }} ÷ {{ $rp($maxBelanja) }}
                                        =
                                        <strong>{{ $f($item->normalisasi_c3) }}</strong>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

            </div>
        </div>

        {{-- ===================== 3. NILAI AKHIR ===================== --}}
        <div class="card mb-4">
            <div class="card-body">

                <h5 class="fw-bold mb-3">
                    3. Perhitungan Nilai Akhir
                </h5>

                <div class="rumus-singkat">
                    Nilai akhir =
                    ({{ $f($bobot['terakhir_belanja']) }} × C1) +
                    ({{ $f($bobot['jumlah_pesanan']) }} × C2) +
                    ({{ $f($bobot['total_belanja']) }} × C3)
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle tabel-hitung">
                        <thead>
                            <tr>
                                <th>Peringkat</th>
                                <th>Nama Pelanggan</th>
                                <th>{{ $f($bobot['terakhir_belanja']) }} × C1</th>
                                <th>{{ $f($bobot['jumlah_pesanan']) }} × C2</th>
                                <th>{{ $f($bobot['total_belanja']) }} × C3</th>
                                <th>Nilai Akhir</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach ($ranking as $item)

                                @php
                                    $s1 = $bobot['terakhir_belanja'] * $item->normalisasi_c1;
                                    $s2 = $bobot['jumlah_pesanan'] * $item->normalisasi_c2;
                                    $s3 = $bobot['total_belanja'] * $item->normalisasi_c3;
                                @endphp

                                <tr>
                                    <td class="fw-bold">{{ $item->peringkat }}</td>

                                    <td>{{ $item->nama ?: $item->email }}</td>

                                    <td>
                                        {{ $f($bobot['terakhir_belanja']) }}
                                        × {{ $f($item->normalisasi_c1) }}
                                        = {{ $f($s1) }}
                                    </td>

                                    <td>
                                        {{ $f($bobot['jumlah_pesanan']) }}
                                        × {{ $f($item->normalisasi_c2) }}
                                        = {{ $f($s2) }}
                                    </td>

                                    <td>
                                        {{ $f($bobot['total_belanja']) }}
                                        × {{ $f($item->normalisasi_c3) }}
                                        = {{ $f($s3) }}
                                    </td>

                                    <td class="fw-bold">
                                        {{ $f($s1) }}
                                        + {{ $f($s2) }}
                                        + {{ $f($s3) }}
                                        =
                                        {{ $f($item->nilai_akhir) }}
                                    </td>
                                </tr>

                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="text-secondary mb-0">
                    Pelanggan dengan nilai akhir tertinggi menempati peringkat 1.
                </p>

            </div>
        </div>

    @endif

    <a href="{{ route('admin.analisis.index', ['bulan' => $bulan]) }}"
       class="btn btn-outline-secondary">
        Kembali
    </a>

</div>

@endsection