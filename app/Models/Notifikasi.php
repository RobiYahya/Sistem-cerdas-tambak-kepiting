<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notifikasi extends Model
{
    protected $table = 'notifikasi';

    protected $fillable = [
        'jerigen_id',
        'tipe',
        'prioritas',
        'judul',
        'nilai_pemicu',
        'pesan',
        'kanal',
        'info_pengiriman',
        'status_konfirmasi',
        'dikonfirmasi_oleh',
        'dikonfirmasi_pada',
        'triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'kanal'             => 'array',
            'dikonfirmasi_pada' => 'datetime',
            'triggered_at'      => 'datetime',
        ];
    }

    public function jerigen(): BelongsTo
    {
        return $this->belongsTo(Jerigen::class, 'jerigen_id');
    }
}
