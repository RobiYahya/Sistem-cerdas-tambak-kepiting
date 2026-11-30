<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\KontrolLog;
use App\Models\SensorLog;
use Carbon\Carbon;
use Illuminate\Http\Request;

class RiwayatSensorController extends Controller
{
    public function index(Request $request)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request, true);
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];
        $selectedDevice = $shared['selectedDevice'];

        $defaultStart = Carbon::now()->subDays(1)->toDateString();
        $defaultEnd = Carbon::now()->toDateString();

        $startDate = $request->query('start_date', $defaultStart);
        $endDate = $request->query('end_date', $defaultEnd);
        $activeTab = $request->query('tab', 'parameter'); // parameter | fuzzy | aktuator

        $logsQuery = SensorLog::where('jerigen_id', $selectedModel?->id)
            ->whereBetween('recorded_at', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ])
            ->orderByDesc('recorded_at');

        $sensorLogs = $logsQuery->get();
        if ($sensorLogs->isEmpty() && $selectedModel) {
            $sensorLogs = SensorLog::where('jerigen_id', $selectedModel->id)
                ->orderByDesc('recorded_at')
                ->limit(48)
                ->get();
        }

        $readings = $sensorLogs->map(function (SensorLog $row) {
            $statusSlug = match (strtolower($row->status_fuzzy)) {
                'sangat baik' => 'sangat-baik',
                'baik'        => 'baik',
                'kurang baik' => 'kurang-baik',
                default       => 'buruk',
            };
            $rulesArr = is_array($row->aturan_aktif) ? $row->aturan_aktif : [];

            return [
                'tanggal'        => $row->recorded_at->format('d/m/Y'),
                'tanggal_format' => $row->recorded_at->translatedFormat('d M Y'),
                'waktu'          => $row->recorded_at->format('H:i'),
                'ph'             => number_format((float) $row->nilai_ph, 2, ',', '.'),
                'sal'            => number_format((float) $row->salinitas_ppt, 1, ',', '.'),
                'do'             => number_format((float) $row->do_mgl, 2, ',', '.'),
                'suhu'           => number_format((float) $row->suhu_c, 1, ',', '.'),
                'ntu'            => (int) round((float) $row->turbiditas_ntu),
                'level'          => (int) round((float) $row->level_air),
                'ik'             => number_format((float) $row->ik, 1, ',', '.'),
                'io'             => number_format((float) $row->io, 1, ',', '.'),
                'if_fisik'       => number_format((float) $row->if_fisik, 1, ',', '.'),
                'skor'           => number_format((float) $row->skor_fuzzy, 1, ',', '.'),
                'status'         => $statusSlug,
                'status_label'   => strtoupper($row->status_fuzzy),
                'aturan'         => implode(', ', array_slice($rulesArr, 0, 5)) ?: 'R5, R14, R20',
                'aktuator'       => $row->aksi_ringkas ?: 'Standby',
            ];
        })->values()->all();

        $kontrolLogs = $selectedModel
            ? KontrolLog::where('jerigen_id', $selectedModel->id)->orderByDesc('executed_at')->limit(40)->get()
            : collect();

        $totalEntri = count($readings);
        $tanggal = Carbon::parse($startDate)->format('d/m/Y');
        if ($startDate !== $endDate) {
            $tanggal .= ' – ' . Carbon::parse($endDate)->format('d/m/Y');
        }
        $tanggalIso = $defaultEnd;

        $ascLogs = $sensorLogs->take(24)->reverse()->values();
        $chartData = [
            'labels'    => $ascLogs->map(fn ($r) => $r->recorded_at->format('H:i'))->all(),
            'ph'        => $ascLogs->map(fn ($r) => round((float) $r->nilai_ph, 2))->all(),
            'do'        => $ascLogs->map(fn ($r) => round((float) $r->do_mgl, 2))->all(),
            'suhu'      => $ascLogs->map(fn ($r) => round((float) $r->suhu_c, 1))->all(),
            'salinitas' => $ascLogs->map(fn ($r) => round((float) $r->salinitas_ppt, 1))->all(),
            'kekeruhan' => $ascLogs->map(fn ($r) => round((float) $r->turbiditas_ntu, 0))->all(),
            'level'     => $ascLogs->map(fn ($r) => round((float) $r->level_air, 0))->all(),
        ];

        return view('riwayat-sensor', array_merge($shared, compact(
            'readings', 'kontrolLogs', 'activeTab', 'tanggal', 'tanggalIso',
            'startDate', 'endDate', 'totalEntri', 'chartData'
        )));
    }

    public function exportCsv(Request $request)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request, true);
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];
        $device = $shared['selectedDevice'];

        $startDate = $request->query('start_date', Carbon::now()->subDays(7)->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->toDateString());

        $logs = SensorLog::where('jerigen_id', $selectedModel?->id)
            ->whereBetween('recorded_at', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ])
            ->orderByDesc('recorded_at')
            ->get();

        if ($logs->isEmpty() && $selectedModel) {
            $logs = SensorLog::where('jerigen_id', $selectedModel->id)->orderByDesc('recorded_at')->get();
        }

        $deviceId = $device['id'] ?? 'AQ-BOX-A1';
        $filename = "laporan_kualitas_air_{$deviceId}_{$startDate}_sd_{$endDate}.csv";

        $headers = [
            'Content-Type'        => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($logs, $device, $startDate, $endDate) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, ['LAPORAN DATA TELEMETRI & INFERENSI FUZZY KUALITAS AIR LAUT - AQUACRAB IOT'], ';');
            fputcsv($handle, ['Wadah Budidaya', ($device['nama'] ?? '-') . ' (' . ($device['id'] ?? '-') . ')'], ';');
            fputcsv($handle, ['Lokasi', $device['lokasi'] ?? '-'], ';');
            fputcsv($handle, ['Pembudidaya', $device['petambak'] ?? '-'], ';');
            fputcsv($handle, ['Periode Ekspor', "{$startDate} s.d. {$endDate}"], ';');
            fputcsv($handle, ['Total Data', $logs->count() . ' baris tercatat'], ';');
            fputcsv($handle, [], ';');

            fputcsv($handle, [
                'Tanggal', 'Waktu', 'ID Wadah', 'pH Air', 'Salinitas (ppt)',
                'DO (mg/L)', 'Suhu Air (°C)', 'Kekeruhan (NTU)', 'Level Air (%)',
                'IK', 'IO', 'IF', 'Skor SKA (z*)', 'Status Kualitas Air', 'Aksi Aktuator Sistem',
            ], ';');

            foreach ($logs as $row) {
                fputcsv($handle, [
                    $row->recorded_at->format('d/m/Y'),
                    $row->recorded_at->format('H:i'),
                    $device['id'] ?? 'AQ-BOX-A1',
                    number_format((float) $row->nilai_ph, 2, ',', '.'),
                    number_format((float) $row->salinitas_ppt, 1, ',', '.'),
                    number_format((float) $row->do_mgl, 2, ',', '.'),
                    number_format((float) $row->suhu_c, 1, ',', '.'),
                    (int) round((float) $row->turbiditas_ntu),
                    (int) round((float) $row->level_air),
                    number_format((float) $row->ik, 1, ',', '.'),
                    number_format((float) $row->io, 1, ',', '.'),
                    number_format((float) $row->if_fisik, 1, ',', '.'),
                    number_format((float) $row->skor_fuzzy, 1, ',', '.'),
                    strtoupper($row->status_fuzzy),
                    $row->aksi_ringkas ?: 'Standby',
                ], ';');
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

        $shared = $this->buildSharedContext($request, true);
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];
        $device = $shared['selectedDevice'];

        $startDate = $request->query('start_date', Carbon::now()->subDays(7)->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->toDateString());

        $logs = SensorLog::where('jerigen_id', $selectedModel?->id)
            ->whereBetween('recorded_at', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ])
            ->orderByDesc('recorded_at')
            ->get();

        if ($logs->isEmpty() && $selectedModel) {
            $logs = SensorLog::where('jerigen_id', $selectedModel->id)->orderByDesc('recorded_at')->get();
        }

        $readings = $logs->map(function (SensorLog $row) {
            $statusSlug = match (strtolower($row->status_fuzzy)) {
                'sangat baik' => 'baik',
                'baik'        => 'baik',
                'kurang baik' => 'cukup',
                default       => 'waspada',
            };
            return [
                'tanggal'      => $row->recorded_at->format('d/m/Y'),
                'waktu'        => $row->recorded_at->format('H:i'),
                'ph'           => number_format((float) $row->nilai_ph, 2, ',', '.'),
                'sal'          => number_format((float) $row->salinitas_ppt, 1, ',', '.'),
                'do'           => number_format((float) $row->do_mgl, 2, ',', '.'),
                'suhu'         => number_format((float) $row->suhu_c, 1, ',', '.'),
                'ntu'          => (int) round((float) $row->turbiditas_ntu),
                'level'        => (int) round((float) $row->level_air),
                'skor'         => number_format((float) $row->skor_fuzzy, 1, ',', '.'),
                'status'       => $statusSlug,
                'status_label' => strtoupper($row->status_fuzzy),
                'aktuator'     => $row->aksi_ringkas ?: 'Standby',
            ];
        })->all();

        $total = $logs->count();
        $avgSkor = $total > 0 ? round((float) $logs->avg('skor_fuzzy'), 1) : 78.6;

        $stats = [
            'total_entri' => $total,
            'avg_ph'      => number_format($total > 0 ? (float) $logs->avg('nilai_ph') : 7.80, 2, ',', '.'),
            'avg_do'      => number_format($total > 0 ? (float) $logs->avg('do_mgl') : 6.10, 2, ',', '.') . ' mg/L',
            'avg_sal'     => number_format($total > 0 ? (float) $logs->avg('salinitas_ppt') : 26.4, 1, ',', '.') . ' ppt',
            'avg_suhu'    => number_format($total > 0 ? (float) $logs->avg('suhu_c') : 29.8, 1, ',', '.') . ' °C',
            'avg_ntu'     => round($total > 0 ? (float) $logs->avg('turbiditas_ntu') : 18) . ' NTU',
            'avg_skor'    => number_format($avgSkor, 1, ',', '.'),
            'status'      => $avgSkor >= 82 ? 'SANGAT BAIK' : ($avgSkor >= 55 ? 'BAIK' : ($avgSkor >= 30 ? 'KURANG BAIK' : 'BURUK')),
        ];

        $printedAt = Carbon::now()->translatedFormat('d F Y, H:i') . ' WIB';
        $periodeText = $startDate === $endDate
            ? Carbon::parse($startDate)->translatedFormat('d F Y')
            : Carbon::parse($startDate)->translatedFormat('d M Y') . ' s.d. ' . Carbon::parse($endDate)->translatedFormat('d M Y');

        return view('laporan-pdf', compact(
            'device', 'readings', 'startDate', 'endDate', 'stats', 'printedAt', 'periodeText'
        ));
    }
}
