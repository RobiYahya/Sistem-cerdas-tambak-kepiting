<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\Notifikasi;
use App\Services\FuzzyMamdaniService;
use Illuminate\Http\Request;

class MobilePwaController extends Controller
{
    /**
     * Antarmuka Aplikasi Android / PWA 3 Layar Utama (Gambar Hal. 18 PDF Briefing):
     * (a) Beranda — rincian enam parameter & SKA
     * (b) Penelusuran penalaran fuzzy (Tahap 1 s.d. Tahap 4)
     * (c) Kontrol aktuator dan notifikasi terkini
     */
    public function index(Request $request, FuzzyMamdaniService $fuzzy)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request, true);
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];

        $log = $selectedModel?->latestSensorLog;
        $belumAdaData = ! $log;
        $inputs = [
            'ph'        => $log ? (float) $log->nilai_ph : 7.80,
            'salinitas' => $log ? (float) $log->salinitas_ppt : 26.4,
            'do'        => $log ? (float) $log->do_mgl : 6.10,
            'suhu'      => $log ? (float) $log->suhu_c : 32.4,
            'kekeruhan' => $log ? (float) $log->turbiditas_ntu : 18.0,
            'level_air' => $log ? (float) $log->level_air : 82.0,
        ];

        $eval = $fuzzy->evaluate($inputs, $selectedModel?->fuzzy_config);
        $activeScreen = $request->query('screen', 'beranda'); // beranda | fuzzy | kontrol

        $notifs = $selectedModel
            ? Notifikasi::where('jerigen_id', $selectedModel->id)->orderByDesc('triggered_at')->limit(5)->get()
            : collect();

        $actStates = $selectedModel?->actuator_states ?: [];
        $modeOtomatis = ($selectedModel?->mode_kontrol ?? 'auto') === 'auto';

        return view('mobile-pwa', array_merge($shared, compact(
            'inputs', 'eval', 'activeScreen', 'notifs', 'actStates', 'modeOtomatis'
        )));
    }
}
