<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\NeedCheck;
use App\Models\NeedVisit;
use App\Models\User;
use App\Support\Need;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The rules that keep one person from deciding alone. */
class TwoPeopleTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $coordinator;

    private User $one;

    private User $two;

    private User $shura;

    protected function setUp(): void
    {
        parent::setUp();
        $this->community();
        $this->family = $this->family();
        $this->coordinator = $this->userAs('Coordinator');
        $this->one = $this->userAs('Field Staff');
        $this->two = $this->userAs('Field Staff');
        $this->shura = $this->userAs('Shura Member');
    }

    private function openCheck(): NeedCheck
    {
        $this->actingAs($this->coordinator)->post('/families/'.$this->family->id.'/checks', ['visitors' => [$this->one->id, $this->two->id]])->assertSessionHasNoErrors()->assertSessionMissing('danger');

        return NeedCheck::latest('id')->firstOrFail();
    }

    private function report(User $who, NeedCheck $check, array $with = [])
    {
        $visit = NeedVisit::where('user_id', $who->id)->where('need_check_id', $check->id)->firstOrFail();

        return $this->actingAs($who)->post('/visits/'.$visit->id, $with + ['visited_on' => '2026-12-19', 'members' => 6, 'earners' => 0, 'income' => 0, 'orphans' => 3, 'ill' => 0, 'debt' => 0, 'housing' => 'rent', 'food' => 'often', 'widow' => 1, 'not_relative' => 1]);
    }

    public function test_the_writer_cannot_verify_his_own_record(): void
    {
        $owner = $this->owner();
        $this->assertSame($owner->id, $this->family->created_by);
        $this->post('/families/'.$this->family->id.'/verify')->assertSessionHas('danger');
        $this->assertNull($this->family->fresh()->verified_at);

        $this->actingAs($this->coordinator)->post('/families/'.$this->family->id.'/verify')->assertSessionHas('success');
        $this->assertSame($this->coordinator->id, $this->family->fresh()->verified_by);
    }

    public function test_a_change_of_what_matters_asks_for_a_new_look_by_someone_else(): void
    {
        $this->actingAs($this->coordinator)->post('/people/'.$this->family->head_id.'/verify');
        $head = $this->family->head->fresh();
        $this->assertNotNull($head->verified_at);
        $head->update(['profession' => 'Teacher']);
        $this->assertNotNull($head->fresh()->verified_at, 'a profession is no reason');
        $head->update(['father_name' => 'Rahim']);
        $this->assertNull($head->fresh()->verified_at);
        $this->post('/people/'.$head->id.'/verify')->assertSessionHas('danger');
    }

    public function test_the_same_level_twice_finishes_the_check(): void
    {
        $check = $this->openCheck();
        $this->report($this->one, $check)->assertSessionHasNoErrors();
        $this->assertNull($this->family->fresh()->need_level, 'one report alone decides nothing');
        $this->report($this->two, $check)->assertSessionHasNoErrors();
        $this->assertSame(NeedCheck::DONE, $check->fresh()->status);
        $this->assertSame('urgent', $this->family->fresh()->need_level);
        $this->assertSame('2027-06-20', $this->family->fresh()->need_expires_on->toDateString());
        // six months later it counts no more
        $this->travelTo('2027-07-01');
        $this->assertNull($this->family->fresh()->needNow());
    }

    public function test_neither_visitor_nor_coordinator_reads_a_report_before_both_are_in(): void
    {
        $check = $this->openCheck();
        $this->report($this->one, $check, ['note' => 'SECRETNOTE']);
        foreach ([$this->coordinator, $this->shura] as $user) {
            $this->actingAs($user)->get('/checks/'.$check->id)->assertOk()->assertDontSee('SECRETNOTE');
        }
        $visit = NeedVisit::where('user_id', $this->two->id)->first();
        $this->actingAs($this->two)->get('/visits/'.$visit->id)->assertOk()->assertDontSee('SECRETNOTE');
        $this->get('/checks/'.$check->id)->assertForbidden();
        $this->report($this->two, $check);
        $this->actingAs($this->coordinator)->get('/checks/'.$check->id)->assertSee('SECRETNOTE');
        // and it is not readable in the database
        $this->assertStringNotContainsString('SECRETNOTE', \DB::table('need_visits')->pluck('answers')->implode(''));
    }

    public function test_when_they_disagree_the_shura_decides_and_no_one_who_took_part(): void
    {
        $check = $this->openCheck();
        $this->report($this->one, $check);
        $this->report($this->two, $check, ['income' => 90000, 'earners' => 2, 'orphans' => 0, 'food' => 'enough', 'housing' => 'own', 'widow' => 0]);
        $this->assertSame(NeedCheck::DECIDING, $check->fresh()->status);
        $this->assertNull($this->family->fresh()->need_level);
        $this->assertDatabaseHas('notices', ['user_id' => $this->shura->id]);

        $say = ['level' => 'high', 'note' => 'Visited again'];
        $this->actingAs($this->coordinator)->post('/checks/'.$check->id.'/decision', $say)->assertForbidden();
        $this->one->syncRoles(['Shura Member']);
        $this->actingAs($this->one->fresh())->post('/checks/'.$check->id.'/decision', $say)->assertSessionHas('danger');
        $this->coordinator->syncRoles(['Administrator']);
        $this->actingAs($this->coordinator->fresh())->post('/checks/'.$check->id.'/decision', $say)->assertSessionHas('danger');

        $this->actingAs($this->shura)->post('/checks/'.$check->id.'/decision', $say)->assertSessionHas('success');
        $this->assertSame('high', $this->family->fresh()->need_level);
        $this->post('/checks/'.$check->id.'/decision', ['level' => 'none', 'note' => 'again'])->assertSessionHas('danger');
        $this->assertSame('high', $this->family->fresh()->need_level);
    }

    public function test_the_wrong_visitors_are_refused(): void
    {
        $post = fn (array $ids) => $this->actingAs($this->coordinator)->post('/families/'.$this->family->id.'/checks', ['visitors' => $ids]);
        $post([$this->one->id, $this->one->id])->assertSessionHas('danger');
        $post([$this->one->id, $this->shura->id])->assertSessionHas('danger');           // may not visit
        $post([$this->one->id, 9999])->assertSessionHas('danger');
        $this->coordinator->assignRole('Field Staff');
        $post([$this->one->id, $this->coordinator->id])->assertSessionHas('danger');     // opened it himself
        $this->assertSame(0, NeedCheck::whereHas('visits')->count());

        // the son of the head's brother
        $father = $this->person(['name' => 'Karim']);
        $this->family->head->update(['father_id' => $father->id]);
        $brother = $this->person(['name' => 'Salim', 'father_id' => $father->id]);
        $nephew = $this->person(['name' => 'Tariq', 'father_id' => $brother->id]);
        $this->two->update(['person_id' => $nephew->id]);
        $post([$this->one->id, $this->two->id])->assertSessionHas('danger');
        $this->assertSame(0, NeedCheck::count());

        // a far relative may
        $far = $nephew;
        for ($i = 0; $i < 3; $i++) {
            $far = $this->person(['name' => 'Far'.$i, 'father_id' => $far->id]);
        }
        $this->two->update(['person_id' => $far->id]);
        $post([$this->one->id, $this->two->id])->assertSessionMissing('danger');
        $post([$this->one->id, $this->two->id])->assertSessionHas('danger');             // one check at a time
        $this->assertSame(1, NeedCheck::count());
    }

    public function test_a_visitor_opens_the_address_only_while_his_visit_waits(): void
    {
        $check = $this->openCheck();
        $visit = NeedVisit::where('user_id', $this->one->id)->first();
        $this->actingAs($this->two)->get('/visits/'.$visit->id)->assertNotFound();
        $this->actingAs($this->one)->get('/visits/'.$visit->id)->assertOk()->assertDontSee('0799111222');
        $this->followingRedirects()->post('/visits/'.$visit->id.'/contacts')->assertSee('0799111222');
        $this->assertDatabaseHas('audit_logs', ['action' => 'viewed contacts', 'user_id' => $this->one->id]);
        $this->report($this->one, $check);
        $this->get('/visits/'.$visit->id)->assertNotFound();
        $this->post('/visits/'.$visit->id.'/contacts')->assertNotFound();
        $this->report($this->one, $check)->assertNotFound();
    }

    public function test_the_points(): void
    {
        $base = ['members' => 5, 'earners' => 1, 'income' => 15000, 'orphans' => 0, 'widow' => false, 'ill' => 0, 'housing' => 'own', 'food' => 'enough', 'debt' => 0];
        $level = fn (array $a) => Need::level(array_sum(Need::points($a + $base, 3000)));
        $this->assertSame('none', $level([]));
        $this->assertSame('medium', $level(['income' => 5000]));
        $this->assertSame('high', $level(['income' => 3000, 'food' => 'sometimes']));
        $this->assertSame('urgent', $level(['income' => 0, 'earners' => 0, 'food' => 'often']));
        $this->assertSame(0, Need::points(['earners' => 1, 'widow' => true] + $base, 3000)['Widow without an earner']);
    }
}
