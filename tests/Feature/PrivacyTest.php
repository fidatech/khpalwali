<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Family;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->community();
    }

    public function test_guests_see_nothing(): void
    {
        foreach (['/', '/families', '/people', '/people/search?q=ah', '/tree', '/tree/1/data', '/checks', '/visits', '/audit'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->get('/robots.txt')->assertSee('Disallow: /');
    }

    public function test_phone_and_address_are_encrypted_and_every_look_is_logged(): void
    {
        $family = $this->family();
        $row = DB::table('families')->first();
        $this->assertStringNotContainsString('0799111222', $row->phone);
        $this->assertStringNotContainsString('Street', $row->address);

        $user = $this->userAs('Coordinator');
        $this->actingAs($user)->get('/families/'.$family->id)->assertOk()->assertDontSee('0799111222');
        $this->followingRedirects()->post('/families/'.$family->id.'/contacts')->assertSee('0799111222');
        $this->assertDatabaseHas('audit_logs', ['action' => 'viewed contacts', 'user_id' => $user->id, 'subject_id' => $family->id]);
        // it is hidden again at the next look
        $this->get('/families/'.$family->id)->assertDontSee('0799111222');

        $this->actingAs($this->userAs('Shura Member'))->post('/families/'.$family->id.'/contacts')->assertForbidden();
    }

    public function test_the_audit_log_holds_no_phone_and_no_name_of_a_member(): void
    {
        $this->owner();
        $family = $this->family();
        $family->update(['phone' => '0788555444']);
        $family->head->update(['name' => 'Zalmay']);
        $all = json_encode(AuditLog::all()->toArray());
        foreach (['0788555444', '0799111222', 'Zalmay', 'Ahmad', 'Street 5'] as $private) {
            $this->assertStringNotContainsString($private, $all);
        }
    }

    public function test_the_name_of_a_woman_is_shown_only_when_she_agrees(): void
    {
        $family = $this->family();
        $wife = $this->person(['name' => 'Parwana', 'gender' => 'f', 'name_visible' => false, 'father_name' => 'Jamil', 'relation' => 'wife', 'family_id' => $family->id]);
        \App\Models\Marriage::create(['husband_id' => $family->head_id, 'wife_id' => $wife->id]);
        $girl = $this->person(['name' => 'Sitara', 'gender' => 'f', 'name_visible' => false, 'father_id' => $family->head_id, 'relation' => 'daughter', 'family_id' => $family->id]);

        $this->actingAs($this->userAs('Shura Member'));
        foreach (['/families/'.$family->id, '/people', '/people/'.$wife->id, '/people/'.$girl->id, '/tree?root='.$family->head_id, '/tree/'.$family->head_id.'/data', '/tree?root='.$girl->id, '/people?q=Parwana', '/people?export=csv'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Parwana</a>', false)->assertDontSee('Sitara');
        }
        $this->get('/people/'.$wife->id)->assertSee('Wife of Ahmad')->assertDontSee('Parwana');
        $this->get('/people?q=Parwana')->assertSee('Nobody found');
        $this->assertStringNotContainsString('Parwana', $this->get('/tree/'.$family->head_id.'/data')->getContent());
        $this->assertStringNotContainsString('Parwana', $this->get('/people?export=csv')->getContent());

        $this->actingAs($this->userAs('Coordinator'))->get('/people/'.$wife->id)->assertSee('Parwana');
        $wife->update(['name_visible' => true]);
        $this->actingAs($this->userAs('Shura Member'))->get('/people/'.$wife->id)->assertSee('Parwana');
    }

    public function test_a_representative_works_only_with_his_branch_and_the_ones_under_it(): void
    {
        $a = $this->clan('A');
        $a1 = $this->clan('A1', $a);
        $b = $this->clan('B');
        $mine = $this->family($a1, head: ['name' => 'Mine']);
        $other = $this->family($b, head: ['name' => 'Other']);
        $rep = $this->userAs('Family Representative', $a);
        $this->actingAs($rep);

        $this->get('/families')->assertSee('Mine')->assertDontSee('Other');
        $this->get('/people')->assertSee('Mine')->assertDontSee('Other');
        $this->get('/families/'.$mine->id)->assertOk();
        foreach (['/families/'.$other->id, '/families/'.$other->id.'/edit', '/people/'.$other->head_id, '/people/'.$other->head_id.'/edit', '/tree/'.$other->head_id.'/data', '/tree?root='.$other->head_id, '/people/create?family='.$other->id] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/families/'.$other->id.'/contacts')->assertNotFound();
        $this->delete('/families/'.$other->id)->assertNotFound();
        $this->assertSame([], $this->getJson('/people/search?q=Other')->json());
        $this->post('/families', ['clan_id' => $b->id, 'country' => 'Afghanistan', 'head_name' => 'X', 'head_gender' => 'm', 'head_father_name' => 'Y', 'consent' => 1])->assertSessionHasErrors('clan_id');
        // nor does a father of another branch come in through the form
        $this->put('/people/'.$mine->head_id, ['name' => 'Mine', 'gender' => 'm', 'father_id' => $other->head_id])->assertSessionHasErrors('father_id');
        $this->get('/')->assertOk()->assertDontSee('Sample');
        $this->get('/checks')->assertForbidden();
        $this->get('/users')->assertForbidden();
    }

    public function test_a_member_keeps_no_way_into_another_community(): void
    {
        $this->family();
        $user = $this->owner();
        $second = $this->community(['name' => 'Second', 'slug' => 'second', 'owner_email' => 'owner@second.test']);
        $this->assertSame(0, Family::count(), 'every community has a database of its own');
        $this->assertNotSame($second->database, 'khp_test_tribe');
        $this->assertNull(User::where('email', $user->email)->first());
    }

    public function test_field_staff_open_no_register(): void
    {
        $family = $this->family();
        $this->actingAs($this->userAs('Field Staff'));
        $this->get('/')->assertOk()->assertDontSee('Live abroad');
        foreach (['/families', '/families/'.$family->id, '/people', '/people/'.$family->head_id, '/tree', '/checks', '/verify', '/audit', '/settings', '/branches'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->getJson('/people/search?q=Ahmad')->assertForbidden();
    }

    public function test_nobody_gives_himself_more_than_he_has(): void
    {
        $role = \Spatie\Permission\Models\Role::create(['name' => 'Clerk', 'guard_name' => 'web']);
        $role->syncPermissions(['users.view', 'users.manage']);
        $clerk = $this->userAs('Clerk');
        $this->actingAs($clerk);
        $this->put('/roles/'.$role->id, ['name' => 'Clerk', 'permissions' => ['contacts.view']])->assertSessionHasErrors('permissions.0');
        $data = ['name' => 'C', 'email' => 'c@c.test', 'calendar' => 'shamsi', 'is_active' => 1, 'password' => 'password123'];
        $this->post('/users', $data + ['role' => 'Administrator'])->assertSessionHas('danger');
        $this->post('/users', $data + ['role' => 'Coordinator'])->assertSessionHas('danger');
        $owner = User::where('email', 'owner@test.test')->first();
        $this->get('/users/'.$owner->id.'/edit')->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'c@c.test']);
    }

    public function test_a_representative_needs_a_branch(): void
    {
        $this->owner();
        $this->post('/users', ['name' => 'R', 'email' => 'r@r.test', 'password' => 'password123', 'role' => 'Family Representative', 'calendar' => 'shamsi', 'is_active' => 1])->assertSessionHasErrors('clan_id');
    }
}
