<?php

namespace App\Http\Controllers;

use App\Services\FuzzyMamdaniService;
use App\Services\MqttAlertService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PengaturanFuzzyController extends Controller
{
    public function index(Request $request, MqttAlertService $mqtt): View|RedirectResponse
    {
        abort_unless($this->isTeknisi(), 403);
        $shared = $this->buildSharedContext($request);
        $selectedModel = $shared['selectedModel'];
        if ($selectedModel === null) {
            return redirect()->route('perangkat.index');
        }

        $defaultMeta = FuzzyMamdaniService::defaultInputConfig();
        $savedFuzzy = $selectedModel?->fuzzy_config ?: [];

        $fuzzyParams = [];
        foreach ($defaultMeta as $paramKey => $meta) {
            $sets = [];
            foreach ($meta['sets'] as $term => $abcd) {
                $vals = $savedFuzzy[$paramKey][$term] ?? $abcd;
                $sets[$term] = array_values(array_map('floatval', $vals));
            }
            $fuzzyParams[$paramKey] = [
                'label' => $meta['label'].' ('.$meta['unit'].')',
                'name' => $meta['short'],
                'unit' => $meta['unit'],
                'key' => $paramKey,
                'sets' => $sets,
            ];
        }

        $intervalAkuisisi = $selectedModel?->interval_akuisisi ?? 300;
        $intervalHeartbeat = $selectedModel?->interval_heartbeat ?? 60;
        $dispatchLive = $mqtt->isLiveDispatchEnabled();

        return view('pengaturan-fuzzy', array_merge($shared, compact(
            'fuzzyParams', 'intervalAkuisisi', 'intervalHeartbeat', 'dispatchLive'
        )));
    }

    public function saveFuzzyConfig(Request $request, MqttAlertService $mqtt): RedirectResponse
    {
        abort_unless($this->isTeknisi(), 403);

        $validated = $request->validate([
            'kode_unit' => 'required|string',
            'interval_akuisisi' => 'required|integer|between:30,3600',
            'interval_heartbeat' => 'required|integer|between:15,900',
            'sets' => 'required|array',
            'sets.*.*.*' => ['required', 'numeric'],
        ]);

        $jerigen = $this->permittedJerigens()->where('kode_unit', $validated['kode_unit'])->firstOrFail();
        $defaultMeta = FuzzyMamdaniService::defaultInputConfig();
        abort_if(! $jerigen->status_aktif || $jerigen->sensor_profile === 'ds18b20', 409);
        $newSets = [];

        foreach ($defaultMeta as $paramKey => $meta) {
            $newSets[$paramKey] = [];
            foreach ($meta['sets'] as $term => $defaultAbcd) {
                $raw = $validated['sets'][$paramKey][$term] ?? $defaultAbcd;
                $a = (float) ($raw['a'] ?? $raw[0] ?? $defaultAbcd[0]);
                $b = (float) ($raw['b'] ?? $raw[1] ?? $defaultAbcd[1]);
                $c = (float) ($raw['c'] ?? $raw[2] ?? $defaultAbcd[2]);
                $d = (float) ($raw['d'] ?? $raw[3] ?? $defaultAbcd[3]);

                if (! (is_finite($a) && is_finite($d) && $a <= $b && $b <= $c && $c <= $d && $a < $d)) {
                    return redirect()->back()->withInput()->with('invalid_parameter', $paramKey)->with(
                        'pesan_warning',
                        "Validasi batas monoton gagal pada parameter {$paramKey} himpunan '{$term}': wajib memenuhi a ≤ b ≤ c ≤ d (diterima [{$a}, {$b}, {$c}, {$d}])."
                    );
                }

                $newSets[$paramKey][$term] = [$a, $b, $c, $d];
            }
        }

        $jerigen->update([
            'interval_akuisisi' => (int) $validated['interval_akuisisi'],
            'interval_heartbeat' => (int) $validated['interval_heartbeat'],
            'fuzzy_config' => $newSets,
        ]);

        $delivery = $mqtt->publishConfiguration($jerigen);

        return redirect()->route('pengaturan', ['device' => $jerigen->kode_unit])
            ->with('pesan_sukses', $delivery->mode === 'live'
                ? 'Pengaturan disimpan dan broker mengonfirmasi penerimaan konfigurasi.'
                : 'Pengaturan disimpan di server. Penerimaan konfigurasi oleh broker belum dikonfirmasi.');
    }
}
