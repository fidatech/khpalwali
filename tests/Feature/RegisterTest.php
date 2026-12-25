<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Marriage;
use App\Models\Person;
use App\Support\Names;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->community();
    }

    private function form(array $with = []): array
    {
        return $with + ['clan_id' => $this->clan()->id, 'country' => 'Afghanistan', 'province' => 'Khost', 'head_name' => 'Ahmad', 'head_gender' => 'm', 'head_father_name' => 'Karim', 'head_birth_year' => '1360', 'phone' => '0799', 'consent' => '1'];
    }

    public function test_a_family_is_registered_with_its_head(): void
    {
        $this->owner();
        $this->post('/families', $this->form())->assertSessionHasNoErrors()->assertRedirect();
        $family = Family::firstOrFail();
        $this->assertSame('F-00001', $family->code);
        $this->assertSame('Ahmad', $family->head->name);
        $this->assertSame(1981, $family->head->birth_year, 'a Solar Hijri year is stored as Gregorian');
        $this->assertSame('head', $family->head->relation);
        $this->get('/families/'.$family->id)->assertOk()->assertSee('Ahmad')->assertSee('1360');
    }

    public function test_a_family_is_not_registered_without_the_agreement_of_its_head(): void
    {
        $this->owner();
        $this->post('/families', $this->form(['consent' => '0']))->assertSessionHasErrors('consent');
        $this->assertSame(0, Family::count());
    }

    public function test_the_same_person_is_found_even_when_spelled_differently(): void
    {
        $this->owner();
        $this->assertSame(Names::key('علي رضا'), Names::key('علی‌رضا'));
        $this->person(['name' => 'علي', 'father_name' => 'كريم', 'birth_year' => 1981]);
        $this->post('/families', $this->form(['head_name' => 'علی', 'head_father_name' => 'کریم']))->assertSessionHasErrors('confirm_double');
        $this->assertSame(0, Family::count());
        $this->post('/families', $this->form(['head_name' => 'علی', 'head_father_name' => 'کریم', 'confirm_double' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(1, Family::count());
        // another age: not the same person
        $this->post('/families', $this->form(['head_name' => 'علی', 'head_father_name' => 'کریم', 'head_birth_year' => '1330']))->assertSessionHasNoErrors();
    }

    public function test_members_are_joined_to_the_tree_by_their_relation(): void
    {
        $this->owner();
        $family = $this->family(head: ['birth_year' => 1975]);
        $add = fn (array $d) => $this->post('/people?family='.$family->id, $d + ['gender' => 'm'])->assertSessionHasNoErrors();
        $add(['relation' => 'wife', 'name' => 'Maryam']);
        $add(['relation' => 'son', 'name' => 'Omar', 'birth_year' => '2005']);
        $add(['relation' => 'father', 'name' => 'Karim', 'birth_year' => '1940', 'has_died' => '1', 'death_year' => '2010']);
        $add(['relation' => 'brother', 'name' => 'Salim']);

        $head = $family->head->fresh();
        $this->assertSame('f', Person::where('name', 'Maryam')->value('gender'), 'a wife is a woman whatever the form says');
        $this->assertDatabaseHas('marriages', ['husband_id' => $head->id, 'wife_id' => Person::where('name', 'Maryam')->value('id')]);
        $this->assertSame($head->id, Person::where('name', 'Omar')->value('father_id'));
        $karim = Person::where('name', 'Karim')->first();
        $this->assertSame($karim->id, $head->father_id);
        $this->assertFalse($karim->is_living);
        $this->assertSame($karim->id, Person::where('name', 'Salim')->value('father_id'), 'a brother has the same father');
        $this->assertSame(1, Marriage::count());
    }

    public function test_the_tree_cannot_hold_nonsense(): void
    {
        $this->owner();
        $old = $this->person(['name' => 'Old', 'birth_year' => 1920]);
        $mid = $this->person(['name' => 'Mid', 'birth_year' => 1950, 'father_id' => $old->id]);
        $woman = $this->person(['name' => 'Woman', 'gender' => 'f', 'birth_year' => 1925]);
        $put = fn (Person $p, array $d) => $this->put('/people/'.$p->id, $d + ['relation' => 'other', 'name' => $p->name, 'gender' => $p->gender, 'birth_year' => $p->birth_year]);

        $put($old, ['father_id' => $mid->id])->assertSessionHasErrors('father_id');          // his own son as father
        $put($old, ['father_id' => $old->id])->assertSessionHasErrors('father_id');
        $put($mid, ['father_id' => $woman->id])->assertSessionHasErrors('father_id');        // a woman as father
        $put($mid, ['birth_year' => 1925])->assertSessionHasErrors('father_id');             // father only five years older
        $put($old, ['birth_year' => 1945])->assertSessionHasErrors('birth_year');
        $put($mid, ['birth_year' => 2050])->assertSessionHasErrors('birth_year');
        $put($mid, ['has_died' => 1, 'death_year' => 1940, 'father_id' => $old->id])->assertSessionHasErrors('death_year');
        $this->post('/people/'.$old->id.'/marriages', ['spouse_id' => $mid->id])->assertSessionHas('danger');
        $this->assertNull($old->fresh()->father_id);
        $put($mid, ['father_id' => $old->id, 'mother_id' => $woman->id])->assertSessionHasNoErrors();
        $this->assertSame($woman->id, $mid->fresh()->mother_id);
    }

    public function test_a_son_starts_his_own_family_and_keeps_his_place_in_the_tree(): void
    {
        $this->owner();
        $family = $this->family(head: ['birth_year' => 1960]);
        $son = $this->person(['name' => 'Omar', 'relation' => 'son', 'family_id' => $family->id, 'father_id' => $family->head_id, 'birth_year' => 1990]);
        $this->post('/families', ['head_id' => $son->id, 'head_gender' => 'm'] + array_diff_key($this->form(), ['head_name' => 1, 'head_father_name' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(2, Family::count());
        $son->refresh();
        $this->assertNotSame($family->id, $son->family_id);
        $this->assertSame('head', $son->relation);
        $this->assertSame($family->head_id, $son->father_id);
        // the head of a family cannot be taken away from it
        $this->post('/families', ['head_id' => $family->head_id, 'head_gender' => 'm'] + array_diff_key($this->form(), ['head_name' => 1, 'head_father_name' => 1]))->assertSessionHas('danger');
        $this->put('/people/'.$son->id, ['name' => 'Omar', 'gender' => 'm', 'has_died' => '1'])->assertSessionHas('danger');
        $this->assertTrue($son->fresh()->is_living);
    }

    public function test_the_tree_shows_generations_and_loads_more(): void
    {
        $this->owner();
        $p = $this->person(['name' => 'G0', 'birth_year' => 1800]);
        $first = $p;
        for ($i = 1; $i <= 6; $i++) {
            $p = $this->person(['name' => 'G'.$i, 'birth_year' => 1800 + 25 * $i, 'father_id' => $p->id]);
        }
        $tree = $this->getJson('/tree/'.$first->id.'/data')->assertOk()->json();
        for ($i = 0; $i < 4; $i++) {
            $tree = $tree['children'][0];
        }
        $this->assertSame('G4', $tree['name']);
        $this->assertTrue($tree['more']);
        $this->assertSame([], $tree['children']);
        $this->getJson('/tree/'.$tree['id'].'/data')->assertJsonPath('children.0.name', 'G5')->assertJsonPath('children.0.children.0.name', 'G6')->assertJsonPath('children.0.children.0.more', false);
        $this->get('/tree?root='.$p->id)->assertOk()->assertSeeInOrder(['G0', 'G5']);
    }

    public function test_every_screen_opens_in_three_languages(): void
    {
        $owner = $this->owner();
        $family = $this->family();
        foreach (['en', 'fa', 'ps'] as $locale) {
            $owner->forceFill(['locale' => $locale])->saveQuietly();
            foreach (['/', '/families', '/families/create', '/families/'.$family->id, '/families/'.$family->id.'/edit', '/people', '/people/create?family='.$family->id, '/people/'.$family->head_id, '/people/'.$family->head_id.'/edit', '/people/create?of='.$family->head_id.'&link=father',
                '/people/create?of='.$family->head_id.'&link=child', '/people/create?of='.$family->head_id.'&link=spouse', '/tribe', '/tree', '/tree?root='.$family->head_id, '/branches', '/branches/create', '/branches/many', '/verify', '/checks', '/visits', '/users', '/users/create', '/roles', '/roles/create', '/permissions', '/audit', '/settings', '/profile', '/password', '/messages'] as $url) {
                $this->actingAs($owner->fresh())->get($url)->assertOk();
            }
        }
    }
}
