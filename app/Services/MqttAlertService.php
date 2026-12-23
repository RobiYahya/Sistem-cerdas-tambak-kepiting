<?php

namespace App\Services;

use App\Models\Jerigen;
use App\Models\MqttLog;
use App\Models\Notifikasi;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MqttAlertService
{
    public function __construct(private AquaCrabMqtt $mqtt) {}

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
        $mode = 'mock';
        $actuationAllowed = $subTopic !== 'actuator/cmd' || (
            config('services.aquacrab.six_sensor_enabled') &&
            ! config('services.aquacrab.prototype_enabled') &&
            config('services.aquacrab.mqtt_actuation_enabled') &&
            $jerigen?->sensor_profile === 'six_sensor' &&
            in_array($unitCode, config('services.aquacrab.commissioned_units', []), true) &&
            $this->mqtt->hasMutualTlsConfiguration()
        );
        $configurationAllowed = $subTopic !== 'config' || (
            $jerigen?->sensor_profile === 'six_sensor' && config('services.aquacrab.six_sensor_enabled')
            && $this->mqtt->hasMutualTlsConfiguration()
        );
        if ($direction === 'publish' && $actuationAllowed && $configurationAllowed && config('services.aquacrab.mqtt_publish_enabled')) {
            try {
                $this->mqtt->publish($topic, $payload, $qos);
                $mode = 'live';
            } catch (Throwable $exception) {
                $mode = 'failed';
                Log::warning('MQTT publish failed.', ['topic' => $topic, 'type' => $exception::class]);
            }
        }

        Log::info("[MQTT {$mode} QoS {$qos}] {$topic}");

        return MqttLog::create([
            'jerigen_id' => $jerigen?->id,
            'topic' => $topic,
            'direction' => $direction,
            'qos' => $qos,
            'payload' => $payload,
            'mode' => $mode,
        ]);
    }

    public function publishConfiguration(Jerigen $device): MqttLog
    {
        $device->refresh();
        $sets = array_map(fn (array $sensor): array => $sensor['sets'], FuzzyMamdaniService::defaultInputConfig());

        return $this->publishMqtt($device, 'config', [
            'schema_version' => 1,
            'fuzzy_config' => array_replace_recursive($sets, $device->fuzzy_config ?? []),
            'interval_akuisisi' => $device->interval_akuisisi,
            'interval_heartbeat' => $device->interval_heartbeat,
            'calibration' => $device->kalibrasi_config['two_point'] ?? [],
        ], 2);
    }

    /**
     * Routing otomatis kanal notifikasi sesuai Tabel Tingkat Prioritas & Kanal Notifikasi (Hal. 20 PDF).
     * - Rendah : Web Push (1x)
     * - Sedang : Web Push + Telegram Bot API (1x)
     * - Tinggi : Web Push + Telegram Bot API + WhatsApp Fonnte (diulang tiap 10 menit s/d dikonfirmasi)
     * - Kritis : WhatsApp Fonnte + Panggilan Bot (diulang tiap 10 menit s/d dikonfirmasi)
     */
    public function channelsForPriority(string $prioritas): array
    {
        return match (strtolower($prioritas)) {
            'kritis' => ['whatsapp', 'bot_call'],
            'tinggi' => ['push', 'telegram', 'whatsapp'],
            'sedang' => ['push', 'telegram'],
            default => ['push'],
        };
    }

    public function deliverySummaryForPriority(string $prioritas): string
    {
        return match (strtolower($prioritas)) {
            'kritis' => 'Target: WA & Panggilan Bot • Diulang tiap 10m sampai dikonfirmasi',
            'tinggi' => 'Target: WA, Telegram & Web Push • Diulang tiap 10m sampai dikonfirmasi',
            'sedang' => 'Target: 1x ke Telegram & Web Push',
            default => 'Hanya Web Push (tanpa WA/Telegram)',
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
        string $tipe = 'parameter',
    ): Notifikasi {
        $simulated = str_starts_with($tipe, 'simulation_');
        if ($simulated) {
            $judul = '[Simulasi] '.$judul;
        }
        $prioritas = strtolower($prioritas);
        $kanal = $this->channelsForPriority($prioritas);
        $infoPengiriman = $simulated ? 'Simulasi lokal' : $this->deliverySummaryForPriority($prioritas);

        // Anti-Spam Cooldown IoT: Cegah duplikasi badai notifikasi saat telemetri masuk tiap 5 menit
        if (! str_starts_with($tipe, 'test_')) {
            $cooldownMinutes = in_array($prioritas, ['kritis', 'tinggi'], true) ? 10 : 15;
            $existing = Notifikasi::where('jerigen_id', $jerigen->id)
                ->where('prioritas', $prioritas)
                ->where('tipe', $tipe)
                ->where('judul', $judul)
                ->where(function ($query) use ($cooldownMinutes): void {
                    $query->where('status_konfirmasi', 'pending')
                        ->orWhere('triggered_at', '>=', now()->subMinutes($cooldownMinutes));
                })
                ->orderByDesc('triggered_at')
                ->first();

            if ($existing) {
                $existing->update([
                    'nilai_pemicu' => $nilaiPemicu,
                    'pesan' => $pesan,
                ]);

                return $existing;
            }
        }

        $notif = Notifikasi::create([
            'jerigen_id' => $jerigen->id,
            'tipe' => $tipe,
            'prioritas' => $prioritas,
            'judul' => $judul,
            'nilai_pemicu' => $nilaiPemicu,
            'pesan' => $pesan,
            'kanal' => $kanal,
            'info_pengiriman' => $infoPengiriman,
            'status_konfirmasi' => in_array($prioritas, ['kritis', 'tinggi']) ? 'pending' : 'confirmed',
            'dikonfirmasi_oleh' => in_array($prioritas, ['kritis', 'tinggi']) ? null : 'Sistem Monitoring Otomatis',
            'dikonfirmasi_pada' => in_array($prioritas, ['kritis', 'tinggi']) ? null : now(),
            'triggered_at' => now(),
        ]);

        if (! $simulated && $this->isLiveDispatchEnabled()) {
            $results = $this->sendExternalMessages($jerigen, $notif);
            if (! empty($results)) {
                $notif->update([
                    'info_pengiriman' => $infoPengiriman.' · ['.implode(' | ', $results).']',
                ]);
            }
        } else {
            Log::info("[ALERT DISPATCHER MOCK] {$prioritas} -> ".implode(',', $kanal)." | {$judul}");
        }

        return $notif;
    }

    /**
     * Tabel prioritas halaman 20. Kritis berasal dari gangguan perangkat.
     */
    public function evaluateAndDispatchWaterAlert(
        Jerigen $jerigen,
        array $res,
        bool $simulated = false,
        array $readings = [],
        ?string $previousStatus = null,
        ?array $previousReadings = null,
    ): ?Notifikasi {
        if (! ($res['valid'] ?? false) || ! is_numeric($res['skor'] ?? null)) {
            return null;
        }

        $score = (float) $res['skor'];
        $scoreLabel = 'Skor SKA '.number_format($score, 1, ',', '.');
        $action = $res['aksi_ringkas'] ?? 'Belum ada ringkasan keputusan';
        if ($res['interlocks']['A13'] ?? false) {
            $action .= ' · Pengaman A13 mengunci masukan air karena risiko luapan';
        }
        $prefix = $simulated ? 'simulation_' : '';
        $hasA7 = in_array('A7', array_column($res['active_rules'] ?? [], 'id'), true);
        $salinityLock = ($res['interlocks']['A4'] ?? false) || ($res['interlocks']['A10'] ?? false);

        $highReasons = array_filter([
            $score < 30.0 ? 'SKA di bawah 30 (A14)' : null,
            $hasA7 ? 'DO rendah dua siklus berturut-turut (A7)' : null,
            $salinityLock ? 'Penguncian salinitas aktif (A4/A10)' : null,
        ]);
        if ($highReasons !== []) {
            return $this->dispatchAlert(
                $jerigen, 'tinggi', implode(' · ', $highReasons), $scoreLabel,
                "Keputusan otomatis: {$action}. Periksa kondisi wadah dan konfirmasi setelah ditangani.",
                $prefix.'water_high',
            );
        }

        $outside = $this->parametersOutsideOptimalRange($readings ?: ($res['crisp'] ?? []));
        if ($score < 55.0 || $outside !== []) {
            if ($previousReadings !== null && in_array($previousStatus, ['Kurang Baik', 'Baik', 'Sangat Baik'], true)
                && (($score < 55.0) === ($previousStatus === 'Kurang Baik'))
                && $outside === $this->parametersOutsideOptimalRange($previousReadings)) {
                return null;
            }
            $reason = $score < 55.0 ? $scoreLabel.' (di bawah 55)' : $scoreLabel;
            if ($outside !== []) {
                $reason .= ' · Di luar rentang optimal: '.implode(', ', $outside);
            }

            return $this->dispatchAlert(
                $jerigen, 'sedang', 'Kualitas air perlu dipantau', $reason,
                "Keputusan otomatis: {$action}.", $prefix.'water_medium',
            );
        }

        $status = $res['status'] ?? null;
        if ($previousStatus === 'Kurang Baik' && in_array($status, ['Baik', 'Sangat Baik'], true)) {
            return $this->dispatchAlert(
                $jerigen, 'rendah', 'Status kualitas air membaik', $scoreLabel,
                "Status berubah dari Kurang Baik menjadi {$status}.", $prefix.'water_recovery',
            );
        }

        return null;
    }

    private function parametersOutsideOptimalRange(array $readings): array
    {
        $specs = FuzzyMamdaniService::defaultInputConfig();
        $outside = [];
        foreach (FuzzyMamdaniService::optimalRanges() as $sensor => [$minimum, $maximum, $upperInclusive]) {
            $value = $readings[$sensor] ?? null;
            if (is_numeric($value) && ($value < $minimum || $value > $maximum || (! $upperInclusive && $value >= $maximum))) {
                $outside[] = $specs[$sensor]['short'];
            }
        }

        return $outside;
    }

    /**
     * Kirim ulang peringatan Tinggi / Kritis yang belum dikonfirmasi (interval eskalasi 10 menit — Hal. 20 PDF).
     */
    public function resendUnconfirmedAlert(Notifikasi $notif): array
    {
        $jerigen = $notif->jerigen;
        if (! $jerigen || str_starts_with($notif->tipe, 'simulation_') || ! $this->isLiveDispatchEnabled()) {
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
            default => '🔔',
        };
        $repeatTag = $isRepeat ? ' [PENGULANGAN 10 MENIT - BELUM DIKONFIRMASI]' : '';
        $skorLatest = $jerigen->latestSensorLog
            ? number_format((float) $jerigen->latestSensorLog->skor_fuzzy, 1, ',', '.').' ('.$jerigen->latestSensorLog->status_fuzzy.')'
            : '-';

        $plainText = "{$emoji} [AquaCrab {$prioUpper}]{$repeatTag}\n"
            ."Wadah: {$jerigen->nama} ({$jerigen->kode_unit})\n"
            ."Skor SKA: {$skorLatest}\n"
            ."Judul: {$notif->judul}\n"
            ."Pemicu: {$notif->nilai_pemicu}\n"
            ."Detail: {$notif->pesan}\n"
            .'Waktu: '.now()->format('d/m/Y H:i:s').' WIB';

        $htmlText = "<b>{$emoji} [AquaCrab {$prioUpper}]{$repeatTag}</b>\n"
            .'<b>Wadah:</b> '.e($jerigen->nama).' (<code>'.e($jerigen->kode_unit)."</code>)\n"
            .'<b>Skor SKA:</b> '.e($skorLatest)."\n"
            .'<b>Peristiwa:</b> '.e($notif->judul)."\n"
            .'<b>Pemicu:</b> <code>'.e($notif->nilai_pemicu)."</code>\n"
            .'<b>Tindakan:</b> '.e($notif->pesan)."\n"
            .'<i>Waktu: '.now()->format('d/m/Y H:i:s').' WIB</i>';

        if (in_array('push', $notif->kanal ?? [], true)) {
            $results[] = app(WebPushDelivery::class)->send($jerigen, $notif);
        }

        // 1. Telegram Bot API (Sedang, Tinggi, Kritis)
        if (in_array('telegram', $notif->kanal ?? [], true)) {
            $botToken = trim((string) config('services.aquacrab.telegram_bot_token', ''));
            $chatId = $this->resolveTelegramChatId($jerigen);

            if ($botToken !== '' && $chatId !== '') {
                try {
                    $resp = Http::timeout(8)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                        'chat_id' => $chatId,
                        'text' => $htmlText,
                        'parse_mode' => 'HTML',
                    ]);

                    if ($resp->successful() && $resp->json('ok') === true) {
                        $results[] = "Telegram OK ({$chatId})";
                    } else {
                        $desc = $resp->json('description') ?: ('HTTP '.$resp->status());
                        Log::warning("Telegram API error: {$desc}");
                        $results[] = "Telegram Gagal ({$desc})";
                    }
                } catch (Throwable $e) {
                    Log::warning('Telegram send failed.', ['type' => $e::class]);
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
                        'rpt' => 2,
                    ]);
                    $results[] = $callResp->successful() ? "Bot Call OK ({$callUser})" : 'Bot Call Gagal';
                } catch (Throwable $e) {
                    Log::warning('CallMeBot call failed.', ['type' => $e::class]);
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
                            'target' => $waTarget,
                            'message' => $plainText,
                        ]);

                    if ($waResp->successful() && $waResp->json('status') !== false) {
                        $results[] = "WA Fonnte OK ({$waTarget})";
                    } else {
                        $reason = $waResp->json('reason') ?: ('HTTP '.$waResp->status());
                        $results[] = "WA Gagal ({$reason})";
                    }
                } catch (Throwable $e) {
                    Log::warning('Fonnte WA send failed.', ['type' => $e::class]);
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
