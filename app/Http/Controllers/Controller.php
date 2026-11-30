<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\Notifikasi;
use App\Services\FuzzyMamdaniService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

abstract class Controller
{
    protected function currentRole(): string
    {
        return session('user_role', 'teknisi');
    }

    protected function isTeknisi(): bool
    {
        return $this->currentRole() === 'teknisi';
    }

    protected function accessibleJerigens(): Collection
    {
        $query = Jerigen::with(['nelayan', 'kepitings', 'latestSensorLog'])->orderBy('nomor_unit');

        if (! $this->isTeknisi()) {
            $nelayanUnits = (clone $query)->whereIn('kode_unit', ['AQ-BOX-A1', 'AQ-BOX-B2'])->get();
            if ($nelayanUnits->isNotEmpty()) {
                return $nelayanUnits;
            }
        }

        return $query->get();
    }

    protected function formatJerigenCard(Jerigen $j, ?FuzzyMamdaniService $fuzzy = null): array
    {
        $fuzzy ??= new FuzzyMamdaniService();
        $log = $j->latestSensorLog;

        $ph = $log ? (float) $log->nilai_ph : 7.80;
        $sal = $log ? (float) $log->salinitas_ppt : 26.4;
        $do = $log ? (float) $log->do_mgl : 6.10;
        $suhu = $log ? (float) $log->suhu_c : 28.6;
        $ntu = $log ? (float) $log->turbiditas_ntu : 18.0;
        $level = $log ? (float) $log->level_air : 82.0;

        $skor = $log ? (float) $log->skor_fuzzy : 78.6;
        $statusFuzzy = $log ? $log->status_fuzzy : $fuzzy->classifySka($skor);

        $kepitingAktif = $j->kepitings->where('status', 'aktif');
        $jumlahKepiting = max(1, $kepitingAktif->count());
        $beratRata = $kepitingAktif->avg('berat_awal') ?: 185.5;

        $isOnline = $j->status_koneksi === 'online';
        $lastSeen = $j->last_seen_at ? $j->last_seen_at->diffForHumans() : 'Baru saja';

        return [
            'db_id'            => $j->id,
            'id'               => $j->kode_unit,
            'token'            => $j->api_token,
            'nama'             => $j->nama,
            'tipe'             => $j->tipe ?: 'Bioreaktor Mini 20L',
            'lokasi'           => $j->lokasi,
            'kapasitas'        => $j->kapasitas ?: 20,
            'petambak'         => $j->nelayan?->nama ?? 'Pak Robi (Petambak Binaan)',
            'populasi'         => "{$jumlahKepiting} ekor Scylla serrata (" . number_format($beratRata, 1, '.', '') . "g · {$j->kapasitas}L)",
            'rssi'             => ($j->rssi ?? -68) . ' dBm',
            'rssi_num'         => $j->rssi ?? -68,
            'uptime'           => $j->uptime_formatted,
            'firmware'         => $j->firmware_version ?: 'v2.4.1-esp32',
            'baterai'          => 'Adaptor 12V 5A',
            'status'           => $isOnline ? 'online' : 'offline',
            'last_seen'        => $lastSeen,
            'kualitas'         => strtoupper($statusFuzzy),
            'kualitas_label'   => $statusFuzzy,
            'indeks'           => round($skor, 1),
            'ik'               => $log ? round((float) $log->ik, 1) : 76.4,
            'io'               => $log ? round((float) $log->io, 1) : 81.2,
            'if_fisik'         => $log ? round((float) $log->if_fisik, 1) : 84.5,
            'ph'               => number_format($ph, 2, ',', '.'),
            'ph_raw'           => $ph,
            'suhu'             => number_format($suhu, 1, ',', '.') . ' °C',
            'suhu_raw'         => $suhu,
            'do'               => number_format($do, 2, ',', '.'),
            'do_raw'           => $do,
            'salinitas'        => number_format($sal, 1, ',', '.') . ' ppt',
            'sal_raw'          => $sal,
            'ntu_raw'          => $ntu,
            'level_raw'        => $level,
            'mode_kontrol'     => $j->mode_kontrol ?: 'auto',
        ];
    }

    /**
     * Siapkan konteks bersama untuk header, sidebar, pemilih unit, dan drawer notifikasi.
     */
    protected function buildSharedContext(Request $request, bool $fallbackFirst = true): array
    {
        $fuzzy = new FuzzyMamdaniService();
        $jerigens = $this->accessibleJerigens();
        $devices = $jerigens->map(fn (Jerigen $j) => $this->formatJerigenCard($j, $fuzzy))->values()->all();

        $requestedCode = $request->query('device');
        if ($requestedCode === null && $fallbackFirst) {
            $requestedCode = session('selected_device_id');
        }

        $selectedModel = null;
        if ($requestedCode && $jerigens->isNotEmpty()) {
            $selectedModel = $jerigens->firstWhere('kode_unit', $requestedCode);
        }
        if (! $selectedModel && $fallbackFirst && $jerigens->isNotEmpty()) {
            $selectedModel = $jerigens->first();
        }

        $selectedDevice = $selectedModel ? $this->formatJerigenCard($selectedModel, $fuzzy) : null;

        if ($selectedDevice) {
            session([
                'selected_device_id' => $selectedDevice['id'],
                'has_device'         => true,
            ]);
        }

        $jerigenIds = $jerigens->pluck('id')->all();
        $drawerNotifs = Notifikasi::with('jerigen')
            ->whereIn('jerigen_id', $jerigenIds)
            ->orderByRaw("CASE WHEN status_konfirmasi = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('triggered_at')
            ->limit(8)
            ->get();

        $unreadNotifCount = Notifikasi::whereIn('jerigen_id', $jerigenIds)
            ->where('status_konfirmasi', 'pending')
            ->count();

        $selectedUnreadCount = $selectedModel
            ? Notifikasi::where('jerigen_id', $selectedModel->id)->where('status_konfirmasi', 'pending')->count()
            : $unreadNotifCount;

        return [
            'userRole'            => $this->currentRole(),
            'isTeknisi'           => $this->isTeknisi(),
            'jerigens'            => $jerigens,
            'devices'             => $devices,
            'selectedModel'       => $selectedModel,
            'selectedDevice'      => $selectedDevice,
            'drawerNotifs'        => $drawerNotifs,
            'unreadNotifCount'    => $unreadNotifCount,
            'selectedUnreadCount' => $selectedUnreadCount,
            'menus'               => $this->getSidebarMenus($selectedDevice['id'] ?? null),
        ];
    }

    protected function getSidebarMenus(?string $deviceId = null): array
    {
        $dashUrl = $deviceId ? route('dashboard', ['device' => $deviceId]) : route('dashboard');

        $menus = [
            ['label' => 'Dashboard',        'icon' => 'bi-grid-fill',         'route' => 'dashboard',        'url' => $dashUrl],
            ['label' => 'Inferensi Fuzzy',  'icon' => 'bi-water',             'route' => 'inferensi-fuzzy',  'url' => route('inferensi-fuzzy')],
            ['label' => 'Riwayat Sensor',   'icon' => 'bi-file-earmark-text', 'route' => 'riwayat-sensor',   'url' => route('riwayat-sensor')],
            ['label' => 'Kontrol Aktuator', 'icon' => 'bi-sliders',           'route' => 'kontrol-aktuator', 'url' => route('kontrol-aktuator')],
            ['label' => 'Notifikasi',       'icon' => 'bi-bell',              'route' => 'notifikasi-wadah', 'url' => route('notifikasi-wadah')],
        ];

        return $menus;
    }
}
