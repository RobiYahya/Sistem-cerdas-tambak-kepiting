<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kepiting extends Model
{
    protected $table = 'kepiting';

    protected $fillable = [
        'jerigen_id',
        'spesies',
        'tanggal_masuk',
        'berat_awal',
        'berat_akhir',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_masuk' => 'date',
            'berat_awal'    => 'float',
            'berat_akhir'   => 'float',
        ];
    }

    public function jerigen(): BelongsTo
    {
        return $this->belongsTo(Jerigen::class, 'jerigen_id');
    }
}
