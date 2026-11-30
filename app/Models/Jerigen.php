<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Jerigen extends Model
{
    protected $table = 'jerigen';

    protected $fillable = [
        'kode_unit',
        'nomor_unit',
        'nama',
        'tipe',
        'lokasi',
        'kapasitas',
        'status_aktif',
        'status_koneksi',
        'api_token',
        'rssi',
        'uptime_detik',
        'firmware_version',
        'mode_kontrol',
        'interval_akuisisi',
        'interval_heartbeat',
        'fuzzy_config',
        'kalibrasi_config',
        'actuator_states',
        'last_seen_at',
        'nelayan_id',
    ];

    protected function casts(): array
    {
        return [
            'status_aktif'     => 'boolean',
            'fuzzy_config'     => 'array',
            'kalibrasi_config' => 'array',
            'actuator_states'  => 'array',
            'last_seen_at'     => 'datetime',
        ];
    }

    public function nelayan(): BelongsTo
    {
        return $this->belongsTo(Nelayan::class, 'nelayan_id');
    }

    public function kepitings(): HasMany
    {
        return $this->hasMany(Kepiting::class, 'jerigen_id');
    }

    public function sensorLogs(): HasMany
    {
        return $this->hasMany(SensorLog::class, 'jerigen_id');
    }

    public function latestSensorLog(): HasOne
    {
        return $this->hasOne(SensorLog::class, 'jerigen_id')->latestOfMany('recorded_at');
    }

    public function kontrolLogs(): HasMany
    {
        return $this->hasMany(KontrolLog::class, 'jerigen_id');
    }

    public function notifikasis(): HasMany
    {
        return $this->hasMany(Notifikasi::class, 'jerigen_id');
    }

    public function getUptimeFormattedAttribute(): string
    {
        $sec = (int) ($this->uptime_detik ?: 11580);
        $days = intdiv($sec, 86400);
        $hours = intdiv($sec % 86400, 3600);
        $mins = intdiv($sec % 3600, 60);
        if ($days > 0) {
            return "{$days}h {$hours}j";
        }
        return "{$hours}j {$mins}m";
    }

    public function isEffectivelyOnline(): bool
    {
        if ($this->status_koneksi === 'offline') {
            return false;
        }
        if ($this->last_seen_at && $this->last_seen_at->diffInMinutes(now()) > 15) {
            return false;
        }
        return true;
    }
}
