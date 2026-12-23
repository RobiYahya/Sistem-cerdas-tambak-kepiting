<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_readiness_checks_the_migrated_application_database(): void
    {
        config(['services.aquacrab.prototype_enabled' => false]);

        $this->getJson('/ready')
            ->assertOk()
            ->assertExactJson(['ready' => true])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_readiness_fails_without_exposing_an_unavailable_application_database(): void
    {
        $connection = config('database.default');
        config(['database.default' => 'missing_connection']);

        try {
            $this->getJson('/ready')
                ->assertStatus(503)
                ->assertExactJson(['ready' => false]);
        } finally {
            config(['database.default' => $connection]);
        }
    }

    public function test_legacy_technical_accounts_use_the_technician_role(): void
    {
        $email = fake()->safeEmail();
        $password = fake()->password(24, 32);
        $technician = User::factory()->create(compact('email', 'password'));
        $previous = $_ENV['AQUACRAB_ADMIN_EMAILS'] ?? null;
        try {
            $_ENV['AQUACRAB_ADMIN_EMAILS'] = $email;
            $services = require config_path('services.php');
            config(['services.aquacrab.technician_emails' => $services['aquacrab']['technician_emails']]);
        } finally {
            if ($previous === null) {
                unset($_ENV['AQUACRAB_ADMIN_EMAILS']);
            } else {
                $_ENV['AQUACRAB_ADMIN_EMAILS'] = $previous;
            }
        }
        $this->assertSame('teknisi', $technician->aquaCrabRole());
        $this->assertDatabaseMissing('nelayan', ['user_id' => $technician->id]);
        $this->post('/login', ['username' => $email, 'password' => $password])->assertRedirect('/perangkat');
        $this->get('/pengaturan')->assertRedirect('/perangkat');
        $this->get('/profil')->assertOk()->assertSee('Teknisi');
    }

    public function test_operator_can_enroll_a_cultivation_owner(): void
    {
        $password = fake()->password(24, 32);
        $email = fake()->safeEmail();
        config(['services.aquacrab.technician_emails' => []]);

        $this->artisan('aquacrab:account', ['email' => $email, '--name' => 'Pemilik Wadah'])
            ->expectsQuestion('Kata sandi baru (minimal 16 karakter)', $password)
            ->expectsQuestion('Ulangi kata sandi', $password)
            ->assertSuccessful();

        $user = User::where('email', $email)->firstOrFail();
        $this->assertSame('nelayan', $user->aquaCrabRole());
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertDatabaseHas('nelayan', ['user_id' => $user->id]);
    }

    public function test_operator_can_enroll_a_configured_technician(): void
    {
        $password = fake()->password(24, 32);
        $email = fake()->safeEmail();
        config(['services.aquacrab.technician_emails' => [$email]]);

        $this->artisan('aquacrab:account', ['email' => $email, '--name' => 'Teknisi'])
            ->expectsQuestion('Kata sandi baru (minimal 16 karakter)', $password)
            ->expectsQuestion('Ulangi kata sandi', $password)
            ->assertSuccessful();

        $user = User::where('email', $email)->firstOrFail();
        $this->assertSame('teknisi', $user->aquaCrabRole());
        $this->assertDatabaseMissing('nelayan', ['user_id' => $user->id]);
    }

    public function test_operator_cannot_enroll_a_legacy_demo_account(): void
    {
        $this->artisan('aquacrab:account', ['email' => 'budi.santoso@aquacrab.io', '--name' => 'Akun Lama'])
            ->assertFailed();
    }
}
