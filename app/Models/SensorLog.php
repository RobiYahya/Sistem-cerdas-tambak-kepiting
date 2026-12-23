<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SensorLog extends Model
{
    protected $table = 'sensor_log';

    protected $fillable = [
        'jerigen_id',
        'source',
        'recorded_at',
        'nilai_ph',
        'salinitas_ppt',
        'suhu_c',
        'do_mgl',
        'turbiditas_ntu',
        'level_air',
        'rssi',
        'ik',
        'io',
        'if_fisik',
        'skor_fuzzy',
        'status_fuzzy',
        'aturan_aktif',
        'aksi_ringkas',
    ];

    protected function casts(): array
    {
        return [
            'recorded_at' => 'datetime',
            'nilai_ph' => 'float',
            'salinitas_ppt' => 'float',
            'suhu_c' => 'float',
            'do_mgl' => 'float',
            'turbiditas_ntu' => 'float',
            'level_air' => 'float',
            'ik' => 'float',
            'io' => 'float',
            'if_fisik' => 'float',
            'skor_fuzzy' => 'float',
            'aturan_aktif' => 'array',
        ];
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            'physical' => 'Perangkat fisik',
            'simulation' => 'Data simulasi',
            default => 'Sumber pembacaan belum tercatat',
        };
    }

    public function jerigen(): BelongsTo
    {
        return $this->belongsTo(Jerigen::class, 'jerigen_id');
    }
}
