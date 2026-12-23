<?php

namespace Tests\Feature;

use App\Models\Jerigen;
use App\Models\User;
use App\Services\MqttAlertService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebPushDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_push_is_authenticated_scoped_and_encrypted_for_the_subscriber(): void
    {
        $this->seed(DatabaseSeeder::class);
        $opensslConfig = tempnam(sys_get_temp_dir(), 'aq-openssl-test-');
        file_put_contents($opensslConfig, "[req]\ndistinguished_name=req_dn\n[req_dn]\n");
        $options = [
            'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1',
            'private_key_bits' => 2048, 'config' => $opensslConfig,
        ];
        $keyFile = tempnam(sys_get_temp_dir(), 'aq-vapid-test-');
        $signer = openssl_pkey_new($options);
        $client = openssl_pkey_new($options);
        $this->assertTrue(openssl_pkey_export_to_file($signer, $keyFile, null, $options));
        $details = openssl_pkey_get_details($client)['ec'];
        $point = "\x04".str_pad($details['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['y'], 32, "\0", STR_PAD_LEFT);
        $b64 = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $auth = random_bytes(16);

        try {
            config([
                'services.aquacrab.web_push_key_file' => $keyFile,
                'services.aquacrab.web_push_openssl_config' => $opensslConfig,
                'services.aquacrab.web_push_subject' => 'mailto:push@example.test',
                'services.aquacrab.dispatch_enabled' => true,
            ]);
            Http::preventStrayRequests();
            $endpoint = 'https://fcm.googleapis.com/fcm/send/test-aquacrab-web-push';
            Http::fake([$endpoint => Http::response('', 201)]);
            $subscription = ['endpoint' => $endpoint, 'keys' => ['p256dh' => $b64($point), 'auth' => $b64($auth)]];
            $route = '/notifikasi-wadah/web-push';
            $this->postJson($route, $subscription)->assertUnauthorized();
            $user = User::where('email', 'robi.petambak@aquacrab.io')->firstOrFail();
            $this->actingAs($user)->postJson($route, ['endpoint' => 'https://localhost/'] + $subscription)->assertUnprocessable();
            $this->postJson($route, $subscription)->assertNoContent();
            $this->assertDatabaseHas('push_subscriptions', ['user_id' => $user->id, 'endpoint_hash' => hash('sha256', $endpoint)]);
            $this->assertStringNotContainsString($endpoint, DB::table('push_subscriptions')->value('subscription'));

            $device = Jerigen::whereHas('nelayan', fn ($owner) => $owner->where('user_id', $user->id))->firstOrFail();
            $alert = app(MqttAlertService::class)->dispatchAlert($device, 'rendah', 'Uji pemulihan', 'SKA', 'Uji', 'test_web_push');
            Http::assertSentCount(1);
            [$request] = Http::recorded()->first();
            $this->assertSame($endpoint, $request->url());
            $this->assertTrue($request->hasHeader('Content-Encoding', 'aes128gcm'));
            $this->assertMatchesRegularExpression('/^vapid t=[a-zA-Z0-9_.-]+, k=[a-zA-Z0-9_-]{87}$/', $request->header('Authorization')[0]);

            $encoded = $request->body();
            $salt = substr($encoded, 0, 16);
            $this->assertSame(65, ord($encoded[20]));
            $serverPoint = substr($encoded, 21, 65);
            $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$serverPoint;
            $server = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki)).'-----END PUBLIC KEY-----');
            $shared = openssl_pkey_derive($server, $client, 32);
            $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$point.$serverPoint, $auth);
            $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
            $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
            $cleartext = openssl_decrypt(substr($encoded, 86, -16), 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, substr($encoded, -16));
            $this->assertSame(json_encode(['id' => $alert->id, 'silent' => true])."\x02", $cleartext);

            $this->deleteJson($route, ['endpoint' => $endpoint])->assertNoContent();
            $this->assertDatabaseCount('push_subscriptions', 0);
        } finally {
            unlink($keyFile);
            unlink($opensslConfig);
        }
    }
}
