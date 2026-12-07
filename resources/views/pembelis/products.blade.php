@extends('layouts.pembeli')

@section('title', 'Produk')

@push('styles')
    @include('partials.sold-out-style')
    <style>
        .product-image {
            width: 100%;
            height: 170px;
            object-fit: cover;
            background: var(--bs-tertiary-bg);
        }

        .product-description {
            font-size: var(--fs-sm);
            line-height: 1.5;
            min-height: 42px;
        }
    </style>
@endpush

@section('content')

    @php
        // FOTO CADANGAN untuk produk lama yang belum punya gambar di database
        $fotoPizza = [
            'Extra Chicken' => 'extra-chicken.jpeg',
            'Cheese Volcano' => 'cheese-volcano.jpeg',
            'Ekstra Beef' => 'ekstra-beef.jpeg',
            'Original Mozza' => 'original-mozza.jpeg',
            'Original Cheese Volcano' => 'original-cheese-volcano.jpeg',
            'Long Pizza' => 'long-pizza.jpeg',
        ];

        $fotoCemilan = [
            'Tape Bakar Original' => 'tape-bakar-original.jpeg',
            'Singkong Keju' => 'singkong-keju.jpeg',
            'Tape Bakar Topping Keju' => 'tape-bakar-topping-keju.jpeg',
        ];
    @endphp

    <div class="mb-4">
        <h2 class="fw-bold mb-1">Produk Pizza Mozza</h2>
        <p class="text-secondary mb-0">Pilih produk yang ingin kamu pesan.</p>
    </div>

    {{-- SEARCH --}}
    <input type="text" id="search" class="form-control mb-4" style="max-width: 450px;" placeholder="Cari produk..."
        onkeyup="cariProduk()">

    {{-- PRODUCTS --}}
    <div class="row g-3" id="productList">

        @forelse ($products as $product)
            @php
                // 1. Pakai gambar dari database kalau ada
                // 2. Kalau tidak ada, pakai foto cadangan di folder public/images
                if ($product->image) {
                    $srcFoto = $product->image;
                } else {
                    if (isset($fotoPizza[$product->nama])) {
                        $pathFoto = 'images/pizza/' . $fotoPizza[$product->nama];
                    } elseif (isset($fotoCemilan[$product->nama])) {
                        $pathFoto = 'images/cemilan/' . $fotoCemilan[$product->nama];
                    } else {
                        $pathFoto = 'images/pizza.jpg';
                    }
                    $srcFoto = asset($pathFoto);
                }

                $habis = $product->isSoldOut();
            @endphp

            <div class="col-sm-6 col-lg-4 col-xxl-3 product-item">
                <div class="card h-100 overflow-hidden {{ $habis ? 'is-sold-out' : '' }}">

                    <div class="product-media">
                        @if ($habis)
                            <span class="sold-out-badge">Sold Out</span>
                        @endif

                        <img src="{{ $srcFoto }}" alt="{{ $product->nama }}" class="product-image">
                    </div>

                    <div class="card-body d-flex flex-column">
                        <div class="product-name fs-5 fw-bold mb-1 {{ $habis ? 'sold-dim' : '' }}">{{ $product->nama }}
                        </div>
                        <small class="text-secondary mb-2">{{ $product->kategori }}</small>

                        <div class="product-description text-secondary">
                            {{ $product->deskripsi ?? 'Produk Pizza Mozza' }}
                        </div>

                        <div class="d-flex justify-content-between align-items-center mt-auto pt-3">
                            <div class="fw-bold {{ $habis ? 'sold-dim' : '' }}">
                                Rp {{ number_format($product->price, 0, ',', '.') }}
                            </div>

                            @if ($habis)
                                <button type="button" class="btn btn-soldout btn-sm" disabled>Stok Habis</button>
                            @else
                                <a href="{{ route('checkout.index') }}" class="btn btn-moza btn-sm">Pesan</a>
                            @endif
                        </div>
                    </div>

                </div>
            </div>

        @empty

            <div class="col-12 text-secondary py-4">
                Belum ada produk yang tersedia.
            </div>
        @endforelse

    </div>

@endsection

@push('scripts')
    <script>
        function cariProduk() {
            const input = document.getElementById('search').value.toLowerCase();

            document.querySelectorAll('.product-item').forEach(function(item) {
                const nama = item.querySelector('.product-name').textContent.toLowerCase();
                item.style.display = nama.includes(input) ? '' : 'none';
            });
        }
    </script>
@endpush
