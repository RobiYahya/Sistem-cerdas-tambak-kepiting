<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_page_loads_successfully(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('Login');
        $response->assertSee('Masuk dengan akun AquaCrab Anda');
    }

    public function test_empty_database_shows_empty_bioreaktor_state_after_login(): void
    {
        $user = User::factory()->create();
        config(['services.aquacrab.technician_emails' => [$user->email]]);
        $response = $this->actingAs($user)->get('/perangkat');

        $response->assertStatus(200);
        $response->assertSee('Perangkat Saya');
        $response->assertSee('Belum ada perangkat');
        $response->assertSeeInOrder(['Hubungkan ESP32 lewat MQTT', 'Tambah Perangkat Baru']);
        $response->assertDontSee('Sambungkan USB')->assertDontSee('usb-monitor');
        $response->assertDontSee('Dashboard');
    }

    public function test_login_submit_creates_session_and_redirects_to_device_list(): void
    {
        $user = User::factory()->create(['password' => 'device-test-password']);
        config(['services.aquacrab.technician_emails' => [$user->email]]);

        $this->post('/login', ['username' => 'teknisi', 'password' => 'invalid'])
            ->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->post('/login', ['username' => $user->email, 'password' => 'device-test-password'])
            ->assertRedirect('/perangkat');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_riwayat_sensor_export_csv_streams_correctly(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'budi.santoso@aquacrab.io')->firstOrFail();
        config(['services.aquacrab.technician_emails' => [$user->email]]);
        $response = $this->actingAs($user)->get('/riwayat-sensor/export-csv?device=AQ-BOX-A1');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
    }
}
