<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\Notifikasi;
use Illuminate\Http\Request;

class NotifikasiController extends Controller
{
    public function index(Request $request)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request, true);
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];

        $query = Notifikasi::with('jerigen')->orderByDesc('triggered_at');
        if ($selectedModel) {
            $query->where('jerigen_id', $selectedModel->id);
        } else {
            $query->whereIn('jerigen_id', $shared['jerigens']->pluck('id'));
        }

        $rows = $query->get();

        $stats = [
            'kritis'         => $rows->where('prioritas', 'kritis')->count(),
            'tinggi'         => $rows->where('prioritas', 'tinggi')->count(),
            'sedang'         => $rows->where('prioritas', 'sedang')->count(),
            'rendah'         => $rows->where('prioritas', 'rendah')->count(),
            'butuh_tindakan' => $rows->where('status_konfirmasi', 'pending')->count(),
        ];

        $notifikasiList = $rows->map(function (Notifikasi $n) {
            $level = strtolower($n->prioritas);
            $badge = match ($level) {
                'kritis' => 'PERINGATAN KRITIS',
                'tinggi' => 'PERINGATAN TINGGI',
                'sedang' => 'PERINGATAN SEDANG',
                default  => 'INFO RENDAH',
            };

            return [
                'id'              => $n->id,
                'level'           => $level,
                'badge'           => $badge,
                'badge_class'     => "pbadge-{$level}",
                'card_class'      => "notif-card-{$level}",
                'wadah'           => $n->jerigen?->nama ?? 'Unit 01 — Jerigen Bioreaktor 20L A1',
                'waktu'           => $n->triggered_at ? $n->triggered_at->diffForHumans() : 'Baru saja',
                'judul'           => $n->judul,
                'pemicu'          => $n->nilai_pemicu ?: '-',
                'kanal'           => $n->kanal ?: ['push'],
                'info_pengiriman' => $n->info_pengiriman ?: 'Terkirim via rule engine AquaCrab IoT',
                'deskripsi'       => $n->pesan,
                'status'          => $n->status_konfirmasi === 'confirmed' ? 'confirmed' : 'pending',
                'konfirmasi'      => $n->dikonfirmasi_oleh,
            ];
        })->values()->all();

        return view('notifikasi-wadah', array_merge($shared, compact('stats', 'notifikasiList')));
    }

    public function confirm(Request $request, int $id)
    {
        if (! session('is_logged_in', false)) {
            return $request->wantsJson() ? response()->json(['ok' => false], 401) : redirect()->route('login');
        }

        $notif = Notifikasi::findOrFail($id);
        $actor = $this->isTeknisi() ? 'Budi Santoso (Teknisi)' : 'Pak Robi (Pembudidaya)';

        $notif->update([
            'status_konfirmasi' => 'confirmed',
            'dikonfirmasi_oleh' => "Telah dikonfirmasi oleh {$actor} (Baru saja)",
            'dikonfirmasi_pada' => now(),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'ok'   => true,
                'note' => $notif->dikonfirmasi_oleh,
            ]);
        }

        return redirect()->back()->with('pesan_sukses', 'Peringatan telah dikonfirmasi dan eskalasi pengulangan dihentikan.');
    }

    public function confirmAll(Request $request)
    {
        if (! session('is_logged_in', false)) {
            return $request->wantsJson() ? response()->json(['ok' => false], 401) : redirect()->route('login');
        }

        $kodeUnit = $request->input('kode_unit');
        $actor = $this->isTeknisi() ? 'Budi Santoso (Teknisi)' : 'Pak Robi (Pembudidaya)';

        $q = Notifikasi::where('status_konfirmasi', 'pending');
        if ($kodeUnit) {
            $jerigen = Jerigen::where('kode_unit', $kodeUnit)->first();
            if ($jerigen) {
                $q->where('jerigen_id', $jerigen->id);
            }
        }

        $count = $q->update([
            'status_konfirmasi' => 'confirmed',
            'dikonfirmasi_oleh' => "Telah dikonfirmasi massal oleh {$actor} (" . now()->format('H:i') . " WIB)",
            'dikonfirmasi_pada' => now(),
        ]);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'updated' => $count]);
        }

        return redirect()->back()->with('pesan_sukses', "{$count} peringatan aktif telah ditandai selesai.");
    }
}
