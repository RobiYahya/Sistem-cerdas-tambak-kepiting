<?php

namespace Tests\Feature;

use App\Models\Jerigen;
use App\Models\Nelayan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_technicians_can_search_linked_owners_in_groups_of_three(): void
    {
        $technician = User::factory()->create();
        config(['services.aquacrab.technician_emails' => [$technician->email]]);
        Nelayan::create(['nama' => 'Akun tanpa pengguna']);
        foreach (range(1, 7) as $i) {
            $owner = Nelayan::create(['nama' => 'Nelayan '.$i, 'user_id' => User::factory()->create()->id]);
        }

        $this->getJson('/perangkat/pemilik')->assertUnauthorized();
        $this->actingAs($owner->user)->getJson('/perangkat/pemilik')->assertForbidden();
        $this->actingAs($technician)->getJson('/perangkat/pemilik')
            ->assertOk()->assertJsonCount(3, 'items')->assertJsonPath('last', 3)
            ->assertJsonPath('items.0.nama', 'Nelayan 1')->assertJsonMissingPath('items.0.user_id');
        $this->getJson('/perangkat/pemilik?owner_page=2')->assertOk()
            ->assertJsonCount(3, 'items')->assertJsonPath('items.0.nama', 'Nelayan 4');
        $this->getJson('/perangkat/pemilik?q=yan%207')->assertOk()
            ->assertExactJson(['items' => [['id' => $owner->id, 'nama' => $owner->nama]], 'page' => 1, 'last' => 1]);
        $this->post('/perangkat/tambah', [
            'nama' => 'Tambak contoh', 'lokasi' => 'Rak barat',
            'installed_sensors' => ['suhu'], 'owner_id' => $owner->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('jerigen', ['nama' => 'Tambak contoh', 'nelayan_id' => $owner->id]);
    }

    public function test_notification_search_and_panel_apply_permissions_before_pagination(): void
    {
        $this->seed(DatabaseSeeder::class);
        $unit = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $other = Jerigen::where('nelayan_id', '!=', $unit->nelayan_id)->firstOrFail();
        $sample = $unit->notifikasis()->firstOrFail();
        foreach (range(1, 10) as $i) {
            $sample->replicate()->fill([
                'judul' => 'Pemeriksaan '.$i, 'prioritas' => 'tinggi', 'triggered_at' => now(),
            ])->save();
        }
        $sample->replicate()->fill([
            'judul' => 'Pemeriksaan privat', 'jerigen_id' => $other->id, 'prioritas' => 'tinggi',
            'triggered_at' => now(),
        ])->save();
        $this->actingAs($unit->nelayan->user)
            ->get('/notifikasi-wadah?device=AQ-BOX-A1&priority=tinggi&q=Pemeriksaan&page=2')
            ->assertOk()->assertViewHas('notifikasiList', fn ($list) => $list->total() === 10 && $list->count() === 4)
            ->assertSee('Pemeriksaan 1<', false)->assertDontSee('Pemeriksaan privat')
            ->assertSee('priority=tinggi')->assertSee('q=Pemeriksaan');
        $this->get('/notifikasi-wadah/panel?priority=tinggi')->assertOk()
            ->assertViewHas('drawerNotifs', fn ($list) => $list->count() === 8)
            ->assertDontSee('Pemeriksaan privat');
        $this->get('/notifikasi-wadah/panel?priority=tinggi&page=2')->assertOk()
            ->assertSee('Pemeriksaan')->assertDontSee('Pemeriksaan privat');
    }

    public function test_event_pages_include_older_entries_beyond_the_chart_marker_limit(): void
    {
        $this->seed(DatabaseSeeder::class);
        $unit = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $entry = $unit->kontrolLogs()->firstOrFail();
        $time = now()->subMinutes(5);
        foreach (range(1, 101) as $i) {
            $entry->replicate()->fill([
                'executed_at' => $time, 'outcome' => 'applied', 'aktuator' => 'aerator', 'aksi' => 'Aksi '.$i,
            ])->save();
        }

        $this->actingAs($unit->nelayan->user)
            ->get('/riwayat-sensor?device=AQ-BOX-A1&range=24h&events_page=21')
            ->assertOk()->assertViewHas('chartEvents', fn ($events) => $events->total() === 101 && $events->count() === 1)
            ->assertViewHas('chartData', fn ($data) => count($data['events']) === 100)
            ->assertSee('Aksi 1<', false);
    }

    public function test_sensor_and_actuator_pages_keep_the_selected_device_and_wib_date_range(): void
    {
        $this->seed(DatabaseSeeder::class);
        $unit = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $entry = $unit->kontrolLogs()->firstOrFail();
        foreach (range(1, 11) as $i) {
            $entry->replicate()->fill(['executed_at' => '2026-11-29 17:01:00'])->save();
        }
        $entry->replicate()->fill(['executed_at' => '2026-11-29 16:59:00'])->save();

        $url = '/riwayat-sensor?device=AQ-BOX-A1&start_date=2026-11-30&end_date=2026-11-30&page=2';
        $this->actingAs($unit->nelayan->user)->get($url)->assertOk()
            ->assertViewHas('sensorLogs', fn ($list) => $list->currentPage() === 2 && $list->count() > 0)
            ->assertSee('Halaman riwayat');
        $this->get($url.'&tab=aktuator')->assertOk()
            ->assertViewHas('kontrolLogs', fn ($list) => $list->total() === 12 && $list->count() === 2)
            ->assertSee('tab=aktuator')->assertSee('start_date=2026-11-30');
    }
}
