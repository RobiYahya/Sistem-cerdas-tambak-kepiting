<?php

namespace App\Services;

use App\Models\Jerigen;
use App\Models\Notifikasi;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use OpenSSLAsymmetricKey;
use RuntimeException;
use Throwable;

class WebPushDelivery
{
    private const P256 = "\x30\x59\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x03\x42\x00";

    public function publicKey(): ?string
    {
        $key = $this->signingKey();

        return $key ? $this->base64Url($this->publicPoint($key)) : null;
    }

    public function supportsEndpoint(string $endpoint): bool
    {
        return preg_match('~\Ahttps://(?:fcm\.googleapis\.com/fcm/send/|updates\.push\.services\.mozilla\.com/wpush/v2/)[A-Za-z0-9_:\-.]{12,1800}\z~', $endpoint) === 1;
    }

    public function validKeys(string $p256dh, string $auth): bool
    {
        return strlen($this->decode($auth)) === 16 && $this->clientKey($this->decode($p256dh)) !== false;
    }

    public function register(int $userId, string $endpoint, string $p256dh, string $auth): void
    {
        $values = [
            'endpoint_hash' => hash('sha256', $endpoint),
            'user_id' => $userId,
            'subscription' => Crypt::encryptString(json_encode(compact('endpoint', 'p256dh', 'auth'), JSON_THROW_ON_ERROR)),
            'updated_at' => now(),
        ];
        DB::table('push_subscriptions')->upsert([$values], ['endpoint_hash'], ['user_id', 'subscription', 'updated_at']);
    }

    public function remove(int $userId, string $endpoint): void
    {
        DB::table('push_subscriptions')->where('user_id', $userId)->where('endpoint_hash', hash('sha256', $endpoint))->delete();
    }

    public function send(Jerigen $device, Notifikasi $alert): string
    {
        $key = $this->signingKey();
        $owner = $device->nelayan?->user_id;
        if (! $key || ! $owner) {
            return 'Web Push belum dikonfigurasi untuk penerima';
        }

        $sent = 0;
        $failed = 0;
        $subscriptions = DB::table('push_subscriptions')->where('user_id', $owner)->latest('updated_at')->limit(10)->get();
        foreach ($subscriptions as $row) {
            try {
                $subscription = json_decode(Crypt::decryptString($row->subscription), true, flags: JSON_THROW_ON_ERROR);
                $endpoint = $subscription['endpoint'];
                if (! $this->supportsEndpoint($endpoint)) {
                    continue;
                }

                $origin = 'https://'.parse_url($endpoint, PHP_URL_HOST);
                $payload = json_encode(['id' => (int) $alert->id, 'silent' => $alert->prioritas === 'rendah'], JSON_THROW_ON_ERROR);
                $response = Http::connectTimeout(2)->timeout(4)->withoutRedirecting()->withHeaders([
                    'Authorization' => $this->authorization($key, $origin),
                    'Content-Encoding' => 'aes128gcm',
                    'TTL' => '600',
                ])->withBody($this->encrypt($payload, $subscription['p256dh'], $subscription['auth']), 'application/octet-stream')
                    ->post($endpoint);

                if (in_array($response->status(), [404, 410], true)) {
                    DB::table('push_subscriptions')->where('endpoint_hash', $row->endpoint_hash)
                        ->where('subscription', $row->subscription)->delete();
                }
                if ($response->successful()) {
                    $sent++;

                    continue;
                }
                $failed++;
            } catch (Throwable $exception) {
                Log::warning('Pengiriman Web Push gagal.', ['type' => $exception::class]);
                $failed++;
            }
        }

        return "Web Push · antre {$sent} · gagal {$failed}";
    }

    private function signingKey(): ?OpenSSLAsymmetricKey
    {
        $file = (string) config('services.aquacrab.web_push_key_file');
        $subject = (string) config('services.aquacrab.web_push_subject');
        if ($file === '' || ! is_readable($file) || ! str_starts_with($subject, 'mailto:')) {
            return null;
        }
        $key = openssl_pkey_get_private('file://'.str_replace('\\', '/', $file));
        if ($key === false || (openssl_pkey_get_details($key)['ec']['curve_name'] ?? null) !== 'prime256v1') {
            return null;
        }

        return $key;
    }

    private function authorization(OpenSSLAsymmetricKey $key, string $origin): string
    {
        $header = $this->base64Url('{"typ":"JWT","alg":"ES256"}');
        $claims = $this->base64Url(json_encode([
            'aud' => $origin, 'exp' => now()->addHour()->timestamp, 'sub' => config('services.aquacrab.web_push_subject'),
        ], JSON_THROW_ON_ERROR));
        $token = "{$header}.{$claims}";
        if (! openssl_sign($token, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Gagal menandatangani token VAPID.');
        }

        // OpenSSL emits DER. ES256 JWT uses two fixed-width unsigned integers.
        $length = ord($signature[3]);
        $r = substr($signature, 4, $length);
        $s = substr($signature, 6 + $length, ord($signature[5 + $length]));
        $raw = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT).str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);

        return 'vapid t='.$token.'.'.$this->base64Url($raw).', k='.$this->base64Url($this->publicPoint($key));
    }

    private function encrypt(string $payload, string $p256dh, string $auth): string
    {
        $clientPoint = $this->decode($p256dh);
        $client = $this->clientKey($clientPoint);
        $keygen = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 2048];
        $configFile = config('services.aquacrab.web_push_openssl_config');
        if (filled($configFile)) {
            $keygen['config'] = $configFile;
        }
        $server = openssl_pkey_new($keygen);
        if ($client === false || $server === false) {
            throw new RuntimeException('Kunci Web Push tidak valid.');
        }
        $shared = openssl_pkey_derive($client, $server, 32);
        if ($shared === false) {
            throw new RuntimeException('ECDH Web Push gagal.');
        }
        $serverPoint = $this->publicPoint($server);
        $salt = random_bytes(16);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$clientPoint.$serverPoint, $this->decode($auth));
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $ciphertext = openssl_encrypt($payload."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($ciphertext === false) {
            throw new RuntimeException('Enkripsi Web Push gagal.');
        }

        return $salt.pack('N', 4096).chr(strlen($serverPoint)).$serverPoint.$ciphertext.$tag;
    }

    private function clientKey(string $point): OpenSSLAsymmetricKey|false
    {
        if (strlen($point) !== 65 || $point[0] !== "\x04") {
            return false;
        }

        return openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(self::P256.$point), 64, "\n").'-----END PUBLIC KEY-----');
    }

    private function publicPoint(OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($details['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['y'], 32, "\0", STR_PAD_LEFT);
    }

    private function decode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/'), true) ?: '';
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
