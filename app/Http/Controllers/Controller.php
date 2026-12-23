<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\Notifikasi;
use App\Models\SensorLog;
use App\Services\DeviceProvisioning;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

abstract class Controller
{
    protected function paginateCollection(Collection $items, int $size, string $name, string $fragment): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage($name);

        return (new LengthAwarePaginator(
            $items->forPage($page, $size)->values(), $items->count(), $size, $page,
            ['path' => request()->url(), 'pageName' => $name]
        ))->withQueryString()->fragment($fragment);
    }

    protected function currentRole(): string
    {
        return auth()->user()?->aquaCrabRole() ?? 'nelayan';
    }

    protected function isTeknisi(): bool
    {
        return auth()->user()?->hasTechnicalAccess() ?? false;
    }

    protected function permittedJerigens(bool $includePending = false): Builder
    {
        $query = $includePending ? Jerigen::query() : Jerigen::query()->registered();

        if (! $this->isTeknisi()) {
            return $query->whereHas('nelayan', fn (Builder $owners) => $owners->where('user_id', auth()->id()));
        }

        return $query;
    }

    protected function accessibleJerigens(): Collection
    {
        return $this->permittedJerigens()->with(['nelayan', 'kepitings', 'latestSensorLog'])->orderBy('nomor_unit')->get();
    }

    protected function formatJerigenCard(Jerigen $j): array
    {
        $log = $j->latestSensorLog;

        $ph = $log?->nilai_ph;
        $sal = $log?->salinitas_ppt;
        $do = $log?->do_mgl;
        $suhu = $log?->suhu_c;
        $ntu = $log?->turbiditas_ntu;
        $level = $log?->level_air;

        $skor = $log?->skor_fuzzy;
        $statusFuzzy = $log?->status_fuzzy ?? 'Belum ada data';

        $kepitingAktif = $j->kepitings->where('status', 'aktif');
        $jumlahKepiting = $kepitingAktif->count();
        $beratRata = $kepitingAktif->avg('berat_awal');

        $lastSeen = $j->last_seen_at?->diffForHumans() ?? 'Belum terhubung';

        return [
            'db_id' => $j->id,
            'owner_id' => $j->nelayan_id,
            'recorded_at' => $log?->recorded_at?->copy()->timezone('Asia/Jakarta')->format('d/m H:i'),
            'battery_percent' => $j->battery_percent,
            'id' => $j->kode_unit,
            'nama' => $j->nama,
            'tipe' => $j->tipe ?: 'Bioreaktor Mini 20L',
            'lokasi' => $j->lokasi,
            'kapasitas' => $j->kapasitas ?: 20,
            'petambak' => $j->nelayan?->nama ?? 'Belum ditetapkan',
            'populasi' => $jumlahKepiting > 0 ? "{$jumlahKepiting} ekor Scylla serrata (".number_format((float) $beratRata, 1, '.', '')."g · {$j->kapasitas}L)" : 'Belum ada kepiting tercatat',
            'rssi' => $j->last_seen_at && $j->rssi < 0 ? $j->rssi.' dBm' : '—',
            'rssi_num' => $j->last_seen_at && $j->rssi < 0 ? $j->rssi : null,
            'uptime' => $j->uptime_formatted,
            'firmware' => $j->firmware_version,
            'status' => $this->deviceTelemetryStatus($j),
            'last_seen' => $lastSeen,
            'kualitas' => strtoupper($statusFuzzy),
            'kualitas_label' => $statusFuzzy,
            'indeks' => $skor === null ? null : round($skor, 1),
            'ik' => $log?->ik,
            'io' => $log?->io,
            'if_fisik' => $log?->if_fisik,
            'ph' => $ph === null ? '—' : number_format($ph, 2, ',', '.'),
            'ph_raw' => $ph,
            'suhu' => $suhu === null ? '—' : number_format($suhu, 1, ',', '.').' °C',
            'suhu_raw' => $suhu,
            'do' => $do === null ? '—' : number_format($do, 2, ',', '.'),
            'do_raw' => $do,
            'salinitas' => $sal === null ? '—' : number_format($sal, 1, ',', '.').' ppt',
            'sal_raw' => $sal,
            'ntu_raw' => $ntu,
            'level_raw' => $level,
            'mode_kontrol' => $j->mode_kontrol ?: 'auto',
        ];
    }

    /**
     * Siapkan konteks bersama untuk header, sidebar, pemilih unit, dan drawer notifikasi.
     */
    protected function buildSharedContext(Request $request, bool $useSessionSelection = true): array
    {
        $jerigens = $this->accessibleJerigens();
        $devices = $jerigens->map(fn (Jerigen $j) => $this->formatJerigenCard($j))->values()->all();

        $selectedModel = null;
        if ($request->query->has('device')) {
            $code = $request->query('device');
            abort_unless(is_string($code) && $code !== '', 404);
            $selectedModel = $jerigens->firstWhere('kode_unit', $code);
            abort_unless($selectedModel, 404);
        } elseif ($useSessionSelection && $code = $request->session()->get('selected_device_id')) {
            $selectedModel = $jerigens->firstWhere('kode_unit', $code);
            if (! $selectedModel) {
                $request->session()->forget('selected_device_id');
            }
        }

        $selectedDevice = $selectedModel ? $this->formatJerigenCard($selectedModel) : null;
        if ($selectedDevice) {
            $request->session()->put('selected_device_id', $selectedDevice['id']);
        }

        $jerigenIds = $jerigens->pluck('id')->all();
        $unreadNotifCount = Notifikasi::whereIn('jerigen_id', $jerigenIds)
            ->where('status_konfirmasi', 'pending')
            ->count();

        $selectedUnreadCount = $selectedModel
            ? Notifikasi::where('jerigen_id', $selectedModel->id)->where('status_konfirmasi', 'pending')->count()
            : $unreadNotifCount;

        return [
            'userRole' => $this->currentRole(),
            'isTeknisi' => $this->isTeknisi(),
            'jerigens' => $jerigens,
            'devices' => $devices,
            'selectedModel' => $selectedModel,
            'selectedDevice' => $selectedDevice,
            'unreadNotifCount' => $unreadNotifCount,
            'selectedUnreadCount' => $selectedUnreadCount,
        ];
    }

    protected function deviceTelemetryStatus(Jerigen $device): string
    {
        return app(DeviceProvisioning::class)->status($device)['state'];
    }

    /** @return array{ph: ?float, salinitas: ?float, do: ?float, suhu: ?float, kekeruhan: ?float, level_air: ?float} */
    protected function sensorInputs(?SensorLog $log): array
    {
        return [
            'ph' => $log?->nilai_ph,
            'salinitas' => $log?->salinitas_ppt,
            'do' => $log?->do_mgl,
            'suhu' => $log?->suhu_c,
            'kekeruhan' => $log?->turbiditas_ntu,
            'level_air' => $log?->level_air,
        ];
    }
}
