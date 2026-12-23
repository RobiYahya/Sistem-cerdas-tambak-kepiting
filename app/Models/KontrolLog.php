<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KontrolLog extends Model
{
    protected $table = 'kontrol_log';

    protected $fillable = [
        'jerigen_id',
        'executed_at',
        'skor_fuzzy',
        'status_fuzzy',
        'aturan_aktif',
        'aktuator',
        'aksi',
        'durasi',
        'trigger_sumber',
        'operator',
        'mqtt_topic',
        'qos',
        'catatan',
        'event_key',
        'outcome',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'executed_at' => 'datetime',
            'expires_at' => 'datetime',
            'skor_fuzzy' => 'float',
        ];
    }

    public function jerigen(): BelongsTo
    {
        return $this->belongsTo(Jerigen::class, 'jerigen_id');
    }
}
