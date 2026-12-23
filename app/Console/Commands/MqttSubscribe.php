<?php

namespace App\Console\Commands;

use App\Services\AquaCrabMqtt;
use App\Services\DeviceMqttMessages;
use App\Services\PrototypeTelemetry;
use App\Services\SixSensorTelemetry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use PhpMqtt\Client\Exceptions\MqttClientException;
use Throwable;

class MqttSubscribe extends Command
{
    protected $signature = 'mqtt:subscribe {--simulation : Listen only to the isolated simulation topic} {--six-sensor : Validate and store six-sensor frames} {--managed-prototype : Receive registered DS18B20 units}';

    protected $description = 'Menyimpan telemetri prototipe AquaCrab dari MQTT';

    public function handle(AquaCrabMqtt $connection, PrototypeTelemetry $telemetry, SixSensorTelemetry $sixSensorTelemetry, DeviceMqttMessages $deviceMessages): int
    {
        $simulation = (bool) $this->option('simulation');
        $sixSensors = (bool) $this->option('six-sensor');
        $managedPrototype = (bool) $this->option('managed-prototype');
        if (app()->isProduction() && ($simulation || (! $sixSensors && ! $managedPrototype))) {
            $this->error('Gunakan profil MQTT perangkat terdaftar di produksi.');

            return self::FAILURE;
        }

        if ($managedPrototype && ($sixSensors || $simulation)) {
            $this->error('Gunakan --managed-prototype tanpa opsi profil lain.');

            return self::FAILURE;
        }

        if ($sixSensors && ! $simulation
            && (! config('services.aquacrab.six_sensor_enabled') || ! $connection->hasMutualTlsConfiguration())) {
            $this->error('Perekaman enam sensor memerlukan commissioning dan konfigurasi mTLS.');

            return self::FAILURE;
        }

        $topic = match (true) {
            $sixSensors && $simulation => SixSensorTelemetry::SIMULATION_FILTER,
            $sixSensors => SixSensorTelemetry::DEVICE_FILTER,
            $simulation => PrototypeTelemetry::SIMULATED_TOPIC,
            $managedPrototype => PrototypeTelemetry::MANAGED_FILTER,
            default => PrototypeTelemetry::TOPIC,
        };
        $ingest = match (true) {
            $sixSensors => fn (string $topic, string $message, bool $retained): bool => $sixSensorTelemetry->ingest($topic, $message, $retained, $simulation),
            $managedPrototype => $telemetry->ingestManaged(...),
            default => $telemetry->ingest(...),
        };
        $delay = 1;

        while (true) {
            $mqtt = null;

            try {
                $mqtt = $connection->connect();
                $mqtt->subscribe($topic, function (string $topic, string $message, bool $retained) use ($ingest): void {
                    try {
                        if (! $ingest($topic, $message, $retained)) {
                            $this->warn('Telemetri tidak valid atau retained diabaikan.');
                        }
                    } catch (Throwable $exception) {
                        Log::error('Penyimpanan telemetri MQTT gagal.', ['type' => $exception::class]);
                        $this->error('Penyimpanan telemetri gagal. Periksa koneksi dan migrasi database.');
                    }
                }, 1);

                if ($sixSensors && ! $simulation) {
                    foreach (DeviceMqttMessages::TOPICS as $subTopic => $qos) {
                        $mqtt->subscribe("crab/+/{$subTopic}", function (string $incoming, string $message, bool $retained) use ($deviceMessages): void {
                            try {
                                $deviceMessages->ingest($incoming, $message, $retained);
                            } catch (Throwable $exception) {
                                Log::error('Penyimpanan pesan perangkat gagal.', ['type' => $exception::class]);
                            }
                        }, $qos);
                    }
                }

                $this->info("MQTT terhubung. Mendengarkan {$topic}.");
                $mqtt->registerLoopEventHandler(function () use (&$delay): void {
                    $delay = 1;
                });
                $mqtt->loop(true);

                return self::SUCCESS;
            } catch (MqttClientException $exception) {
                Log::warning('Subscriber MQTT kehilangan koneksi.', ['type' => $exception::class]);
                $this->warn("Koneksi MQTT gagal. Mencoba lagi dalam {$delay} detik.");
                sleep($delay);
                $delay = min($delay * 2, 30);
            } finally {
                if ($mqtt?->isConnected()) {
                    try {
                        $mqtt->disconnect();
                    } catch (MqttClientException) {
                        $this->warn('Sesi MQTT telah terputus.');
                    }
                }
            }
        }
    }
}
