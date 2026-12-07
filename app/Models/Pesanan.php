<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pesanan extends Model
{
    protected $table = 'pesanans';

    protected $primaryKey = 'id_pesanan';

    protected $fillable = [
        'pembeli_id',
        'nama_penerima',
        'alamat',
        'no_telp',
        'email',
        'catatan',
        'total_harga',
        'jenis_pesanan',
        'status',
        'snap_token',
        'status_pembayaran',
        'metode_pembayaran',
        'dibayar_pada',
        'alasan_batal',
    ];

    protected function casts(): array
    {
        return [
            'dibayar_pada' => 'datetime',
        ];
    }

    public function pembeli(): BelongsTo
    {
        return $this->belongsTo(
            Pembeli::class,
            'pembeli_id',
            'id_pembeli'
        );
    }

    public function detailPesanans(): HasMany
    {
        return $this->hasMany(
            DetailPesanan::class,
            'pesanan_id',
            'id_pesanan'
        );
    }

    public function getNomorHarianAttribute(): int
    {
        return static::whereDate('created_at', $this->created_at->toDateString())
            ->where('id_pesanan', '<=', $this->id_pesanan)
            ->count();
    }
}
