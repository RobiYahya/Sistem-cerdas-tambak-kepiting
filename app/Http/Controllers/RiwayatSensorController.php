<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\KontrolLog;
use App\Models\SensorLog;
use App\Services\FuzzyMamdaniService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RiwayatSensorController extends Controller
{
    public function index(Request $request)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request);
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];
        if ($selectedModel === null) {
            return redirect()->route('perangkat.index');
        }
        $selectedDevice = $shared['selectedDevice'];

        $defaultStart = Carbon::now('Asia/Jakarta')->subDays(1)->toDateString();
        $defaultEnd = Carbon::now('Asia/Jakarta')->toDateString();

        [$startDate, $endDate] = $this->dateRange($request, $defaultStart);
        $activeTab = $request->query('tab', 'parameter');
        if ($selectedModel?->sensor_profile === 'ds18b20' || ! in_array($activeTab, ['parameter', 'fuzzy', 'aktuator'], true)) {
            $activeTab = 'parameter';
        }
        $chartRanges = ['1h' => 1, '24h' => 24, '7d' => 168, '30d' => 720];
        $range = $request->query('range', '24h');
        $chartRange = is_string($range) && isset($chartRanges[$range]) ? $range : '24h';

        $window = [
            Carbon::parse($startDate, 'Asia/Jakarta')->startOfDay()->utc(),
            Carbon::parse($endDate, 'Asia/Jakarta')->endOfDay()->utc(),
        ];
        $sensorLogs = $activeTab === 'aktuator' ? collect() : $this->historyQuery($selectedModel)
            ->whereBetween('recorded_at', $window)->latest('recorded_at')->latest('id')
            ->paginate(10)->withQueryString()->fragment('pager-history');

        $readings = $sensorLogs->map(function (SensorLog $row) {
            $statusSlug = match (strtolower($row->status_fuzzy ?? '')) {
                'sangat baik' => 'sangat-baik',
                'baik' => 'baik',
                'kurang baik' => 'kurang-baik',
                'buruk' => 'buruk',
                default => 'unknown',
            };
            $rulesArr = is_array($row->aturan_aktif) ? $row->aturan_aktif : [];

            return [
                'source_label' => $row->sourceLabel(),
                'tanggal' => $row->recorded_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y'),
                'tanggal_format' => $row->recorded_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y'),
                'waktu' => $row->recorded_at->copy()->timezone('Asia/Jakarta')->format('H:i'),
                'ph' => $this->measurement($row->nilai_ph, 2),
                'sal' => $this->measurement($row->salinitas_ppt, 1),
                'do' => $this->measurement($row->do_mgl, 2),
                'suhu' => $this->measurement($row->suhu_c, 1),
                'ntu' => $this->measurement($row->turbiditas_ntu, 0),
                'level' => $this->measurement($row->level_air, 0),
                'ik' => $this->measurement($row->ik, 1),
                'io' => $this->measurement($row->io, 1),
                'if_fisik' => $this->measurement($row->if_fisik, 1),
                'skor' => $this->measurement($row->skor_fuzzy, 1),
                'status' => $statusSlug,
                'status_label' => strtoupper($row->status_fuzzy ?? '—'),
                'aturan' => implode(', ', array_slice($rulesArr, 0, 5)) ?: '—',
                'aktuator' => $row->aksi_ringkas ?: '?',
            ];
        })->values()->all();

        $kontrolLogs = $activeTab === 'aktuator'
            ? $selectedModel->kontrolLogs()->whereBetween('executed_at', $window)
                ->latest('executed_at')->latest('id')->paginate(10)->withQueryString()->fragment('pager-history')
            : collect();

        $totalEntri = $activeTab === 'aktuator' ? $kontrolLogs->total() : $sensorLogs->total();
        $tanggal = Carbon::parse($startDate)->format('d/m/Y');
        if ($startDate !== $endDate) {
            $tanggal .= ' – '.Carbon::parse($endDate)->format('d/m/Y');
        }
        $tanggalIso = $defaultEnd;

        $end = now();
        $start = $end->copy()->subHours($chartRanges[$chartRange]);
        $bucket = (int) ceil($chartRanges[$chartRange] * 3600 / 120);
        $ranked = $this->historyQuery($selectedModel)->select('sensor_log.*')
            ->selectRaw('ROW_NUMBER() OVER (
                PARTITION BY FLOOR(TIMESTAMPDIFF(SECOND, ?, recorded_at) / ?)
                ORDER BY recorded_at DESC, id DESC
            ) AS sample_rank', [$start, $bucket])->whereBetween('recorded_at', [$start, $end]);
        $ascLogs = SensorLog::query()->fromSub($ranked, 'sensor_log')->where('sample_rank', 1)->orderBy('recorded_at')->get();
        $eventQuery = $selectedModel->kontrolLogs()->where('outcome', 'applied')
            ->whereNotIn('aktuator', ['mode', 'keputusan'])->whereBetween('executed_at', [$start, $end])
            ->latest('executed_at')->latest('id');
        $chartEvents = (clone $eventQuery)->paginate(5, ['executed_at', 'aktuator', 'aksi'], 'events_page')
            ->withQueryString()->fragment('pager-events')
            ->through(fn (KontrolLog $event): array => [
                'label' => $event->executed_at->copy()->timezone('Asia/Jakarta')->format('d/m H:i'),
                'actuator' => $event->aktuator,
                'action' => $event->aksi,
            ]);
        // Keep the chart payload bounded without truncating the event history.
        $events = $eventQuery->limit(100)->get(['executed_at'])
            ->map(fn (KontrolLog $event): array => ['at' => $event->executed_at->timestamp * 1000])->all();
        $chartData = [
            'start' => $start->timestamp * 1000,
            'end' => $end->timestamp * 1000,
            'timestamps' => $ascLogs->map(fn (SensorLog $log): int => $log->recorded_at->timestamp * 1000)->all(),
            'events' => $events,
            'labels' => $ascLogs->map(fn ($r) => $r->recorded_at->copy()->timezone('Asia/Jakarta')->format('d/m H:i'))->all(),
            'sources' => $ascLogs->map(fn (SensorLog $row): string => $row->sourceLabel())->all(),
            'ph' => $ascLogs->map(fn ($r) => $r->nilai_ph === null ? null : round($r->nilai_ph, 2))->all(),
            'do' => $ascLogs->map(fn ($r) => $r->do_mgl === null ? null : round($r->do_mgl, 2))->all(),
            'suhu' => $ascLogs->map(fn ($r) => $r->suhu_c === null ? null : round($r->suhu_c, 1))->all(),
            'salinitas' => $ascLogs->map(fn ($r) => $r->salinitas_ppt === null ? null : round($r->salinitas_ppt, 1))->all(),
            'kekeruhan' => $ascLogs->map(fn ($r) => $r->turbiditas_ntu === null ? null : round($r->turbiditas_ntu, 0))->all(),
            'level' => $ascLogs->map(fn ($r) => $r->level_air === null ? null : round($r->level_air, 0))->all(),
        ];

        return view('riwayat-sensor', array_merge($shared, compact(
            'readings', 'sensorLogs', 'kontrolLogs', 'activeTab', 'tanggal', 'tanggalIso',
            'startDate', 'endDate', 'totalEntri', 'chartEvents', 'chartData', 'chartRange'
        )));
    }

    public function exportCsv(Request $request)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request);
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];
        if ($selectedModel === null) {
            return redirect()->route('perangkat.index');
        }
        $device = $shared['selectedDevice'];

        [$startDate, $endDate] = $this->dateRange($request, now('Asia/Jakarta')->subDays(7)->toDateString());

        $logs = $this->historyQuery($selectedModel)
            ->whereBetween('recorded_at', [
                Carbon::parse($startDate, 'Asia/Jakarta')->startOfDay()->utc(),
                Carbon::parse($endDate, 'Asia/Jakarta')->endOfDay()->utc(),
            ])
            ->orderByDesc('recorded_at')
            ->get();

        $deviceId = $device['id'] ?? 'tanpa-wadah';
        $filename = "laporan_kualitas_air_{$deviceId}_{$startDate}_sd_{$endDate}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($logs, $device, $startDate, $endDate) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            $writeRow = static function (array $cells) use ($handle): void {
                $cells = array_map(static function (mixed $cell): mixed {
                    return is_string($cell) && preg_match('/\A[\x00-\x20]*[=+@-]/', $cell)
                        && ! preg_match('/\A-?\d+(?:,\d+)?\z/', $cell)
                        ? "'".$cell
                        : $cell;
                }, $cells);
                fputcsv($handle, $cells, ';', '"', '');
            };

            $writeRow(['LAPORAN DATA TELEMETRI & INFERENSI FUZZY KUALITAS AIR LAUT - AQUACRAB IOT']);
            $writeRow(['Wadah Budidaya', ($device['nama'] ?? '-').' ('.($device['id'] ?? '-').')']);
            $writeRow(['Lokasi', $device['lokasi'] ?? '-']);
            $writeRow(['Pembudidaya', $device['petambak'] ?? '-']);
            $writeRow(['Periode Ekspor', "{$startDate} s.d. {$endDate}"]);
            $writeRow(['Total Data', $logs->count().' baris tercatat']);
            $writeRow([]);

            $writeRow([
                'Tanggal', 'Waktu', 'ID Wadah', 'pH Air', 'Salinitas (ppt)',
                'DO (mg/L)', 'Suhu Air (°C)', 'Kekeruhan (NTU)', 'Level Air (%)',
                'IK', 'IO', 'IF', 'Skor SKA (z*)', 'Status Kualitas Air', 'Aksi Aktuator Sistem', 'Sumber data',
            ]);

            foreach ($logs as $row) {
                $writeRow([
                    $row->recorded_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y'),
                    $row->recorded_at->copy()->timezone('Asia/Jakarta')->format('H:i'),
                    $device['id'] ?? 'tanpa-wadah',
                    $this->measurement($row->nilai_ph, 2),
                    $this->measurement($row->salinitas_ppt, 1),
                    $this->measurement($row->do_mgl, 2),
                    $this->measurement($row->suhu_c, 1),
                    $this->measurement($row->turbiditas_ntu, 0),
                    $this->measurement($row->level_air, 0),
                    $this->measurement($row->ik, 1),
                    $this->measurement($row->io, 1),
                    $this->measurement($row->if_fisik, 1),
                    $this->measurement($row->skor_fuzzy, 1),
                    strtoupper($row->status_fuzzy ?? '—'),
                    $row->aksi_ringkas ?: '?',
                    $row->sourceLabel(),
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportPdf(Request $request)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request);
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];
        if ($selectedModel === null) {
            return redirect()->route('perangkat.index');
        }
        $device = $shared['selectedDevice'];

        [$startDate, $endDate] = $this->dateRange($request, now('Asia/Jakarta')->subDays(7)->toDateString());

        $logs = $this->historyQuery($selectedModel)
            ->whereBetween('recorded_at', [
                Carbon::parse($startDate, 'Asia/Jakarta')->startOfDay()->utc(),
                Carbon::parse($endDate, 'Asia/Jakarta')->endOfDay()->utc(),
            ])
            ->orderByDesc('recorded_at')
            ->get();

        $readings = $logs->map(function (SensorLog $row) {
            $statusSlug = match (strtolower($row->status_fuzzy ?? '')) {
                'sangat baik' => 'baik',
                'baik' => 'baik',
                'kurang baik' => 'cukup',
                'buruk' => 'waspada',
                default => 'unknown',
            };

            return [
                'tanggal' => $row->recorded_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y'),
                'source_label' => $row->sourceLabel(),
                'waktu' => $row->recorded_at->copy()->timezone('Asia/Jakarta')->format('H:i'),
                'ph' => $this->measurement($row->nilai_ph, 2),
                'sal' => $this->measurement($row->salinitas_ppt, 1),
                'do' => $this->measurement($row->do_mgl, 2),
                'suhu' => $this->measurement($row->suhu_c, 1),
                'ntu' => $this->measurement($row->turbiditas_ntu, 0),
                'level' => $this->measurement($row->level_air, 0),
                'skor' => $this->measurement($row->skor_fuzzy, 1),
                'status' => $statusSlug,
                'status_label' => strtoupper($row->status_fuzzy ?? '—'),
                'aktuator' => $row->aksi_ringkas ?: '?',
            ];
        })->all();

        $total = $logs->count();
        $avgSkor = $logs->avg('skor_fuzzy');

        $stats = [
            'total_entri' => $total,
            'avg_ph' => $this->measurement($logs->avg('nilai_ph'), 2),
            'avg_do' => $this->measurement($logs->avg('do_mgl'), 2, ' mg/L'),
            'avg_sal' => $this->measurement($logs->avg('salinitas_ppt'), 1, ' ppt'),
            'avg_suhu' => $this->measurement($logs->avg('suhu_c'), 1, ' °C'),
            'avg_ntu' => $this->measurement($logs->avg('turbiditas_ntu'), 0, ' NTU'),
            'avg_skor' => $this->measurement($avgSkor, 1),
            'status' => $avgSkor === null ? 'BELUM ADA DATA' : strtoupper(app(FuzzyMamdaniService::class)->classifySka((float) $avgSkor)),
        ];

        $printedAt = Carbon::now('Asia/Jakarta')->translatedFormat('d F Y, H:i').' WIB';
        $periodeText = $startDate === $endDate
            ? Carbon::parse($startDate)->translatedFormat('d F Y')
            : Carbon::parse($startDate)->translatedFormat('d M Y').' s.d. '.Carbon::parse($endDate)->translatedFormat('d M Y');

        return view('laporan-pdf', compact(
            'device', 'readings', 'startDate', 'endDate', 'stats', 'printedAt', 'periodeText'
        ));
    }

    private function historyQuery(?Jerigen $device): Builder
    {
        if ($device?->sensor_profile === 'ds18b20') {
            $readings = DB::table('device_temperature_readings')
                ->selectRaw("id, jerigen_id, received_at as recorded_at, suhu as suhu_c, 'physical' as source")
                ->where('jerigen_id', $device->id);

            return SensorLog::query()->fromSub($readings, 'sensor_log');
        }

        return SensorLog::where('jerigen_id', $device?->id)->where('source', 'physical');
    }

    private function measurement(float|int|null $value, int $precision, string $unit = ''): string
    {
        return $value === null ? '—' : number_format($value, $precision, ',', '.').$unit;
    }

    private function dateRange(Request $request, string $defaultStart): array
    {
        $dates = $request->validate(['start_date' => 'nullable|date_format:Y-m-d', 'end_date' => 'nullable|date_format:Y-m-d']);
        $start = $dates['start_date'] ?? $defaultStart;
        $end = $dates['end_date'] ?? now('Asia/Jakarta')->toDateString();
        if ($start > $end) {
            throw ValidationException::withMessages(['end_date' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.']);
        }

        return [$start, $end];
    }
}
