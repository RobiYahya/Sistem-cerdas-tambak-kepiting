<?php

namespace Tests\Feature;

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
        $response->assertSee('Masuk sebagai admin atau operator');
    }

    public function test_empty_database_shows_empty_bioreaktor_state_after_login(): void
    {
        $response = $this->withSession([
            'is_logged_in' => true,
            'user_role'    => 'teknisi',
        ])->get('/');

        $response->assertStatus(200);
        $response->assertSee('Belum ada perangkat bioreaktor kepiting');
        $response->assertSee('Tambahkan perangkat pertama');
    }

    public function test_login_submit_creates_session_and_redirects_to_dashboard(): void
    {
        $response = $this->post('/login', ['username' => 'teknisi', 'password' => 'aquacrab2026']);

        $response->assertRedirect('/');
        $response->assertSessionHas('is_logged_in', true);
        $response->assertSessionHas('user_role', 'teknisi');
    }

    public function test_riwayat_sensor_export_csv_streams_correctly(): void
    {
        $this->seed(DatabaseSeeder::class);

        $response = $this->withSession([
            'is_logged_in' => true,
            'user_role'    => 'teknisi',
        ])->get('/riwayat-sensor/export-csv?device=AQ-BOX-A1');

        $response->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
    }
}
