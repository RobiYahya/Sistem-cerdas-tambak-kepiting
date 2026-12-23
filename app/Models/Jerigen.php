<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Jerigen extends Model
{
    public const REGISTRATION_WINDOW_HOURS = 24;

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
        'sensor_profile',
        'installed_sensors',
        'description',
        'configuration_issued_at',
        'retired_at',
        'registered_at',
    ];

    protected $hidden = ['api_token'];

    protected function casts(): array
    {
        return [
            'status_aktif' => 'boolean',
            'fuzzy_config' => 'array',
            'kalibrasi_config' => 'array',
            'actuator_states' => 'array',
            'last_seen_at' => 'datetime',
            'offline_alert_at' => 'datetime',
            'configuration_issued_at' => 'datetime',
            'retired_at' => 'datetime',
            'registered_at' => 'datetime',
            'installed_sensors' => 'array',
        ];
    }

    public function scopeRegistered(Builder $query): Builder
    {
        return $query->whereNotNull('registered_at')->whereNull('retired_at');
    }

    public function scopeInRegistrationWindow(Builder $query): Builder
    {
        return $query->whereNotNull('sensor_profile')
            ->where('created_at', '>', now()->subHours(self::REGISTRATION_WINDOW_HOURS));
    }

    public function scopeAcceptingTelemetry(Builder $query): Builder
    {
        return $query->where('status_aktif', true)->whereNull('retired_at')
            ->where(fn (Builder $query) => $query->whereNotNull('registered_at')
                ->orWhere(fn (Builder $pending) => $pending->inRegistrationWindow()
                    ->whereNotNull('device_certificate_fingerprint')->whereNotNull('configuration_issued_at')));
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
        return $this->hasOne(SensorLog::class, 'jerigen_id')
            ->ofMany(['recorded_at' => 'max', 'id' => 'max'], fn (Builder $query) => $query->where('source', 'physical'));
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
        if (! $this->last_seen_at || ! $this->uptime_detik || $this->uptime_detik === 11580) {
            return 'Belum dilaporkan';
        }

        $sec = (int) $this->uptime_detik;
        $days = intdiv($sec, 86400);
        $hours = intdiv($sec % 86400, 3600);
        $mins = intdiv($sec % 3600, 60);
        if ($days > 0) {
            return "{$days}h {$hours}j";
        }

        return "{$hours}j {$mins}m";
    }
}
