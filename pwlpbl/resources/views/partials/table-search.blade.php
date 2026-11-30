{{--
    Pencarian tabel (client-side).
    Cara pakai: tambahkan atribut  data-table-search  pada tag <table>.
    Opsional: data-search-placeholder="Cari ..." untuk mengganti teks placeholder.
    Kotak pencarian otomatis muncul di atas tabel dan menyaring baris di <tbody>.
--}}
<style>
    .table-search-box {
        position: relative;
        max-width: 360px;
        width: 100%;
        margin: 0 0 14px;
    }

    .table-search-box .bi {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #9B5140;
        pointer-events: none;
    }

    .table-search-box input {
        padding-left: 36px;
        border-radius: 8px;
        border: 1px solid rgba(139, 26, 16, 0.20);
    }

    .table-search-box input:focus {
        border-color: #E8751A;
        box-shadow: 0 0 0 0.15rem rgba(232, 117, 26, 0.15);
    }

    .table-search-wrap {
        padding: 16px 16px 0;
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('table[data-table-search]').forEach(function(tabel) {
            var tbody = tabel.tBodies[0];
            if (!tbody) return;

            var jumlahKolom = tabel.querySelectorAll('thead th').length || 1;
            var holder = tabel.closest('.table-responsive') || tabel;

            // Kotak pencarian
            var box = document.createElement('div');
            box.className = 'table-search-box';
            box.innerHTML = '<i class="bi bi-search"></i>' +
                '<input type="search" class="form-control" autocomplete="off" ' +
                'aria-label="Cari data pada tabel" placeholder="' +
                (tabel.getAttribute('data-search-placeholder') || 'Cari data...') + '">';

            // Beri jarak kalau tabel berada di dalam card-body tanpa padding
            var cardBody = holder.parentElement;
            if (cardBody && cardBody.classList.contains('p-0')) {
                var wrap = document.createElement('div');
                wrap.className = 'table-search-wrap';
                wrap.appendChild(box);
                holder.parentNode.insertBefore(wrap, holder);
            } else {
                holder.parentNode.insertBefore(box, holder);
            }

            // Baris "tidak ditemukan"
            var kosong = document.createElement('tr');
            kosong.className = 'baris-tidak-ditemukan';
            kosong.style.display = 'none';
            kosong.innerHTML = '<td colspan="' + jumlahKolom +
                '" class="text-center text-secondary py-4">Data tidak ditemukan.</td>';
            tbody.appendChild(kosong);

            var input = box.querySelector('input');

            input.addEventListener('input', function() {
                var kata = input.value.trim().toLowerCase();
                var ada = 0;

                Array.prototype.forEach.call(tbody.rows, function(baris) {
                    if (baris === kosong) return;

                    // Lewati baris pesan kosong bawaan (satu sel dengan colspan)
                    var sel = baris.cells;
                    if (sel.length === 1 && sel[0].colSpan > 1) return;

                    var cocok = baris.textContent.toLowerCase().indexOf(kata) !== -1;
                    baris.style.display = cocok ? '' : 'none';
                    if (cocok) ada++;
                });

                kosong.style.display = (kata !== '' && ada === 0) ? '' : 'none';
            });
        });
    });
</script>
