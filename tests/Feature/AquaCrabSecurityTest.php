<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AquaCrabSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_mutate_devices_or_change_demo_role(): void
    {
        $this->postJson('/perangkat/AQ-BOX-A1/selesaikan')->assertUnauthorized();
        $this->postJson('/perangkat/AQ-BOX-A1/batalkan')->assertUnauthorized();
        $this->get('/switch-role')->assertNotFound();
    }

    public function test_acknowledging_a_notification_preserves_the_first_operator(): void
    {
        $this->seed(DatabaseSeeder::class);
        $notification = Notifikasi::where('status_konfirmasi', 'pending')->firstOrFail();
        $first = User::factory()->create();
        $second = User::factory()->create();
        config(['services.aquacrab.technician_emails' => [$first->email, $second->email]]);
        $url = route('notifikasi-wadah.confirm', $notification->id);

        $this->actingAs($first)->postJson($url)->assertOk();
        $original = $notification->fresh();
        $this->assertStringContainsString($first->name, $original->dikonfirmasi_oleh);

        $this->travel(1)->minutes();
        $this->actingAs($second)->postJson($url)->assertOk()->assertJsonPath('note', $original->dikonfirmasi_oleh);
        $this->assertTrue($original->dikonfirmasi_pada->equalTo($notification->fresh()->dikonfirmasi_pada));
    }

    public function test_pwa_launch_resumes_after_login(): void
    {
        $user = User::factory()->create(['password' => 'test-account-password']);
        config(['services.aquacrab.technician_emails' => [$user->email]]);

        $this->get('/mobile-app')->assertOk()->assertSee('Instal AquaCrab');
        $this->get('/mobile-app?standalone=1&device=AQ-CRAB-1')
            ->assertRedirect(route('dashboard', ['device' => 'AQ-CRAB-1', 'source' => 'pwa']));
        $this->get('/mobile-app?standalone=1')->assertRedirect('/perangkat?source=pwa');
        $this->get('/perangkat?source=pwa')->assertRedirect('/login');
        $this->post('/login', ['username' => $user->email, 'password' => 'test-account-password'])
            ->assertRedirect()
            ->assertRedirect('/perangkat?source=pwa');
    }

    public function test_install_guide_only_offers_an_external_https_production_url(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['app.url' => 'https://192.168.1.2']);
        $this->get('/mobile-app')->assertOk()->assertDontSee('https://192.168.1.2');

        config(['app.url' => 'https://monitor.aquacrab.id']);
        $this->get('/mobile-app')->assertOk()->assertSee('href="https://monitor.aquacrab.id/"', false);
    }

    public function test_production_login_requires_valid_assigned_account(): void
    {
        $user = User::factory()->create(['password' => 'test-account-password']);
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['services.aquacrab.technician_emails' => [$user->email]]);
        $token = str()->random(40);
        $this->withSession(['_token' => $token]);

        $this->post('/login', ['username' => $user->email, 'password' => 'wrong', '_token' => $token])
            ->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->post('/login', ['username' => $user->email, 'password' => 'test-account-password', '_token' => $token])
            ->assertRedirect('/perangkat');
        $this->assertAuthenticatedAs($user);
        $this->get('/profil')->assertOk()->assertSee($user->email);
        $this->get('/switch-role')->assertNotFound();
    }
}
