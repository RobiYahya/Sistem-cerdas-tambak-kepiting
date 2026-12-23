<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\SensorLog;
use App\Services\ActuatorControl;
use App\Services\DeviceProvisioning;
use App\Services\FuzzyMamdaniService;
use App\Services\PrototypeTelemetry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if (! $request->query->has('device')) {
            return redirect()->route('perangkat.index', $request->query('source') === 'pwa' ? ['source' => 'pwa'] : []);
        }

        $context = $this->buildSharedContext($request, false);
        $device = $context['selectedModel'];
        $location = trim(mb_strtolower($device->lokasi ?? ''));
        $comparisonDevices = collect($context['devices'])->filter(fn (array $candidate): bool => $candidate['owner_id'] === $device->nelayan_id
            && trim(mb_strtolower($candidate['lokasi'] ?? '')) === $location
        );

        $comparisonDevices = $this->paginateCollection($comparisonDevices, 6, 'compare_page', 'pager-compare');
        $alerts = $device->notifikasis()->latest('triggered_at')->latest('id')
            ->paginate(3, ['*'], 'alerts_page')->withQueryString()->fragment('pager-alerts');
        $activeWarning = $device->notifikasis()->where('status_konfirmasi', 'pending')
            ->whereIn('prioritas', ['kritis', 'tinggi'])->latest('triggered_at')->first();
        $decisions = $device->sensor_profile !== 'ds18b20'
            ? $device->sensorLogs()->where('source', 'physical')->latest('recorded_at')->latest('id')
                ->paginate(5, ['*'], 'decisions_page')->withQueryString()->fragment('pager-decisions')
            : collect();
        $actuations = $device->kontrolLogs()->where('outcome', 'applied')
            ->whereNotIn('aktuator', ['mode', 'keputusan'])->latest('executed_at')->latest('id')
            ->paginate(4, ['*'], 'actuations_page')->withQueryString()->fragment('pager-actuations');

        return view('dashboard', $context + [
            'comparisonDevices' => $comparisonDevices,
            'sensorSpecs' => FuzzyMamdaniService::defaultInputConfig(),
            'optimalRanges' => FuzzyMamdaniService::optimalRanges(),
            'dashboardAlerts' => $alerts,
            'activeWarning' => $activeWarning,
            'dashboardDecisions' => $decisions,
            'dashboardActuations' => $actuations,
            'dashboardActuatorLabels' => [
                'solenoid_valve' => 'Katup solenoid',
                'aerator' => 'Aerator',
                'dosing_pump' => 'Pompa dosis',
                'pompa_sirkulasi' => 'Pompa sirkulasi',
            ],
        ]);
    }

    public function prototype(): RedirectResponse
    {
        return redirect()->route('perangkat.index');
    }

    public function telemetry(Jerigen $device, PrototypeTelemetry $prototype, DeviceProvisioning $provisioning, FuzzyMamdaniService $fuzzy): JsonResponse
    {
        $device = $this->permittedJerigens()->findOrFail($device->id);
        $deviceStatus = $provisioning->status($device);
        $status = $deviceStatus['state'];
        if ($device->sensor_profile === 'ds18b20') {
            $snapshot = $prototype->deviceSnapshot($device);

            return response()->json([
                'status' => $status,
                'connection' => $deviceStatus,
                'recorded_at' => $snapshot['data']['received_at'] ?? null,
                'readings' => ['suhu' => $snapshot['data']['suhu'] ?? null],
                'score' => null,
                'quality' => null,
                'history' => $snapshot['history'] ?? [],
            ]);
        }

        $history = $device->sensorLogs()->where('source', 'physical')->latest('recorded_at')->latest('id')->limit(24)->get();
        $log = $history->first();
        $frames = DB::table('six_sensor_frames')->where('source', 'physical')->where('unit_code', $device->kode_unit)
            ->latest('sampled_at')->latest('id')->limit(120)->get(['readings', 'sampled_at', 'status']);
        $frame = $frames->first();
        $recordedAt = $frame ? Carbon::parse($frame->sampled_at, 'UTC') : $log?->recorded_at;
        $matchingScore = $status === 'online' && $recordedAt && $log?->recorded_at->equalTo($recordedAt) && $frame?->status !== 'sensor_fault';

        $readings = $frame ? json_decode($frame->readings, true, flags: JSON_THROW_ON_ERROR) : $this->sensorInputs($log);
        $evaluation = $matchingScore ? $fuzzy->evaluate($readings, $device->fuzzy_config) : null;

        return response()->json([
            'status' => $status,
            'recorded_at' => $recordedAt?->toIso8601String(),
            'readings' => $readings,
            'connection' => $deviceStatus,
            'memberships' => ($evaluation['valid'] ?? false) ? $evaluation['mu'] : null,
            'indices' => $matchingScore ? ['IK' => $log->ik, 'IO' => $log->io, 'IF' => $log->if_fisik] : null,
            'score' => $matchingScore ? $log->skor_fuzzy : null,
            'quality' => $matchingScore ? $log->status_fuzzy : null,
            'actuators' => collect($device->actuator_states)
                ->only(ActuatorControl::ACTUATORS)->filter(fn (mixed $state): bool => is_array($state) && isset($state['acknowledged_at'], $state['aktif']))
                ->map(fn (array $state): array => ['active' => (bool) $state['aktif'], 'confirmed_at' => $state['acknowledged_at']]),
            'history' => $frame
                ? $frames->reverse()->values()->map(fn (object $sample): array => [
                    'received_at' => Carbon::parse($sample->sampled_at, 'UTC')->toIso8601String(),
                    'readings' => json_decode($sample->readings, true, flags: JSON_THROW_ON_ERROR),
                ])
                : $history->reverse()->values()->map(fn (SensorLog $sample): array => [
                    'received_at' => $sample->recorded_at->toIso8601String(),
                    'readings' => $this->sensorInputs($sample),
                ]),
        ]);
    }
}
