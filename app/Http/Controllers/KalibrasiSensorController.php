<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Services\MqttAlertService;
use Illuminate\Http\Request;

class KalibrasiSensorController extends Controller
{
    public function index(Request $request)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request, true);
        if (! $this->isTeknisi()) {
            $url = $shared['selectedDevice']
                ? route('dashboard', ['device' => $shared['selectedDevice']['id']])
                : route('dashboard');
            return redirect($url)->with('pesan_warning', 'Akses dibatasi: Kalibrasi sensor & diagnostik hardware khusus untuk Teknisi/Admin (UC10).');
        }

        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];
        $log = $selectedModel?->latestSensorLog;

        $currentValues = [
            'ph'        => number_format((float) ($log?->nilai_ph ?? 7.8), 1, '.', ''),
            'salinitas' => number_format((float) ($log?->salinitas_ppt ?? 22.4), 1, '.', ''),
            'do'        => number_format((float) ($log?->do_mgl ?? 6.1), 1, '.', '') . ' mg/L',
            'suhu'      => number_format((float) ($log?->suhu_c ?? 28.6), 1, '.', ''),
            'kekeruhan' => round((float) ($log?->turbiditas_ntu ?? 18)) . ' NTU',
            'level_air' => round((float) ($log?->level_air ?? 82)) . '%',
        ];

        $probes = $selectedModel?->kalibrasi_config ?: [];
        $focusDiagnostik = $request->boolean('diagnostik', false);

        return view('kalibrasi-sensor', array_merge($shared, compact('probes', 'currentValues', 'focusDiagnostik')));
    }

    public function diagnostik(Request $request)
    {
        $request->merge(['diagnostik' => 1]);
        return $this->index($request);
    }

    public function saveCalibration(Request $request, MqttAlertService $mqtt)
    {
        if (! $this->isTeknisi()) {
            return redirect()->back()->with('pesan_warning', 'Hanya Teknisi yang diizinkan mengantrekan kalibrasi sensor.');
        }

        $validated = $request->validate([
            'kode_unit' => 'required|string',
            'sensor'    => 'required|in:ph,salinitas,do,suhu,kekeruhan,level_air',
            'point1'    => 'required|numeric',
            'point2'    => 'required|numeric',
            'offset'    => 'required|numeric|between:-50,50',
            'referensi' => 'required|string|max:140',
        ]);

        $jerigen = Jerigen::where('kode_unit', $validated['kode_unit'])->firstOrFail();
        $cal = $jerigen->kalibrasi_config ?: [];
        $key = $validated['sensor'];

        $unitSuffix = match ($key) {
            'ph'        => ' pH',
            'salinitas' => ' ppt',
            'do'        => ' mg/L',
            'suhu'      => ' °C',
            'kekeruhan' => ' NTU',
            'level_air' => ' cm',
            default     => '',
        };

        $offsetFloat = (float) $validated['offset'];
        $sign = $offsetFloat >= 0 ? '+' : '';
        $cal[$key]['point1'] = (string) $validated['point1'];
        $cal[$key]['point2'] = (string) $validated['point2'];
        $cal[$key]['offset'] = $offsetFloat;
        $cal[$key]['offset_fmt'] = $sign . number_format($offsetFloat, 2, ',', '.') . $unitSuffix;
        $cal[$key]['referensi'] = $validated['referensi'];
        $cal[$key]['last_cal'] = now()->translatedFormat('d M Y, H:i') . ' WIB';

        $jerigen->kalibrasi_config = $cal;
        $jerigen->save();

        $modeLabel = $mqtt->isLiveDispatchEnabled() ? 'LIVE TLS 8883' : 'MOCK MODE';
        $mqtt->publishMqtt($jerigen, 'config', [
            'type'        => 'calibration',
            'sensor'      => $key,
            'point_1'     => (float) $validated['point1'],
            'point_2'     => (float) $validated['point2'],
            'offset'      => $offsetFloat,
            'reference'   => $validated['referensi'],
            'calibrated_by' => session('username', 'operator_tambak'),
            'ts'          => now()->toIso8601String(),
        ], 2);

        return redirect()->route('kalibrasi-sensor', ['device' => $jerigen->kode_unit])
            ->with('pesan_sukses', "Kalibrasi probe " . strtoupper($key) . " pada {$jerigen->kode_unit} berhasil disimpan dan diantrekan ke topik crab/{$jerigen->kode_unit}/config (QoS 2 — {$modeLabel}).");
    }
}
