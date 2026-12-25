<?php

namespace Tests;

use App\Models\Central\Admin;
use App\Models\Central\Tenant;
use App\Models\Clan;
use App\Models\Family;
use App\Models\Person;
use App\Models\User;
use App\Tenancy\Tenancy;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'Asia/Kabul'));
        config(['tenancy.sqlite_path' => storage_path('framework/testing/tenants')]);
        $this->removeTenantDatabases();
    }

    protected function tearDown(): void
    {
        if ($this->app) {
            app(Tenancy::class)->end();
            $this->removeTenantDatabases();
        }
        parent::tearDown();
    }

    /** Open a new community and step into it: requests now go to its address. */
    protected function community(array $attributes = []): Tenant
    {
        return $this->enter(app(TenantManager::class)->create($attributes + [
            'name' => 'Test Tribe', 'slug' => 'test-tribe', 'owner_name' => 'Owner One', 'owner_email' => 'owner@test.test', 'owner_password' => 'password123',
        ]));
    }

    protected function enter(Tenant $tenant): Tenant
    {
        app(Tenancy::class)->initialize($tenant);
        URL::forceRootUrl('http://'.$tenant->domain);
        auth()->shouldUse('web');

        return $tenant;
    }

    protected function central(): void
    {
        app(Tenancy::class)->end();
        URL::forceRootUrl('http://localhost');
    }

    protected function systemAdmin(): Admin
    {
        $admin = Admin::firstOrCreate(['email' => 'admin@fida.test'], ['name' => 'System Admin', 'password' => 'password123']);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    protected function owner(): User
    {
        $user = User::where('email', 'owner@test.test')->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    protected function userAs(string $role, ?Clan $clan = null, array $more = []): User
    {
        $user = User::factory()->create(['clan_id' => $clan?->id] + $more);
        $user->assignRole($role);

        return $user;
    }

    protected function clan(string $name = 'Clan A', ?Clan $parent = null): Clan
    {
        return Clan::firstOrCreate(['name' => $name], ['parent_id' => $parent?->id]);
    }

    /** A family with a head, written by $by. */
    protected function family(?Clan $clan = null, ?User $by = null, array $head = [], array $family = []): Family
    {
        $clan ??= $this->clan();
        $by ??= User::where('email', 'owner@test.test')->first();
        $f = Family::create($family + ['clan_id' => $clan->id, 'province' => 'Kabul', 'phone' => '0799111222', 'address' => 'Street 5', 'consent_on' => '2026-12-01', 'created_by' => $by->id, 'edited_by' => $by->id]);
        $p = $this->person($head + ['name' => 'Ahmad', 'father_name' => 'Karim', 'relation' => 'head', 'family_id' => $f->id, 'clan_id' => $clan->id], $by);
        $f->forceFill(['head_id' => $p->id])->saveQuietly();

        return $f->fresh();
    }

    protected function person(array $data, ?User $by = null): Person
    {
        $by ??= User::where('email', 'owner@test.test')->first();

        return Person::create($data + ['gender' => 'm', 'clan_id' => $this->clan()->id, 'created_by' => $by->id, 'edited_by' => $by->id]);
    }

    private function removeTenantDatabases(): void
    {
        foreach (glob(storage_path('framework/testing/tenants').'/*.sqlite') ?: [] as $file) {
            @unlink($file);
        }
    }
}
