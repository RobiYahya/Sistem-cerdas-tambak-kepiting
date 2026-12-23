<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\Nelayan;
use App\Models\Notifikasi;
use App\Services\DeviceProvisioning;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeviceController extends Controller
{
    public function __construct(private DeviceProvisioning $provisioning) {}

    private function ownerMatches(string $search = ''): \Illuminate\Pagination\LengthAwarePaginator
    {
        return Nelayan::query()->whereNotNull('user_id')
            ->when($search !== '', fn ($query) => $query->whereLike('nama', '%'.addcslashes($search, '\\%_').'%'))
            ->orderBy('nama')->orderBy('id')->paginate(3, ['id', 'nama'], 'owner_page');
    }

    public function owners(Request $request): JsonResponse
    {
        abort_unless($this->isTeknisi(), 403);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'owner_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);
        $matches = $this->ownerMatches($data['q'] ?? '');

        return response()->json([
            'items' => $matches->items(),
            'page' => $matches->currentPage(),
            'last' => $matches->lastPage(),
        ]);
    }

    public function index(Request $request): View
    {
        $request->session()->forget('selected_device_id');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $search = $filters['q'] ?? '';

        $units = $this->permittedJerigens();
        $totalUnits = (clone $units)->count();
        $records = (clone $units)->with('latestSensorLog')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->whereLike('nama', '%'.$search.'%')->orWhereLike('kode_unit', '%'.$search.'%')
                    ->orWhereLike('lokasi', '%'.$search.'%');
            }))
            ->orderBy('nama')->orderBy('id')->paginate(9)->withPath(route('perangkat.index'))->withQueryString()->fragment('pager-devices')
            ->through(fn (Jerigen $device): array => ['device' => $device, 'status' => $this->provisioning->status($device)]);

        $scores = (clone $units)
            ->where(fn ($query) => $query->whereNull('sensor_profile')->orWhere('sensor_profile', '!=', 'ds18b20'))
            ->with('latestSensorLog:id,jerigen_id,recorded_at,skor_fuzzy,status_fuzzy')
            ->get(['id'])->pluck('latestSensorLog')
            ->filter(fn ($log) => $log?->skor_fuzzy !== null);
        $notifications = Notifikasi::query()->whereIn('jerigen_id', $this->permittedJerigens()->select('id'));

        return view('perangkat-index', [
            'records' => $records,
            'pendingCodes' => $this->permittedJerigens(includePending: true)
                ->inRegistrationWindow()->whereNull('registered_at')->whereNull('retired_at')
                ->latest('id')->paginate(5, ['kode_unit'], 'pending_page')
                ->withPath(route('perangkat.index'))->withQueryString()->fragment('pager-pending')
                ->through(fn (Jerigen $row) => $row->kode_unit),
            'sensors' => DeviceProvisioning::SENSORS,
            'selectedOwner' => $this->isTeknisi() && is_numeric(old('owner_id'))
                ? Nelayan::whereNotNull('user_id')->find(old('owner_id'), ['id', 'nama']) : null,
            'owners' => $this->isTeknisi() ? $this->ownerMatches() : null,
            'search' => $search,
            'totalUnits' => $totalUnits,
            'optimalCount' => $scores->whereIn('status_fuzzy', ['Baik', 'Sangat Baik'])->count(),
            'warningCount' => $scores->whereIn('status_fuzzy', ['Kurang Baik', 'Buruk'])->count(),
            'averageScore' => $scores->avg('skor_fuzzy'),
            'isTeknisi' => $this->isTeknisi(),
            'unreadNotifCount' => $notifications->where('status_konfirmasi', 'pending')->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $attributes = $this->validateDevice($request);
        $attributes['sensor_profile'] = $attributes['installed_sensors'] === ['suhu'] ? 'ds18b20' : 'six_sensor';
        if ($this->isTeknisi()) {
            $request->validate(['owner_id' => ['nullable', 'integer', Rule::exists('nelayan', 'id')->whereNotNull('user_id')]]);
            $ownerId = $request->integer('owner_id') ?: null;
        } else {
            $ownerId = Nelayan::query()->where('user_id', $request->user()->id)->value('id');
            abort_if($ownerId === null, 403);
        }

        $device = DB::transaction(function () use ($attributes, $ownerId): Jerigen {
            $device = Jerigen::create($attributes + [
                'kode_unit' => 'AQ-'.strtoupper(bin2hex(random_bytes(10))),
                'nelayan_id' => $ownerId,
                'tipe' => 'ESP32',
                'api_token' => bin2hex(random_bytes(32)),
                'status_aktif' => true,
                'status_koneksi' => 'offline',
                'rssi' => 0,
                'uptime_detik' => 0,
                'firmware_version' => '',
                'mode_kontrol' => 'manual',
                'interval_akuisisi' => $attributes['sensor_profile'] === 'ds18b20' ? 5 : 60,
            ]);

            $device->update(['nomor_unit' => $device->id]);

            return $device;
        });

        return redirect()->route('perangkat.show', ['device' => $device->kode_unit, 'langkah' => 3]);
    }

    public function show(Request $request, string $device): View
    {
        $record = $this->findDevice($device);
        $pending = $record->registered_at === null;
        $data = [
            'device' => $record,
            'deviceStatus' => $this->provisioning->status($record),
            'configuration' => $this->provisioning->configuration($record),
            'sensors' => DeviceProvisioning::SENSORS,
            'canProvision' => $this->isTeknisi(),
            'wizardStep' => $request->integer('langkah'),
        ];
        if ($pending) {
            return $this->index($request)->with('registration', $data);
        }

        $context = $this->buildSharedContext($request->duplicate(['device' => $record->kode_unit]));

        return view('perangkat-detail', $context + $data);
    }

    public function status(string $device): JsonResponse
    {
        return response()->json($this->provisioning->status($this->findDevice($device)));
    }

    public function firmware(string $device): Response
    {
        $record = $this->findDevice($device);
        $configuration = $this->provisioning->configuration($record);
        abort_unless($record->retired_at === null && $record->status_aktif && $configuration['firmware_project'] !== null
            && $configuration['broker_host'] !== null, 409);

        return response($this->provisioning->firmwareHeader($record, $configuration), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="aquacrab_local.h"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function provision(Request $request, string $device): RedirectResponse
    {
        $this->findDevice($device);
        abort_unless($this->isTeknisi(), 403);
        $validated = $request->validate([
            'certificate' => ['required', 'file', 'max:16'],
            'acl_ready' => ['accepted'],
        ], [
            'certificate.required' => 'Pilih berkas sertifikat publik yang ditandatangani CA broker.',
            'acl_ready.accepted' => 'Konfirmasi operator broker telah menyiapkan ACL khusus perangkat ini.',
        ]);

        DB::transaction(function () use ($request, $device, $validated): void {
            $record = $this->findDevice($device, forUpdate: true);
            $configuration = $this->provisioning->configuration($record);
            abort_unless($record->retired_at === null && $record->status_aktif && $configuration['broker_host'] !== null
                && $record->sensor_profile !== null, 409);
            if ($record->device_certificate_fingerprint !== null) {
                $request->validate(['old_certificate_revoked' => 'accepted'], [
                    'old_certificate_revoked.accepted' => 'Konfirmasi pencabutan sertifikat lama dan pemutusan sesi lama di broker.',
                ]);
            }
            $fingerprint = $this->provisioning->certificateFingerprint($record, $validated['certificate']->get());
            if ($record->device_certificate_fingerprint === $fingerprint) {
                throw ValidationException::withMessages(['certificate' => 'Gunakan sertifikat baru untuk rotasi.']);
            }

            $record->forceFill([
                'device_certificate_fingerprint' => $fingerprint,
                'configuration_issued_at' => now(),
            ])->save();
        }, 3);

        return redirect()->route('perangkat.show', ['device' => $device, 'langkah' => 4])
            ->with('pesan_sukses', 'Sertifikat publik tercatat. Sambungkan ESP32 untuk memeriksa telemetri.');
    }

    public function update(Request $request, string $device): RedirectResponse
    {
        $record = $this->findDevice($device);
        $attributes = $this->validateDevice($request, $record);
        DB::transaction(function () use ($device, $attributes): void {
            $record = $this->findDevice($device, forUpdate: true);
            abort_if($record->registered_at === null, 409);
            $record->update($attributes);
        }, 3);

        return redirect()->to(route('perangkat.show', $device).'#pengaturan')->with('pesan_sukses', 'Pengaturan perangkat disimpan.');
    }

    public function activation(Request $request, string $device): RedirectResponse
    {
        $this->findDevice($device);
        $request->validate(['active' => ['required', 'boolean']]);
        $active = $request->boolean('active');

        DB::transaction(function () use ($device, $active): void {
            $record = $this->findDevice($device, forUpdate: true);
            abort_if($record->registered_at === null, 409);
            if ($record->status_aktif !== $active) {
                $record->update([
                    'status_aktif' => $active,
                    'status_koneksi' => 'offline',
                    'configuration_issued_at' => $active && $record->configuration_issued_at !== null ? now() : $record->configuration_issued_at,
                ]);
            }
        }, 3);

        return redirect()->route('perangkat.show', $device)->with('pesan_sukses', $active
            ? 'Penerimaan data perangkat diaktifkan.' : 'Penerimaan data perangkat dinonaktifkan. Histori tersimpan.');
    }

    public function complete(string $device): RedirectResponse
    {
        DB::transaction(function () use ($device): void {
            $record = $this->findDevice($device, forUpdate: true);
            if ($record->registered_at !== null) {
                return;
            }

            if (! $this->provisioning->status($record)['registration_ready']) {
                throw ValidationException::withMessages(['connection' => 'Nyalakan ESP32 dan tunggu pembacaan valid dari semua sensor yang dipilih sebelum menyelesaikan pendaftaran.']);
            }

            $record->update(['registered_at' => now()]);
        }, 3);

        return redirect()->route('perangkat.index')->with('registered_device', $device);
    }

    public function cancel(string $device): RedirectResponse
    {
        DB::transaction(function () use ($device): void {
            $record = $this->findDevice($device, forUpdate: true);
            abort_if($record->registered_at !== null, 409);
            $record->update(['retired_at' => now(), 'status_aktif' => false, 'status_koneksi' => 'offline']);
        }, 3);

        return redirect()->route('perangkat.index')->with('pesan_sukses', 'Pendaftaran dibatalkan.');
    }

    private function findDevice(string $code, bool $forUpdate = false): Jerigen
    {
        return $this->permittedJerigens(includePending: true)
            ->where('kode_unit', $code)->whereNull('retired_at')
            ->where(fn ($query) => $query->whereNotNull('registered_at')->orWhere(fn ($pending) => $pending->inRegistrationWindow()))
            ->when($forUpdate, fn ($query) => $query->lockForUpdate())->firstOrFail();
    }

    /**
     * @return array{nama: string, lokasi: string, description: ?string, installed_sensors?: list<string>}
     */
    private function validateDevice(Request $request, ?Jerigen $device = null): array
    {
        $rules = [
            'nama' => ['required', 'string', 'max:120'],
            'lokasi' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
        $profile = $device?->sensor_profile;
        if ($profile !== null || $device === null) {
            $rules['installed_sensors'] = ['required', 'array', 'min:1', 'max:6'];
            $rules['installed_sensors.*'] = ['required', 'distinct', Rule::in(array_keys(DeviceProvisioning::SENSORS))];
        }
        $validated = $request->validate($rules, [
            'nama.required' => 'Isi nama perangkat atau wadah.',
            'lokasi.required' => 'Isi lokasi perangkat.',
            'installed_sensors.required' => 'Pilih sensor yang sudah terpasang.',
        ]);
        if ($profile === 'ds18b20' && $validated['installed_sensors'] !== ['suhu']) {
            throw ValidationException::withMessages(['installed_sensors' => 'Profil DS18B20 hanya mendukung satu sensor suhu.']);
        }

        return $validated + ['description' => null];
    }
}
