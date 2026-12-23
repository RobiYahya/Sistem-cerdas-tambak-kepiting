<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use Pdo\Sqlite;
use RuntimeException;
use Throwable;

#[Signature('aquacrab:import-prototype {snapshot : Path cadangan SQLite DS18B20 test-01}')]
#[Description('Memindahkan histori prototipe ke MySQL dari cadangan baca-saja')]
class ImportLegacySensorHistory extends Command
{
    public function handle(): int
    {
        $path = realpath((string) $this->argument('snapshot'));
        if ($path === false || ! is_file($path) || ! is_readable($path) || ! class_exists(Sqlite::class)) {
            $this->error('Gunakan snapshot SQLite yang dapat dibaca dan PHP dengan PDO SQLite untuk impor satu kali.');

            return self::FAILURE;
        }

        try {
            if (DB::connection()->getDriverName() !== 'mysql') {
                throw new RuntimeException('Target impor wajib MySQL.');
            }

            $source = new Sqlite('sqlite:'.$path, options: [
                Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $source->beginTransaction();
            if ($source->query('PRAGMA quick_check')->fetchColumn() !== 'ok') {
                throw new RuntimeException('Pemeriksaan integritas snapshot gagal.');
            }

            $rows = $source->query('SELECT id, source, message_id, suhu, rssi, received_at FROM prototype_sensor_readings ORDER BY id');
            $totals = DB::transaction(function () use ($rows): array {
                $totals = ['physical' => 0, 'simulation' => 0, 'inserted' => 0, 'existing' => 0];
                while ($reading = $rows->fetch(PDO::FETCH_ASSOC)) {
                    $source = $reading['source'];
                    if (! in_array($source, ['physical', 'simulation'], true)) {
                        throw new RuntimeException('Ada pembacaan dengan sumber yang tidak dikenali.');
                    }

                    $status = $this->importReading($reading);
                    $totals[$status]++;
                    $totals[$source]++;
                }

                return $totals;
            });
        } catch (Throwable $exception) {
            $reason = $exception::class === RuntimeException::class ? $exception->getMessage() : $exception::class;
            $this->error('Impor tidak selesai dan perubahan database dibatalkan. '.$reason);

            return self::FAILURE;
        }

        $this->info("Fisik: {$totals['physical']}; simulasi: {$totals['simulation']}; baru: {$totals['inserted']}; sudah ada: {$totals['existing']}.");

        return self::SUCCESS;
    }

    /** @param array{id: int, source: string, message_id: ?string, suhu: int|float|null, rssi: ?int, received_at: string} $reading */
    private function importReading(array $reading): string
    {
        $legacyId = $reading['id'];
        unset($reading['id']);
        $match = DB::table('prototype_sensor_readings')->where('legacy_import_id', $legacyId);
        if ($reading['message_id'] !== null) {
            $match->orWhere(fn ($query) => $query->where('source', $reading['source'])->where('message_id', $reading['message_id']));
        }

        $existing = $match->lockForUpdate()->first();
        if ($existing === null) {
            DB::table('prototype_sensor_readings')->insert($reading + ['legacy_import_id' => $legacyId]);

            return 'inserted';
        }

        if ($existing->source !== $reading['source'] || $existing->message_id !== $reading['message_id']
            || ($existing->suhu === null ? null : (float) $existing->suhu) !== ($reading['suhu'] === null ? null : (float) $reading['suhu'])
            || ($existing->rssi === null ? null : (int) $existing->rssi) !== $reading['rssi']
            || $existing->received_at !== $reading['received_at']
            || ($existing->legacy_import_id !== null && (int) $existing->legacy_import_id !== $legacyId)) {
            throw new RuntimeException("Konflik dengan histori target pada baris snapshot {$legacyId}.");
        }

        if ($existing->legacy_import_id === null) {
            DB::table('prototype_sensor_readings')->where('id', $existing->id)->update(['legacy_import_id' => $legacyId]);
        }

        return 'existing';
    }
}
