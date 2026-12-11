<?php

namespace App\Services;

use App\Models\Jerigen;
use App\Models\MqttLog;
use App\Models\Notifikasi;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MqttAlertService
{
    public function isLiveDispatchEnabled(): bool
    {
        return (bool) config('services.aquacrab.dispatch_enabled', false);
    }

    public function hasTelegramCredentials(): bool
    {
        return filled(config('services.aquacrab.telegram_bot_token'))
            && filled(config('services.aquacrab.telegram_default_chat_id'));
    }

    public function hasFonnteCredentials(): bool
    {
        return filled(config('services.aquacrab.fonnte_token'));
    }

    /**
     * Antrekan / publikasikan muatan data sesuai Tabel Struktur Topik MQTT (Hal. 19 PDF).
     */
    public function publishMqtt(?Jerigen $jerigen, string $subTopic, array $payload, int $qos = 1, string $direction = 'publish'): MqttLog
    {
        $unitCode = $jerigen ? $jerigen->kode_unit : 'GLOBAL';
        $topic = "crab/{$unitCode}/{$subTopic}";
        $mode = ($this->isLiveDispatchEnabled() && ($this->hasTelegramCredentials() || $this->hasFonnteCredentials()))
            ? 'live'
            : 'mock';

        Log::info("[MQTT {$mode} QoS {$qos}] {$topic}", $payload);

        return MqttLog::create([
            'jerigen_id' => $jerigen?->id,
            'topic'      => $topic,
            'direction'  => $direction,
            'qos'        => $qos,
            'payload'    => $payload,
            'mode'       => $mode,
        ]);
    }

    /**
     * Routing otomatis kanal notifikasi sesuai Tabel Tingkat Prioritas & Kanal Notifikasi (Hal. 20 PDF).
     * - Rendah : Push In-App (1x)
     * - Sedang : Push In-App + Telegram Bot API (1x)
     * - Tinggi : Push In-App + Telegram Bot API + WhatsApp Fonnte (diulang tiap 10 menit s/d dikonfirmasi)
     * - Kritis : Push In-App + Telegram Bot API + WhatsApp Fonnte + Panggilan Bot (diulang tiap 10 menit s/d dikonfirmasi)
     */
    public function channelsForPriority(string $prioritas): array
    {
        return match (strtolower($prioritas)) {
            'kritis' => ['push', 'telegram', 'whatsapp', 'bot_call'],
            'tinggi' => ['push', 'telegram', 'whatsapp'],
            'sedang' => ['push', 'telegram'],
            default  => ['push'],
        };
    }

    public function deliverySummaryForPriority(string $prioritas): string
    {
        return match (strtolower($prioritas)) {
            'kritis' => 'Target: WA, Telegram & Panggilan Bot • Diulang tiap 10m sampai dikonfirmasi',
            'tinggi' => 'Target: WA & Telegram • Diulang tiap 10m sampai dikonfirmasi',
            'sedang' => 'Target: 1x ke Telegram & Push In-App',
            default  => 'Hanya Push In-App (tanpa WA/Telegram)',
        };
    }

    /**
     * Buat dan kirim notifikasi sesuai 4 tingkat prioritas PDF (Hal. 20).
     */
    public function dispatchAlert(
        Jerigen $jerigen,
        string $prioritas,
        string $judul,
        string $nilaiPemicu,
        string $pesan,
        string $tipe = 'parameter'
    ): Notifikasi {
        $prioritas = strtolower($prioritas);
        $kanal = $this->channelsForPriority($prioritas);
        $infoPengiriman = $this->deliverySummaryForPriority($prioritas);

        // Anti-Spam Cooldown IoT: Cegah duplikasi badai notifikasi saat telemetri masuk tiap 5 menit
        if (! str_starts_with($tipe, 'test_')) {
            $cooldownMinutes = in_array($prioritas, ['kritis', 'tinggi'], true) ? 10 : 15;
            $existing = Notifikasi::where('jerigen_id', $jerigen->id)
                ->where('prioritas', $prioritas)
                ->where('tipe', $tipe)
                ->where('judul', $judul)
                ->where('triggered_at', '>=', now()->subMinutes($cooldownMinutes))
                ->orderByDesc('triggered_at')
                ->first();

            if ($existing) {
                $existing->update([
                    'nilai_pemicu' => $nilaiPemicu,
                    'pesan'        => $pesan,
                ]);
                return $existing;
            }
        }

        $notif = Notifikasi::create([
            'jerigen_id'        => $jerigen->id,
            'tipe'              => $tipe,
            'prioritas'         => $prioritas,
            'judul'             => $judul,
            'nilai_pemicu'      => $nilaiPemicu,
            'pesan'             => $pesan,
            'kanal'             => $kanal,
            'info_pengiriman'   => $infoPengiriman,
            'status_konfirmasi' => in_array($prioritas, ['kritis', 'tinggi']) ? 'pending' : 'confirmed',
            'dikonfirmasi_oleh' => in_array($prioritas, ['kritis', 'tinggi']) ? null : 'Sistem Monitoring Otomatis',
            'dikonfirmasi_pada' => in_array($prioritas, ['kritis', 'tinggi']) ? null : now(),
            'triggered_at'      => now(),
        ]);

        // Publikasikan ke topik MQTT crab/{unit}/alert (QoS 2)
        $this->publishMqtt($jerigen, 'alert', [
            'tipe'         => $tipe,
            'prioritas'    => $prioritas,
            'pesan'        => $pesan,
            'nilai_pemicu' => $nilaiPemicu,
            'kanal'        => $kanal,
            'ts'           => now()->toIso8601String(),
        ], 2);

        if ($this->isLiveDispatchEnabled()) {
            $results = $this->sendExternalMessages($jerigen, $notif);
            if (! empty($results)) {
                $notif->update([
                    'info_pengiriman' => $infoPengiriman . ' · [' . implode(' | ', $results) . ']',
                ]);
            }
        } else {
            Log::info("[ALERT DISPATCHER MOCK] {$prioritas} -> " . implode(',', $kanal) . " | {$judul}");
        }

        return $notif;
    }

    /**
     * Evaluasi otomatis 4 Tingkat Prioritas Notifikasi dari hasil Fuzzy Mamdani (Tabel 5.2 PDF Hal. 20).
     */
    public function evaluateAndDispatchWaterAlert(Jerigen $jerigen, array $res): ?Notifikasi
    {
        $skor = (float) ($res['skor'] ?? 78.0);
        $skorFmt = number_format($skor, 1, ',', '.');
        $aksi = $res['aksi_ringkas'] ?? 'Standby';
        $interlocks = $res['interlocks'] ?? [];
        $hasA7 = ($res['actuators']['aerator']['rule'] ?? '') === 'A7';

        // 1. KRITIS: SKA = Buruk (< 30, Aturan A14) -> Push + Telegram + WA + Bot Call (ulang 10m)
        if ($skor < 30.0) {
            return $this->dispatchAlert(
                $jerigen,
                'kritis',
                'Status Kualitas Air BURUK — Darurat Bioreaktor (Aturan A14)',
                "Skor SKA z* = {$skorFmt} • {$aksi}",
                "Kualitas air berada pada zona kritis (< 30). Sistem mengaktifkan aerasi & sirkulasi darurat ({$aksi}). Segera periksa kondisi kepiting Scylla serrata!",
                'water_critical'
            );
        }

        // 2. TINGGI: Hipoksia beruntun 2 siklus (A7) atau Penguncian Keamanan Salinitas/Luapan (A10 / A13)
        if ($hasA7 || ! empty($interlocks['A10']) || ! empty($interlocks['A13'])) {
            $reason = $hasA7
                ? 'Hipoksia DO rendah terdeteksi 2 siklus berturut-turut (Aturan A7)'
                : (! empty($interlocks['A13'])
                    ? 'Risiko luapan air > 90%, katup air tawar dikunci (Aturan A13)'
                    : 'Salinitas rendah, katup air tawar dikunci — butuh tambah air laut pekat manual (Aturan A10)');

            return $this->dispatchAlert(
                $jerigen,
                'tinggi',
                'Peringatan Tinggi — Intervensi / Pengaman Aktif',
                "Skor SKA z* = {$skorFmt} • {$aksi}",
                "{$reason}. Aksi sistem saat ini: {$aksi}.",
                'safety_high'
            );
        }

        // 3. SEDANG: SKA Kurang Baik (30 - 54.9) -> Push + Telegram (1x)
        if ($skor < 55.0) {
            return $this->dispatchAlert(
                $jerigen,
                'sedang',
                'Kualitas Air Kurang Baik — Koreksi Otomatis Berjalan',
                "Skor SKA z* = {$skorFmt}",
                "Mesin inferensi menjalankan aksi korektif otomatis: {$aksi}.",
                'water_medium'
            );
        }

        return null;
    }

    /**
     * Kirim ulang peringatan Tinggi / Kritis yang belum dikonfirmasi (interval eskalasi 10 menit — Hal. 20 PDF).
     */
    public function resendUnconfirmedAlert(Notifikasi $notif): array
    {
        $jerigen = $notif->jerigen;
        if (! $jerigen || ! $this->isLiveDispatchEnabled()) {
            return ['MOCK: pengulangan 10m dicatat'];
        }

        return $this->sendExternalMessages($jerigen, $notif, true);
    }

    /**
     * Eksekusi HTTP ke Telegram Bot API, CallMeBot (khusus Kritis), dan Fonnte WhatsApp Gateway.
     */
    public function sendExternalMessages(Jerigen $jerigen, Notifikasi $notif, bool $isRepeat = false): array
    {
        $results = [];
        $prioUpper = strtoupper($notif->prioritas);
        $emoji = match ($notif->prioritas) {
            'kritis' => '🚨',
            'tinggi' => '⚠️',
            'sedang' => 'ℹ️',
            default  => '🔔',
        };
        $repeatTag = $isRepeat ? ' [PENGULANGAN 10 MENIT - BELUM DIKONFIRMASI]' : '';
        $skorLatest = $jerigen->latestSensorLog
            ? number_format((float) $jerigen->latestSensorLog->skor_fuzzy, 1, ',', '.') . ' (' . $jerigen->latestSensorLog->status_fuzzy . ')'
            : '-';

        $plainText = "{$emoji} [AquaCrab {$prioUpper}]{$repeatTag}\n"
            . "Wadah: {$jerigen->nama} ({$jerigen->kode_unit})\n"
            . "Skor SKA: {$skorLatest}\n"
            . "Judul: {$notif->judul}\n"
            . "Pemicu: {$notif->nilai_pemicu}\n"
            . "Detail: {$notif->pesan}\n"
            . "Waktu: " . now()->format('d/m/Y H:i:s') . " WIB";

        $htmlText = "<b>{$emoji} [AquaCrab {$prioUpper}]{$repeatTag}</b>\n"
            . "<b>Wadah:</b> " . e($jerigen->nama) . " (<code>" . e($jerigen->kode_unit) . "</code>)\n"
            . "<b>Skor SKA:</b> " . e($skorLatest) . "\n"
            . "<b>Peristiwa:</b> " . e($notif->judul) . "\n"
            . "<b>Pemicu:</b> <code>" . e($notif->nilai_pemicu) . "</code>\n"
            . "<b>Tindakan:</b> " . e($notif->pesan) . "\n"
            . "<i>Waktu: " . now()->format('d/m/Y H:i:s') . " WIB</i>";

        // 1. Telegram Bot API (Sedang, Tinggi, Kritis)
        if (in_array('telegram', $notif->kanal ?? [], true)) {
            $botToken = trim((string) config('services.aquacrab.telegram_bot_token', ''));
            $chatId = $this->resolveTelegramChatId($jerigen);

            if ($botToken !== '' && $chatId !== '') {
                try {
                    $resp = Http::timeout(8)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                        'chat_id'    => $chatId,
                        'text'       => $htmlText,
                        'parse_mode' => 'HTML',
                    ]);

                    if ($resp->successful() && $resp->json('ok') === true) {
                        $results[] = "Telegram OK ({$chatId})";
                    } else {
                        $desc = $resp->json('description') ?: ('HTTP ' . $resp->status());
                        Log::warning("Telegram API error: {$desc}");
                        $results[] = "Telegram Gagal ({$desc})";
                    }
                } catch (\Throwable $e) {
                    Log::warning('Telegram send failed: ' . str_replace($botToken, '***', $e->getMessage()));
                    $results[] = 'Telegram Error Koneksi';
                }
            } else {
                $results[] = 'Telegram Mock (Token/Chat ID kosong)';
            }
        }

        // 2. CallMeBot Telegram Voice Call (Khusus Prioritas KRITIS — Hal. 20 PDF)
        if (in_array('bot_call', $notif->kanal ?? [], true)) {
            $callUser = trim((string) config('services.aquacrab.callmebot_user', ''));
            if ($callUser !== '') {
                try {
                    $voiceMsg = "Peringatan kritis AquaCrab pada {$jerigen->nama}. {$notif->judul}. Segera periksa wadah budidaya.";
                    $callResp = Http::timeout(8)->get('https://api.callmebot.com/start.php', [
                        'user' => $callUser,
                        'text' => $voiceMsg,
                        'lang' => 'id-ID-Standard-A',
                        'rpt'  => 2,
                    ]);
                    $results[] = $callResp->successful() ? "Bot Call OK ({$callUser})" : 'Bot Call Gagal';
                } catch (\Throwable $e) {
                    Log::warning('CallMeBot call failed: ' . $e->getMessage());
                    $results[] = 'Bot Call Error';
                }
            }
        }

        // 3. WhatsApp Gateway Fonnte (Tinggi & Kritis)
        if (in_array('whatsapp', $notif->kanal ?? [], true)) {
            $fonnteToken = trim((string) config('services.aquacrab.fonnte_token', ''));
            $waTarget = $this->resolveWhatsAppTarget($jerigen);

            if ($fonnteToken !== '' && $waTarget !== '') {
                try {
                    $waResp = Http::withHeaders(['Authorization' => $fonnteToken])
                        ->timeout(8)
                        ->post('https://api.fonnte.com/send', [
                            'target'  => $waTarget,
                            'message' => $plainText,
                        ]);

                    if ($waResp->successful() && $waResp->json('status') !== false) {
                        $results[] = "WA Fonnte OK ({$waTarget})";
                    } else {
                        $reason = $waResp->json('reason') ?: ('HTTP ' . $waResp->status());
                        $results[] = "WA Gagal ({$reason})";
                    }
                } catch (\Throwable $e) {
                    Log::warning('Fonnte WA send failed: ' . $e->getMessage());
                    $results[] = 'WA Error Koneksi';
                }
            } else {
                $results[] = 'WA Mock (FONNTE_TOKEN kosong)';
            }
        }

        return $results;
    }

    protected function resolveTelegramChatId(Jerigen $jerigen): string
    {
        $envDefault = trim((string) config('services.aquacrab.telegram_default_chat_id', ''));
        if ($envDefault !== '') {
            return $envDefault;
        }

        $nelayanChat = trim((string) ($jerigen->nelayan?->telegram_chat_id ?? ''));
        // Abaikan chat_id dummy bawaan seeder agar tidak memicu "chat not found"
        if (in_array($nelayanChat, ['100992831', '100992832'], true)) {
            return '';
        }

        return $nelayanChat;
    }

    protected function resolveWhatsAppTarget(Jerigen $jerigen): string
    {
        $envDefault = trim((string) config('services.aquacrab.fonnte_default_target', ''));
        if ($envDefault !== '') {
            return $envDefault;
        }

        $nelayanHp = trim((string) ($jerigen->nelayan?->no_hp ?? ''));
        if (in_array($nelayanHp, ['6281277001122', '6281364009988'], true)) {
            return '';
        }

        return $nelayanHp;
    }
}
