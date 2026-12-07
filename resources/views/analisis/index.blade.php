@extends('dashboard.admin')

@section('title', 'Pelanggan Setia')

@section('content')

    <style>
        /* ==============================
               TABEL PELANGGAN SETIA
            ============================== */

        .pelanggan-wrapper {
            width: 100%;
            overflow-x: visible;
        }

        .pelanggan-table {
            width: 100% !important;
            max-width: 100% !important;
            table-layout: fixed !important;
            border-collapse: collapse;
            margin-bottom: 0;
            border: none !important;
        }

        /* Hilangkan semua garis */
        .pelanggan-table th,
        .pelanggan-table td {
            border: none !important;
            padding: 14px 8px;
            vertical-align: middle;
            font-size: 14px;
            white-space: normal !important;
            overflow-wrap: anywhere;
            word-break: break-word;
            background-color: transparent;
            box-shadow: none !important;
        }

        /* Header: latar lembut, tanpa garis */
        .pelanggan-table thead th {
            background-color: #fbeae6 !important;
            color: #8b251d;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.4;
            text-transform: uppercase;
            text-align: center;
            padding: 12px 6px;
            height: 56px;
        }

        /* Baris isi: tanpa garis, warna lembut */
        .pelanggan-table tbody td {
            background-color: #f4e9e6 !important;
        }

        /* Hover halus */
        .pelanggan-table tbody tr:hover td {
            background-color: #efdfdb !important;
        }

        /* Lebar kolom (total 100%) */
        .pelanggan-table th:nth-child(1),
        .pelanggan-table td:nth-child(1) {
            width: 5%;
            text-align: center;
        }

        .pelanggan-table th:nth-child(2),
        .pelanggan-table td:nth-child(2) {
            width: 14%;
        }

        .pelanggan-table th:nth-child(3),
        .pelanggan-table td:nth-child(3) {
            width: 18%;
        }

        .pelanggan-table th:nth-child(4),
        .pelanggan-table td:nth-child(4) {
            width: 12%;
            white-space: nowrap !important;
        }

        .pelanggan-table th:nth-child(5),
        .pelanggan-table td:nth-child(5) {
            width: 9%;
            text-align: center;
        }

        .pelanggan-table th:nth-child(6),
        .pelanggan-table td:nth-child(6) {
            width: 13%;
            text-align: center;
        }

        .pelanggan-table th:nth-child(7),
        .pelanggan-table td:nth-child(7) {
            width: 11%;
            text-align: center;
        }

        .pelanggan-table th:nth-child(8),
        .pelanggan-table td:nth-child(8) {
            width: 8%;
            text-align: center;
        }

        .pelanggan-table th:nth-child(9),
        .pelanggan-table td:nth-child(9) {
            width: 10%;
            text-align: center;
        }

        /* Tanggal & total belanja jangan terpotong */
        .pelanggan-table td:nth-child(6),
        .pelanggan-table td:nth-child(7) {
            white-space: nowrap !important;
            font-size: 13px;
        }

        /* Layar kecil: tabel boleh digeser */
        @media (max-width: 992px) {
            .pelanggan-wrapper {
                overflow-x: auto;
            }

            .pelanggan-table {
                min-width: 950px;
            }
        }

        @media (max-width: 768px) {

            .pelanggan-table th,
            .pelanggan-table td {
                padding: 8px 5px;
                font-size: 12px;
            }

            .pelanggan-table thead th {
                font-size: 10px;
                line-height: 1.3;
                padding: 8px 4px;
                height: 50px;
            }
        }
    </style>

    <div class="container-fluid">

        {{-- JUDUL HALAMAN --}}
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div>
                <h3 class="fw-bold mb-1">Pelanggan Setia</h3>

                <p class="text-secondary mb-0">
                    Daftar pelanggan yang paling sering kembali berdasarkan riwayat belanja
                </p>
            </div>
        </div>

        {{-- FILTER BULAN --}}
        <div class="card mb-4">
            <div class="card-body">

                <form action="{{ route('admin.analisis.index') }}" method="GET" class="row align-items-end g-3">

                    <div class="col-md-4">
                        <label for="bulan" class="form-label fw-semibold">
                            Pilih Bulan
                        </label>

                        <input type="month" name="bulan" id="bulan" class="form-control" value="{{ $bulan }}"
                            required>
                    </div>

                    <div class="col-md-auto">
                        <button type="submit" class="btn btn-primary">
                            Tampilkan
                        </button>
                    </div>

                </form>

            </div>
        </div>

        {{-- RINGKASAN DATA --}}
        <div class="row g-3 mb-4">

            <div class="col-md-4">
                <div class="card h-100">
                    <div class="card-body">

                        <div class="text-secondary mb-2">
                            Total Pelanggan
                        </div>

                        <h3 class="fw-bold mb-0">
                            {{ $totalPelanggan }}
                        </h3>

                        <small class="text-secondary">
                            Pelanggan dengan transaksi dibayar
                        </small>

                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card h-100">
                    <div class="card-body">

                        <div class="text-secondary mb-2">
                            Total Pesanan
                        </div>

                        <h3 class="fw-bold mb-0">
                            {{ $totalTransaksi }}
                        </h3>

                        <small class="text-secondary">
                            Transaksi berstatus Dibayar
                        </small>

                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card h-100">
                    <div class="card-body">

                        <div class="text-secondary mb-2">
                            Total Belanja
                        </div>

                        <h3 class="fw-bold mb-0">
                            Rp {{ number_format($totalBelanja, 0, ',', '.') }}
                        </h3>

                        <small class="text-secondary">
                            Akumulasi pembelian pelanggan
                        </small>

                    </div>
                </div>
            </div>

        </div>

        {{-- PELANGGAN PERINGKAT PERTAMA --}}
        @if ($pemenang)
            <div class="card mb-4">
                <div class="card-body">

                    <div class="d-flex align-items-center gap-3">

                        <div>
                            <h5 class="fw-bold mb-1">
                                Pelanggan Paling Setia
                            </h5>

                            <h4 class="mb-1">
                                {{ $pemenang->nama ?: $pemenang->email }}
                            </h4>

                            <span class="text-secondary">
                                Skor:
                                <strong>
                                    {{ number_format($pemenang->nilai_akhir, 4) }}
                                </strong>
                            </span>
                        </div>

                    </div>

                </div>
            </div>
        @endif

        {{-- TABEL PERANGKINGAN --}}
        <div class="card">
            <div class="card-body">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

                    <div>
                        <h5 class="fw-bold mb-1">
                            Peringkat Pelanggan
                        </h5>

                        <small class="text-secondary">
                            Dinilai dari jumlah pesanan, total belanja,
                            dan seberapa baru pelanggan belanja
                        </small>
                    </div>

                    <a href="{{ route('admin.analisis.detail', ['bulan' => $bulan]) }}" class="btn btn-outline-secondary">
                        Lihat Cara Perhitungan
                    </a>

                </div>

                <div class="pelanggan-wrapper">

                    <table class="table align-middle pelanggan-table" data-table-search
                        data-search-placeholder="Cari nama, email, atau no. HP pelanggan...">

                        {{-- JUDUL TABEL --}}
                        <thead>
                            <tr>
                                <th>No.</th>

                                <th>
                                    Nama<br>Pelanggan
                                </th>

                                <th>Email</th>

                                <th>
                                    No.<br>HP
                                </th>

                                <th>
                                    Jumlah<br>Pesanan
                                </th>

                                <th>
                                    Total<br>Belanja
                                </th>

                                <th>
                                    Terakhir<br>Belanja
                                </th>

                                <th>Skor</th>

                                <th>Peringkat</th>
                            </tr>
                        </thead>

                        {{-- ISI TABEL --}}
                        <tbody>
                            @forelse ($ranking as $item)
                                <tr>
                                    <td>
                                        {{ $loop->iteration }}
                                    </td>

                                    <td class="fw-semibold">
                                        {{ $item->nama ?: '-' }}
                                    </td>

                                    <td>
                                        {{ $item->email }}
                                    </td>

                                    <td>
                                        {{ $item->no_telp ?: '-' }}
                                    </td>

                                    <td>
                                        {{ $item->jumlah_pesanan }}
                                    </td>

                                    <td>
                                        Rp {{ number_format($item->total_belanja, 0, ',', '.') }}
                                    </td>

                                    <td>
                                        {{ \Carbon\Carbon::parse($item->terakhir_belanja)->format('d-m-Y') }}
                                    </td>

                                    <td class="fw-bold">
                                        {{ number_format($item->nilai_akhir, 4) }}
                                    </td>

                                    <td>
                                        @if ($item->peringkat <= 3)
                                            <span
                                                class="badge {{ $item->peringkat == 1 ? 'bg-success' : 'bg-secondary' }}">
                                                {{ $item->peringkat }}
                                            </span>
                                        @endif
                                    </td>
                                </tr>

                            @empty

                                <tr>
                                    <td colspan="9" class="text-center py-4">
                                        Belum ada transaksi berstatus Dibayar
                                        pada periode ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>

                    </table>

                </div>

            </div>
        </div>

    </div>

@endsection
