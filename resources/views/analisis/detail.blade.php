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

    $f = fn ($x, $d = 4) => number_format($x, $d, ',', '.');
    $rp = fn ($x) => number_format($x, 0, ',', '.');
@endphp

<div class="container-fluid">

    {{-- JUDUL --}}
    <div class="mb-4">
        <h3 class="fw-bold mb-1">Cara Perhitungan Pelanggan Setia</h3>
        <p class="text-secondary mb-0">
            Langkah-langkah perhitungan dari data awal sampai nilai akhir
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

    {{-- ===================== 1. DATA AWAL ===================== --}}
    <div class="card mb-4">
        <div class="card-body">

            <h5 class="fw-bold mb-3">
                1. Data Awal Pelanggan
            </h5>

            @if ($ranking->isEmpty())

                <p class="text-center py-3 mb-0">
                    Belum ada data transaksi yang dibayar pada periode ini.
                </p>

            @else

                <p class="text-secondary">
                    Jarak hari = selisih hari dari belanja terakhir
                    ke akhir periode, ditambah 1 agar tidak nol.
                </p>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle tabel-hitung">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Pelanggan</th>
                                <th>C1 — Jarak Hari</th>
                                <th>C2 — Jumlah Pesanan</th>
                                <th>C3 — Total Belanja</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach ($ranking as $i => $item)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>{{ $item->nama ?: $item->email }}</td>
                                    <td>{{ $item->jarak_hari }}</td>
                                    <td>{{ $item->jumlah_pesanan }}</td>
                                    <td>Rp {{ $rp($item->total_belanja) }}</td>
                                </tr>
                            @endforeach

                            <tr class="table-light fw-bold">
                                <td colspan="2">Nilai pembanding</td>
                                <td>min = {{ $minHari }}</td>
                                <td>max = {{ $maxPesanan }}</td>
                                <td>max = Rp {{ $rp($maxBelanja) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

            @endif

        </div>
    </div>

    {{-- ===================== 2. AHP ===================== --}}
    <div class="card mb-4">
        <div class="card-body">

            <h5 class="fw-bold mb-3">
                2. Pembobotan Kriteria dengan AHP
            </h5>

            {{-- LANGKAH 1 --}}
            <div class="langkah-judul">
                Langkah 1 — Matriks perbandingan berpasangan
            </div>

            <div class="rumus-singkat mb-3">
                Ubah nilai perbandingan langsung pada tabel berikut, kemudian klik
                Simpan Perubahan. Nilai kebalikan dihitung otomatis agar matriks
                tetap mengikuti aturan AHP.
            </div>

            <form action="{{ route('admin.analisis.simpan-saaty') }}" method="POST">
                @csrf
                <input type="hidden" name="bulan" value="{{ $bulan }}">

                <div class="table-responsive">
                    <table class="table table-bordered table-sm text-center align-middle tabel-hitung w-auto">
                        <thead>
                            <tr>
                                <th>Kriteria</th>
                                @foreach ($kode as $k)
                                    <th>{{ $k }}</th>
                                @endforeach
                            </tr>
                        </thead>

                        <tbody>
                            @for ($i = 0; $i < $n; $i++)
                                <tr>
                                    <th>
                                        {{ $kode[$i] }}
                                        <small class="fw-normal text-secondary d-block">
                                            ({{ $namaKriteria[$i] }})
                                        </small>
                                    </th>

                                    @for ($j = 0; $j < $n; $j++)
                                        <td style="min-width: 135px;">

                                            {{-- DIAGONAL SELALU 1 --}}
                                            @if ($i === $j)
                                                <input type="text"
                                                       class="form-control form-control-sm text-center"
                                                       value="1"
                                                       readonly>

                                            {{-- C1 DIBANDING C2 --}}
                                            @elseif ($i === 0 && $j === 1)
                                                <input type="number"
                                                       name="c1_c2"
                                                       class="form-control form-control-sm text-center"
                                                       value="{{ old('c1_c2', $setting->c1_c2) }}"
                                                       min="0.111111"
                                                       max="9"
                                                       step="any"
                                                       required>
                                                <small class="text-muted">Dapat diedit</small>

                                            {{-- C1 DIBANDING C3 --}}
                                            @elseif ($i === 0 && $j === 2)
                                                <input type="number"
                                                       name="c1_c3"
                                                       class="form-control form-control-sm text-center"
                                                       value="{{ old('c1_c3', $setting->c1_c3) }}"
                                                       min="0.111111"
                                                       max="9"
                                                       step="any"
                                                       required>
                                                <small class="text-muted">Dapat diedit</small>

                                            {{-- C2 DIBANDING C3 --}}
                                            @elseif ($i === 1 && $j === 2)
                                                <input type="number"
                                                       name="c2_c3"
                                                       class="form-control form-control-sm text-center"
                                                       value="{{ old('c2_c3', $setting->c2_c3) }}"
                                                       min="0.111111"
                                                       max="9"
                                                       step="any"
                                                       required>
                                                <small class="text-muted">Dapat diedit</small>

                                            {{-- NILAI KEBALIKAN OTOMATIS --}}
                                            @else
                                                <input type="text"
                                                       class="form-control form-control-sm text-center bg-light"
                                                       value="{{ $f($A[$i][$j], 6) }}"
                                                       readonly>
                                                <small class="text-muted">Kebalikan otomatis</small>
                                            @endif

                                        </td>
                                    @endfor
                                </tr>
                            @endfor

                            <tr class="table-light fw-bold">
                                <td>Jumlah</td>
                                @for ($j = 0; $j < $n; $j++)
                                    <td>{{ $f($jumlahKolom[$j]) }}</td>
                                @endfor
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="small text-secondary mb-3">
                    C1 = Terakhir Belanja, C2 = Jumlah Pesanan, dan C3 = Total Belanja.
                    Nilai diagonal tetap 1. Tiga nilai perbandingan utama dapat diedit;
                    tiga nilai kebalikannya mengikuti perubahan secara otomatis.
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
                            <td>
                                {{ number_format($bobot['terakhir_belanja'], 4, ',', '.') }}
                            </td>
                            <td>
                                <span class="badge bg-danger">Cost</span>
                            </td>
                        </tr>

                        <tr>
                            <td>C2</td>
                            <td>Jumlah Pesanan</td>
                            <td>
                                {{ number_format($bobot['jumlah_pesanan'], 4, ',', '.') }}
                            </td>
                            <td>
                                <span class="badge bg-success">Benefit</span>
                            </td>
                        </tr>

                        <tr>
                            <td>C3</td>
                            <td>Total Belanja</td>
                            <td>
                                {{ number_format($bobot['total_belanja'], 4, ',', '.') }}
                            </td>
                            <td>
                                <span class="badge bg-success">Benefit</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

        </div>
    </div>

    @if ($ranking->isNotEmpty())

        {{-- ===================== 3. NORMALISASI SAW ===================== --}}
        <div class="card mb-4">
            <div class="card-body">

                <h5 class="fw-bold mb-3">
                    3. Normalisasi SAW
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

        {{-- ===================== 4. NILAI AKHIR ===================== --}}
        <div class="card mb-4">
            <div class="card-body">

                <h5 class="fw-bold mb-3">
                    4. Perhitungan Nilai Akhir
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
                                    <td class="fw-bold">
                                        {{ $item->peringkat }}
                                    </td>

                                    <td>
                                        {{ $item->nama ?: $item->email }}
                                    </td>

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