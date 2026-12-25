<?php

namespace Tests\Feature;

use App\Models\Clan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A tribe has branches, they have branches, and so on. */
class BranchTreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->community();
    }

    private const LIST = "Babar Khail | ببر خیل\n- Akhtar Khail | اختر خیل\n-- A One\n--- A One Deep\n- Salih Khail | صالح خیل\nOther Khail\n- Akhtar Khail\n";

    public function test_a_whole_list_is_added_at_once(): void
    {
        $this->owner();
        $this->post('/branches/many', ['list' => self::LIST])->assertSessionHasNoErrors()->assertRedirect(route('clans.index'));
        $this->assertSame(7, Clan::count());
        $deep = Clan::where('name', 'A One Deep')->first();
        $this->assertSame('Babar Khail / Akhtar Khail / A One / A One Deep', $deep->path());
        $this->assertSame(2, Clan::where('name', 'Akhtar Khail')->count(), 'the same name under two parents');
        $this->assertSame('صالح خیل', Clan::where('name', 'Salih Khail')->value('name_local'));
        // again: nothing twice
        $this->post('/branches/many', ['list' => self::LIST]);
        $this->assertSame(7, Clan::count());
        // under a branch that is there, in Dari only
        $this->post('/branches/many', ['parent_id' => $deep->id, 'list' => "– شاخهٔ نو"])->assertSessionHasErrors('list');
        $this->post('/branches/many', ['parent_id' => $deep->id, 'list' => "شاخهٔ نو\n- زیر آن"])->assertSessionHasNoErrors();
        $this->assertSame($deep->id, Clan::where('name_local', 'شاخهٔ نو')->value('parent_id'));
        $this->get('/branches')->assertOk()->assertSee('6 levels');
    }

    public function test_a_mistake_in_the_list_adds_nothing(): void
    {
        $this->owner();
        $this->post('/branches/many', ['list' => "A\n--- B"])->assertSessionHasErrors('list');
        $this->post('/branches/many', ['list' => "A\n- | b"])->assertSessionHasErrors('list');
        $this->assertSame(0, Clan::count());
    }

    public function test_one_name_only_once_under_one_parent(): void
    {
        $this->owner();
        $a = $this->clan('A');
        $this->post('/branches', ['name' => 'X', 'parent_id' => $a->id, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post('/branches', ['name' => 'X', 'parent_id' => $a->id, 'is_active' => 1])->assertSessionHasErrors('name');
        $this->post('/branches', ['name' => 'X', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post('/branches', ['name' => 'X', 'is_active' => 1])->assertSessionHasErrors('name');
    }

    public function test_numbers_and_filters_take_in_every_level_below(): void
    {
        $this->owner();
        $this->post('/branches/many', ['list' => self::LIST]);
        $by = Clan::all()->keyBy('name');
        $this->family($by['A One Deep'], head: ['name' => 'Deepman']);
        $this->family($by['Salih Khail'], head: ['name' => 'Salihman']);
        $this->family($by['Babar Khail'], head: ['name' => 'Topman']);
        $this->get('/families?clan='.$by['Babar Khail']->id)->assertSee('Deepman')->assertSee('Salihman')->assertSee('Topman');
        $akhtar = Clan::where('name', 'Akhtar Khail')->where('parent_id', $by['Babar Khail']->id)->first();
        $this->get('/families?clan='.$akhtar->id)->assertSee('Deepman')->assertDontSee('Salihman');

        $chart = fn (string $url) => $this->get($url)->assertOk()->viewData('charts')[0][2];
        $this->assertSame(['Babar Khail' => 3], $chart('/'));
        $this->assertEquals(['Akhtar Khail' => 1, 'Salih Khail' => 1, 'Directly in Babar Khail' => 1], $chart('/?clan='.$by['Babar Khail']->id));
        $rows = $this->get('/branches')->viewData('rows');
        $this->assertSame(3, $rows[$by['Babar Khail']->id]['families']);
        $this->assertSame(1, $rows[$akhtar->id]['families']);
    }

    public function test_a_representative_of_a_middle_branch_sees_only_what_is_under_it(): void
    {
        $this->owner();
        $this->post('/branches/many', ['list' => self::LIST]);
        $akhtar = Clan::where('name', 'Akhtar Khail')->whereNotNull('parent_id')->orderBy('id')->first();
        $rep = $this->userAs('Family Representative', $akhtar);
        $this->assertSame(['Akhtar Khail', 'Akhtar Khail / A One', 'Akhtar Khail / A One / A One Deep'], array_values(Clan::options($rep)));
        $this->actingAs($rep)->get('/')->assertOk();
        $this->get('/families/create')->assertOk()->assertSee('A One Deep')->assertDontSee('Salih Khail');
        $this->get('/branches/many')->assertForbidden();
    }
}
