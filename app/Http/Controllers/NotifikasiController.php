<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\Notifikasi;
use App\Services\WebPushDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NotifikasiController extends Controller
{
    private const PRIORITIES = 'in:all,kritis,tinggi,sedang,rendah';

    public function panel(Request $request): \Illuminate\Contracts\View\View
    {
        $priority = $request->validate(['priority' => ['sometimes', self::PRIORITIES]])['priority'] ?? 'all';
        $drawerNotifs = Notifikasi::with('jerigen')
            ->whereIn('jerigen_id', $this->permittedJerigens()->select('id'))
            ->when($priority !== 'all', fn ($query) => $query->where('prioritas', $priority))
            ->orderByRaw("CASE WHEN status_konfirmasi = 'pending' THEN 0 ELSE 1 END")
            ->latest('triggered_at')->latest('id')->paginate(8)->appends(['priority' => $priority]);

        return view('partials.notification-items', compact('drawerNotifs'));
    }

    public function index(Request $request, WebPushDelivery $push)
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

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'priority' => ['sometimes', self::PRIORITIES],
        ]);
        $search = $data['q'] ?? '';
        $priority = $data['priority'] ?? 'all';
        $rows = Notifikasi::where('jerigen_id', $selectedModel->id);
        $stats = (clone $rows)->selectRaw('prioritas, COUNT(*) as jumlah')
            ->groupBy('prioritas')->pluck('jumlah', 'prioritas')->all();
        $stats['butuh_tindakan'] = (clone $rows)->where('status_konfirmasi', 'pending')->count();

        $pattern = '%'.addcslashes($search, '\\%_').'%';
        $notifikasiList = $rows->with('jerigen')
            ->when($priority !== 'all', fn ($query) => $query->where('prioritas', $priority))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($pattern) {
                $query->whereLike('judul', $pattern)->orWhereLike('pesan', $pattern)
                    ->orWhereHas('jerigen', fn ($device) => $device->whereLike('nama', $pattern));
            }))
            ->latest('triggered_at')->latest('id')->paginate(6)->withQueryString()->fragment('pager-notifs')
            ->through(function (Notifikasi $n) {
                $level = strtolower($n->prioritas);
                $badge = match ($level) {
                    'kritis' => 'PERINGATAN KRITIS',
                    'tinggi' => 'PERINGATAN TINGGI',
                    'sedang' => 'PERINGATAN SEDANG',
                    default => 'INFO RENDAH',
                };

                return [
                    'id' => $n->id,
                    'level' => $level,
                    'badge' => $badge,
                    'badge_class' => "pbadge-{$level}",
                    'card_class' => "notif-card-{$level}",
                    'wadah' => $n->jerigen?->nama ?? 'Wadah tidak tersedia',
                    'waktu' => $n->triggered_at?->locale('id')->diffForHumans() ?? 'Waktu belum tercatat',
                    'judul' => $n->judul,
                    'pemicu' => $n->nilai_pemicu ?: '-',
                    'kanal' => $n->kanal ?: [],
                    'info_pengiriman' => $n->info_pengiriman ?: 'Status pengiriman belum tercatat',
                    'deskripsi' => $n->pesan,
                    'status' => $n->status_konfirmasi === 'confirmed' ? 'confirmed' : 'pending',
                    'konfirmasi' => $n->dikonfirmasi_oleh,
                ];
            });

        $pushKey = $push->publicKey();

        return view('notifikasi-wadah', array_merge($shared, compact('search', 'priority', 'stats', 'notifikasiList', 'pushKey')));
    }

    public function subscribe(Request $request, WebPushDelivery $push): Response
    {
        abort_unless($push->publicKey(), 503);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1900'],
            'keys.p256dh' => ['required', 'string', 'size:87'],
            'keys.auth' => ['required', 'string', 'size:22'],
        ]);
        abort_unless($push->supportsEndpoint($data['endpoint'])
            && $push->validKeys($data['keys']['p256dh'], $data['keys']['auth']), 422);
        $push->register($request->user()->id, $data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth']);

        return response()->noContent();
    }

    public function unsubscribe(Request $request, WebPushDelivery $push): Response
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1900']]);
        $push->remove($request->user()->id, $data['endpoint']);

        return response()->noContent();
    }

    public function confirm(Request $request, int $id)
    {
        if (! session('is_logged_in', false)) {
            return $request->wantsJson() ? response()->json(['ok' => false], 401) : redirect()->route('login');
        }

        $notif = Notifikasi::whereIn('jerigen_id', $this->permittedJerigens()->select('id'))->findOrFail($id);
        $actor = $request->user()->name;

        Notifikasi::whereKey($notif->id)->where('status_konfirmasi', 'pending')->update([
            'status_konfirmasi' => 'confirmed',
            'dikonfirmasi_oleh' => "Telah dikonfirmasi oleh {$actor} (Baru saja)",
            'dikonfirmasi_pada' => now(),
        ]);
        $notif->refresh();

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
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

        $kodeUnit = $request->validate(['kode_unit' => ['nullable', 'string', 'max:32']])['kode_unit'] ?? null;
        $actor = $request->user()->name;

        $q = Notifikasi::where('status_konfirmasi', 'pending')
            ->whereIn('jerigen_id', $this->permittedJerigens()->select('id'));
        if ($kodeUnit) {
            $jerigen = $this->permittedJerigens()->where('kode_unit', $kodeUnit)->firstOrFail();
            $q->where('jerigen_id', $jerigen->id);
        }

        $count = $q->update([
            'status_konfirmasi' => 'confirmed',
            'dikonfirmasi_oleh' => "Telah dikonfirmasi massal oleh {$actor} (".now()->timezone('Asia/Jakarta')->format('H:i').' WIB)',
            'dikonfirmasi_pada' => now(),
        ]);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'updated' => $count]);
        }

        return redirect()->back()->with('pesan_sukses', "{$count} peringatan aktif telah ditandai selesai.");
    }
}
