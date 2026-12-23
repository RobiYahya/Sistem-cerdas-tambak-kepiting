<?php

namespace Tests\Feature;

use App\Models\Nelayan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_local_seeding_adds_the_two_accounts_without_overwriting_passwords(): void
    {
        $password = fake()->password(16, 20);
        config([
            'services.aquacrab.technician_emails' => ['teknisi@gmail.com'],
            'services.aquacrab.local_seed_password' => $password,
        ]);
        $this->app->detectEnvironment(fn () => 'production');
        app(DatabaseSeeder::class)->run();
        $this->assertDatabaseCount('users', 0);

        $this->app->detectEnvironment(fn () => 'local');
        app(DatabaseSeeder::class)->run();
        $tech = User::where('email', 'teknisi@gmail.com')->firstOrFail();
        $owner = User::where('email', 'penambak@gmail.com')->firstOrFail();
        $this->assertSame('teknisi', $tech->aquaCrabRole());
        $this->assertSame('nelayan', $owner->aquaCrabRole());
        $this->assertTrue(Hash::check($password, $tech->password));
        $this->assertTrue(Hash::check($password, $owner->password));
        $this->assertSame($owner->id, Nelayan::sole()->user_id);
        $tech->update(['password' => $password.'changed']);
        app(DatabaseSeeder::class)->run();
        $this->assertTrue(Hash::check($password.'changed', $tech->fresh()->password));
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('nelayan', 1);
        $this->assertDatabaseCount('jerigen', 0);
    }

    public function test_login_persists_for_seven_days_and_ignores_old_remember_checkbox(): void
    {
        $this->assertSame(10080, config('session.lifetime'));
        $this->assertFalse(config('session.expire_on_close'));
        $user = User::factory()->create(['password' => 'test-password']);
        config(['services.aquacrab.technician_emails' => [$user->email]]);
        $this->get('/login')->assertOk()->assertDontSee('Ingat saya');
        $response = $this->post('/login', [
            'username' => $user->email, 'password' => 'test-password', 'remember' => 'on',
        ]);
        $response->assertRedirect('/perangkat')->assertCookieMissing(Auth::guard()->getRecallerName());
        $cookie = $response->getCookie(config('session.cookie'));
        $this->assertEqualsWithDelta(604800, $cookie->getExpiresTime() - now()->timestamp, 3);
        $this->assertTrue($cookie->isHttpOnly());

        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), $cookie->getValue())
            ->get('/perangkat?source=pwa')->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_legacy_cookie_is_discarded_without_reopening_a_session(): void
    {
        $cookie = Auth::guard()->getRecallerName();
        $this->withCookie($cookie, 'legacy-cookie')->get('/perangkat')
            ->assertRedirect('/login')->assertCookieExpired($cookie);
        $this->assertGuest();
    }

    public function test_activity_extends_login_but_background_telemetry_does_not(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        config(['services.aquacrab.technician_emails' => [$user->email]]);
        $this->actingAs($user)->get('/perangkat')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->travel(6)->days();
        $this->get('/perangkat?source=pwa')->assertOk();
        $lastVisit = now()->timestamp;
        $this->travel(6)->days();
        $this->getJson('/mqtt-test')->assertSessionHas('last_user_activity', $lastVisit);
        $this->travel(1)->day();
        $this->getJson('/sesi')->assertUnauthorized();
        $this->assertGuest();
        $this->get('/perangkat')->assertRedirect('/login');
    }

    public function test_resuming_a_page_verifies_the_current_session(): void
    {
        $user = User::factory()->create();
        config(['services.aquacrab.technician_emails' => [$user->email]]);
        $this->actingAs($user)->get('/profil')->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->getJson('/sesi', ['X-CSRF-TOKEN' => session()->token()])->assertNoContent();
        $this->getJson('/sesi', ['X-CSRF-TOKEN' => 'old-session'])->assertStatus(409);
    }
}
