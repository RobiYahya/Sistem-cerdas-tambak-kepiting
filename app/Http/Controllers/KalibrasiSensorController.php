<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Services\DeviceProvisioning;
use App\Services\FuzzyMamdaniService;
use App\Services\MqttAlertService;
use App\Services\PrototypeTelemetry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KalibrasiSensorController extends Controller
{
    private const GUIDES = [
        'suhu' => 'Bandingkan DS18B20 dengan termometer acuan pada air yang sama setelah keduanya stabil. Firmware membaca suhu langsung tanpa offset dari web.',
        'ph' => 'Gunakan larutan penyangga pH yang sesuai dengan probe. Ikuti prosedur dua titik dari pabrikan.',
        'salinitas' => 'Gunakan larutan standar konduktivitas sesuai rentang probe. Bandingkan hasil salinitas dengan refraktometer acuan.',
        'do' => 'Periksa kondisi probe dan ikuti prosedur kalibrasi oksigen terlarut dari pabrikan. Catat suhu air saat pengujian.',
        'kekeruhan' => 'Gunakan standar kekeruhan sesuai rentang sensor. Bersihkan ruang optik dan hindari gelembung saat pengukuran.',
        'level_air' => 'Ukur tinggi air secara manual pada beberapa ketinggian dan bandingkan dengan persentase yang dilaporkan perangkat.',
    ];

    public function index(Request $request, DeviceProvisioning $provisioning, PrototypeTelemetry $prototype): View|RedirectResponse
    {
        $legacyAvailable = $this->isTeknisi() && $prototype->legacyVisible();
        $legacyRequested = $request->boolean('legacy');
        abort_if($legacyRequested && (! $legacyAvailable || $request->has('device')), 404);
        $shared = $this->buildSharedContext($request, ! $legacyRequested);
        $device = $shared['selectedModel'];
        if ($device === null && ! $legacyRequested) {
            return redirect()->route('perangkat.index');
        }

        $parameters = FuzzyMamdaniService::defaultInputConfig();
        $legacy = $legacyRequested;

        $log = $device?->sensorLogs()->where('source', 'physical')->latest('recorded_at')->latest('id')->first();
        $inputs = $this->sensorInputs($log);
        $sampleAt = $log?->recorded_at;
        $mqttAt = null;
        $faults = [];
        $rssi = $log?->rssi < 0 ? $log->rssi : null;
        $snapshot = null;

        if ($legacy || $device->sensor_profile === 'ds18b20') {
            $snapshot = $legacy ? $prototype->snapshot() : $prototype->deviceSnapshot($device);
            $inputs = $this->sensorInputs(null);
            $inputs['suhu'] = $snapshot['data']['suhu'] ?? null;
            $mqttAt = $sampleAt = isset($snapshot['data']['received_at']) ? Carbon::parse($snapshot['data']['received_at']) : null;
            $faults = $mqttAt && $inputs['suhu'] === null ? ['suhu'] : [];
            $rssi = $snapshot['data']['rssi'] ?? null;
            $history = ($legacy
                ? DB::table('prototype_sensor_readings')->where('source', 'physical')
                : DB::table('device_temperature_readings')->where('jerigen_id', $device->id))
                ->whereNull('suhu')
                ->selectRaw("id, received_at as fault_time, 'temperature' as kind, NULL as detail");
        } else {
            $frames = DB::table('six_sensor_frames')->where('source', 'physical')->where('unit_code', $device->kode_unit)
                ->latest('sampled_at')->latest('id');
            $frame = (clone $frames)->first();
            if ($frame !== null) {
                $mqttAt = Carbon::parse($frame->received_at, 'UTC');
                $frameSampleAt = Carbon::parse($frame->sampled_at, 'UTC');
                if ($sampleAt === null || $frameSampleAt->gte($sampleAt)) {
                    $sampleAt = $frameSampleAt;
                    $inputs = json_decode($frame->readings, true, flags: JSON_THROW_ON_ERROR);
                    $faults = json_decode($frame->faults, true, flags: JSON_THROW_ON_ERROR);
                    $rssi = $frame->rssi;
                }
            }
            $history = $frames->reorder()->where('status', 'sensor_fault')
                ->selectRaw("id, sampled_at as fault_time, 'frame' as kind, CAST(faults AS CHAR) as detail");
        }

        $status = $device ? $provisioning->status($device) : ['label' => match ($snapshot['status'] ?? null) {
            'online' => 'Online',
            'stale' => 'Data kedaluwarsa',
            'sensor_fault' => 'Sensor bermasalah',
            'archive' => 'Arsip prototipe',
            default => 'Belum terhubung',
        }];

        if ($device?->last_seen_at !== null && $mqttAt === null && $device->sensor_profile !== 'ds18b20') {
            $status['label'] = match ($this->deviceTelemetryStatus($device)) {
                'online' => 'Online',
                'sensor_fault' => 'Sensor bermasalah',
                'stale' => 'Data kedaluwarsa',
                'offline' => 'Offline',
                'disabled' => 'Dinonaktifkan',
                default => $status['label'],
            };
        }

        if ($device) {
            $history->unionAll(DB::table('notifikasi')->where('jerigen_id', $device->id)
                ->where('tipe', 'sensor_fault')
                ->selectRaw("id, triggered_at as fault_time, 'notification' as kind, pesan as detail"));
        }
        $faultHistory = DB::query()->fromSub($history, 'fault_events')
            ->latest('fault_time')->orderBy('kind')->latest('id')
            ->paginate(8)->withQueryString()->fragment('fault-history')
            ->through(function ($row) use ($parameters): array {
                $message = match ($row->kind) {
                    'temperature' => 'DS18B20 melaporkan gangguan sensor.',
                    'frame' => 'Gangguan pada sensor '.implode(', ', array_map(
                        fn (string $sensor): string => $parameters[$sensor]['short'] ?? $sensor,
                        json_decode($row->detail, true, flags: JSON_THROW_ON_ERROR)
                    )).'.',
                    default => $row->detail,
                };

                return ['time' => Carbon::parse($row->fault_time, 'UTC'), 'message' => $message];
            });

        $lastContact = $device?->last_seen_at;
        $lastSeen = $lastContact === null || $mqttAt?->gt($lastContact) ? $mqttAt : $lastContact;
        $installed = $legacy ? ['suhu'] : $this->installedSensors($device);
        $notes = $device?->kalibrasi_config['verification'] ?? [];
        if (isset($device->kalibrasi_config['suhu']['verification']) && ! isset($notes['suhu'])) {
            $notes['suhu'] = $device->kalibrasi_config['suhu']['verification'];
        }
        $guides = self::GUIDES;

        return view('kalibrasi-sensor', $shared + compact(
            'legacy', 'legacyAvailable', 'parameters', 'status', 'mqttAt', 'sampleAt', 'lastSeen', 'rssi', 'faults', 'inputs', 'installed', 'notes', 'guides', 'faultHistory',
        ));
    }

    public function saveCalibration(Request $request): RedirectResponse
    {
        abort_unless($this->isTeknisi(), 403);

        $values = $request->validate([
            'kode_unit' => ['required', 'string', 'max:32'],
            'sensor' => ['required', Rule::in(array_keys(self::GUIDES))],
            'measured' => ['required', 'numeric', 'between:-100,10000'],
            'reference' => ['required', 'numeric', 'between:-100,10000'],
            'instrument' => ['required', 'string', 'max:140'],
        ]);

        DB::transaction(function () use ($request, $values): void {
            $device = $this->permittedJerigens()->where('kode_unit', $values['kode_unit'])->lockForUpdate()->firstOrFail();
            abort_unless($device->status_aktif && $device->retired_at === null, 409);
            abort_unless(in_array($values['sensor'], $this->installedSensors($device), true), 422, 'Sensor belum ditetapkan pada perangkat ini.');

            $calibration = $device->kalibrasi_config ?? [];
            $calibration['verification'][$values['sensor']] = [
                'measured' => (float) $values['measured'],
                'reference' => (float) $values['reference'],
                'instrument' => $values['instrument'],
                'recorded_at' => now()->toIso8601String(),
                'recorded_by' => $request->user()->name,
            ];
            $device->update(['kalibrasi_config' => $calibration]);
        }, attempts: 3);

        return redirect()->route('diagnostik-kalibrasi', ['device' => $values['kode_unit']])
            ->with('pesan_sukses', 'Catatan pemeriksaan disimpan. Konfigurasi firmware tidak berubah.');
    }

    public function saveTwoPoint(Request $request, MqttAlertService $mqtt): RedirectResponse
    {
        abort_unless($this->isTeknisi(), 403);
        $values = $request->validate([
            'kode_unit' => ['required', 'string', 'max:32'],
            'sensor' => ['required', 'in:ph,salinitas'],
            'raw_unit' => ['required', 'in:adc,mV'],
            'raw_1' => ['required', 'numeric', 'between:-1000000,1000000'],
            'raw_2' => ['required', 'numeric', 'between:-1000000,1000000'],
            'reference_1' => ['required', 'numeric', 'between:0,20000'],
            'reference_2' => ['required', 'numeric', 'between:0,20000'],
            'instrument' => ['required', 'string', 'max:140'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $raw1 = (float) $values['raw_1'];
        $raw2 = (float) $values['raw_2'];
        $reference1 = (float) $values['reference_1'];
        $reference2 = (float) $values['reference_2'];
        if (abs($raw2 - $raw1) < 0.000001 || $reference1 === $reference2) {
            throw ValidationException::withMessages(['raw_2' => 'Pembacaan mentah dan nilai acuan harus berbeda pada kedua titik.']);
        }
        $isPh = $values['sensor'] === 'ph';
        if ($isPh && max($reference1, $reference2) > 14) {
            throw ValidationException::withMessages(['reference_2' => 'Nilai acuan pH harus berada antara 0 dan 14.']);
        }

        $slope = ($reference2 - $reference1) / ($raw2 - $raw1);
        $device = DB::transaction(function () use ($request, $values, $slope, $raw1, $raw2, $reference1, $reference2, $isPh): Jerigen {
            $device = $this->permittedJerigens()->where('kode_unit', $values['kode_unit'])->lockForUpdate()->firstOrFail();
            abort_unless($device->status_aktif && $device->retired_at === null && $device->sensor_profile === 'six_sensor', 409);
            abort_unless(in_array($values['sensor'], $this->installedSensors($device), true), 422, 'Sensor belum terpasang.');

            $calibration = $device->kalibrasi_config ?? [];
            $calibration['two_point'][$isPh ? 'ph' : 'ec'] = [
                'input_unit' => $values['raw_unit'],
                'output_unit' => $isPh ? 'pH' : 'uS/cm',
                'points' => [[$raw1, $reference1], [$raw2, $reference2]],
                'slope' => $slope,
                'offset' => $reference1 - $slope * $raw1,
                'instrument' => $values['instrument'],
                'recorded_at' => now()->toIso8601String(),
                'recorded_by' => $request->user()->name,
            ];
            $device->update(['kalibrasi_config' => $calibration]);

            return $device;
        }, attempts: 3);

        $delivery = $mqtt->publishConfiguration($device);

        return redirect()->route('diagnostik-kalibrasi', ['device' => $device->kode_unit])
            ->with('pesan_sukses', $delivery->mode === 'live'
                ? 'Koefisien disimpan dan broker mengonfirmasi penerimaan konfigurasi.'
                : 'Koefisien disimpan di server. Penerimaan konfigurasi oleh broker belum dikonfirmasi.');
    }

    private function installedSensors(Jerigen $device): array
    {
        return $device->installed_sensors ?? ($device->sensor_profile === 'ds18b20' ? ['suhu'] : []);
    }
}
