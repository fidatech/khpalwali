<?php

namespace Tests\Feature;

use App\Models\Central\Tenant;
use App\Models\Clan;
use App\Models\Family;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CentralTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_panel_opens_a_community_and_shows_nothing_of_its_people(): void
    {
        $this->get('/')->assertRedirect(route('admin.login'));
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->systemAdmin();
        $this->get('/admin/communities/create')->assertOk();
        $this->post('/admin/communities', ['name' => 'New Tribe', 'slug' => 'new-tribe', 'owner_name' => 'O', 'owner_email' => 'o@o.test', 'owner_password' => 'password123'])->assertSessionHasNoErrors()->assertRedirect(route('admin.tenants.index'));
        $tenant = Tenant::firstOrFail();
        $this->get('/admin/communities/'.$tenant->id.'/edit')->assertOk();
        $this->enter($tenant);
        $this->family(by: User::first(), head: ['name' => 'Hidden Person']);
        $this->get('http://'.$tenant->domain.'/admin')->assertNotFound();
        $this->central();
        $this->get('/admin')->assertOk()->assertSee('New Tribe')->assertDontSee('Hidden Person');
        $this->get('/families')->assertNotFound();
    }

    public function test_a_suspended_community_is_closed(): void
    {
        $tenant = $this->community();
        $this->get('/login')->assertOk();
        $this->central();
        $this->systemAdmin();
        $this->post('/admin/communities/'.$tenant->id.'/status', ['status' => 'suspended'])->assertRedirect();
        $this->get('http://'.$tenant->domain.'/login')->assertStatus(503);
        $this->get('http://unknown.khpalwali.test/login')->assertNotFound();
    }

    public function test_sign_in_and_out(): void
    {
        $this->community();
        $this->post('/login', ['email' => 'owner@test.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'owner@test.test', 'password' => 'password123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->post('/logout')->assertRedirect(route('login'));
        User::where('email', 'owner@test.test')->update(['is_active' => false]);
        $this->post('/login', ['email' => 'owner@test.test', 'password' => 'password123'])->assertSessionHasErrors('email');
    }

    public function test_invented_families_go_only_into_an_empty_community(): void
    {
        $tenant = $this->community();
        $this->artisan('demo:fill', ['slug' => 'test-tribe', '--families' => 12])->assertSuccessful();
        $this->enter($tenant);
        $this->assertSame(12, Family::count());
        $this->assertGreaterThan(40, Person::count());
        $this->owner();
        $this->get('/')->assertOk();
        $this->artisan('demo:fill', ['slug' => 'test-tribe'])->assertFailed();
    }

    public function test_branches_make_no_circle(): void
    {
        $this->community();
        $this->owner();
        $a = $this->clan('A');
        $b = $this->clan('B', $a);
        $this->put('/branches/'.$a->id, ['name' => 'A', 'parent_id' => $b->id, 'is_active' => 1])->assertSessionHasErrors('parent_id');
        $this->assertNull($a->fresh()->parent_id);
        $this->delete('/branches/'.$a->id)->assertSessionHas('danger');
        $this->assertSame([$a->id, $b->id], Clan::withUnder($a->id));
    }

    public function test_a_backup_is_made(): void
    {
        $this->community();
        $this->artisan('tenants:backup')->assertSuccessful();
        $this->central();
        $backup = \App\Models\Central\Backup::firstOrFail();
        $this->assertGreaterThan(500, filesize($backup->path()));
        @unlink($backup->path());
    }
}
