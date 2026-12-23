<?php

namespace App\Console\Commands;

use App\Services\AquaCrabMqtt;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('app:check-production-readiness
    {--mqtt : Verify the subscriber authentication over MQTT TLS}
    {--domain= : Verify the configured application domain matches the deployment target}
    {--database= : Verify the configured database name matches the backup target}')]
#[Description('Memeriksa konfigurasi AquaCrab sebelum deployment produksi')]
class CheckProductionReadiness extends Command
{
    public function handle(AquaCrabMqtt $mqttConnection): int
    {
        $appUrl = parse_url((string) config('app.url'));
        $checks = [
            'Tetapkan APP_ENV=production dan APP_DEBUG=false.' => app()->isProduction() && config('app.debug') === false,
            'Tetapkan APP_URL ke domain HTTPS produksi.' => is_array($appUrl)
                && ($appUrl['scheme'] ?? null) === 'https'
                && $this->isDeployableHost((string) ($appUrl['host'] ?? ''))
                && array_intersect_key($appUrl, array_flip(['user', 'pass', 'port', 'query', 'fragment'])) === []
                && in_array($appUrl['path'] ?? '', ['', '/'], true),
            'Tetapkan APP_KEY dari secret store.' => filled(config('app.key')),
            'Gunakan cookie sesi Secure dan HttpOnly.' => config('session.secure') === true
                && config('session.http_only') === true
                && in_array(config('session.same_site'), ['lax', 'strict'], true),
            'Tetapkan DB_CONNECTION=mysql untuk profil VPS.' => config('database.default') === 'mysql',
            'Domain deployment harus sesuai dengan APP_URL.' => $this->option('domain') === null
                || ($appUrl['host'] ?? null) === $this->option('domain'),
            'Database cadangan harus sesuai dengan target migrasi.' => $this->option('database') === null
                || config('database.connections.mysql.database') === $this->option('database'),
            'Matikan subscriber prototipe lokal pada profil produksi.' => ! config('services.aquacrab.prototype_enabled'),
            'Tetapkan host MQTT perangkat yang dapat dijangkau dan aktifkan TLS.' => $this->isDeployableHost((string) config('devices.broker_host'))
                && config('devices.broker_tls') === true
                && config('devices.broker_port') >= 1 && config('devices.broker_port') <= 65535,
            'Sediakan CA klien MQTT yang dapat dibaca untuk memvalidasi sertifikat perangkat.' => filled(config('devices.client_ca_file'))
                && is_file((string) config('devices.client_ca_file'))
                && is_readable((string) config('devices.client_ca_file')),
            'Matikan aktuasi fisik untuk deployment sebelum commissioning.' => ! config('services.aquacrab.mqtt_actuation_enabled'),
            'Bangun aset Vite dari lockfile release.' => is_file(public_path('build/manifest.json')),
        ];

        foreach ($checks as $message => $passed) {
            if (! $passed) {
                $this->error($message);
            }
        }

        if (in_array(false, $checks, true)) {
            return self::FAILURE;
        }

        if ($this->option('mqtt') && ! $this->probeMqtt($mqttConnection)) {
            $this->error('Verifikasi MQTT mTLS gagal. Periksa broker, sertifikat dan koneksi layanan.');

            return self::FAILURE;
        }

        $this->info('Pemeriksaan konfigurasi produksi lulus.');

        return self::SUCCESS;
    }

    private function isDeployableHost(string $host): bool
    {
        $host = strtolower(rtrim($host, '.'));

        return str_contains($host, '.')
            && ! preg_match('/\.(example|invalid|local|localhost|internal|test|home\.arpa)$/', $host)
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    private function probeMqtt(AquaCrabMqtt $mqttConnection): bool
    {
        try {
            $mqtt = $mqttConnection->connect();
            $mqtt->disconnect();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
