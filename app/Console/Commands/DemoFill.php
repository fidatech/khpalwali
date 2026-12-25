<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Models\Clan;
use App\Models\Family;
use App\Models\NeedCheck;
use App\Models\Person;
use App\Models\User;
use App\Services\NeedChecks;
use App\Services\Register;
use App\Tenancy\Tenancy;
use Illuminate\Console\Command;

/** Invented families, for trying the system. It refuses a community that holds anything, and a live server. */
class DemoFill extends Command
{
    protected $signature = 'demo:fill {slug : the short name of an empty community} {--families=60}';

    protected $description = 'Fill an empty community with invented families (only for trying the system)';

    private string $password = '';

    private const MEN = ['احمد', 'محمود', 'کریم', 'رحیم', 'نجیب', 'فرید', 'حمید', 'سلیم', 'جمال', 'داوود', 'یوسف', 'عمر', 'بلال', 'طارق', 'هارون', 'ادریس', 'قاسم', 'نعیم', 'وحید', 'شفیق'];

    private const WOMEN = ['زهرا', 'مریم', 'فاطمه', 'لیلا', 'نازنین', 'شیما', 'حوا', 'عایشه', 'صفیه', 'رقیه', 'پروین', 'گلالی', 'زرمینه', 'حلیمه', 'ملالی'];

    private const JOBS = ['معلم', 'راننده', 'دکاندار', 'نجار', 'خیاط', 'داکتر', 'انجینر', 'دهقان', 'کارگر'];

    public function handle(Tenancy $tenancy, Register $register): int
    {
        if (app()->isProduction()) {
            $this->error('This is a live system: invented families are not written here.');

            return self::FAILURE;
        }
        $tenant = Tenant::where('slug', $this->argument('slug'))->firstOrFail();

        return $tenancy->run($tenant, function () use ($register) {
            if (Person::withTrashed()->exists() || Clan::withTrashed()->exists()) {
                $this->error('This community is not empty.');

                return self::FAILURE;
            }
            // "password123" is written in the public code: a site that others can reach gets its own
            $this->password = getenv('DEMO_PASSWORD') ?: 'password123';
            if (! app()->environment('local', 'testing') && strlen($this->password) < 12) {
                $this->error('Set DEMO_PASSWORD (12 letters or more) on a site that others can open.');

                return self::FAILURE;
            }
            mt_srand(7);
            $this->fill($register, max(4, (int) $this->option('families')));
            $this->info(Family::count().' families and '.Person::count().' people, all invented. Users: rep@, coord@, shura@, visitor1@ and visitor2@demo.test, password: '.($this->password === 'password123' ? 'password123' : 'as in DEMO_PASSWORD').'.');

            return self::SUCCESS;
        });
    }

    private function fill(Register $register, int $count): void
    {
        $clans = [];
        foreach (['One' => 'یک', 'Two' => 'دو', 'Three' => 'سه', 'Four' => 'چهار'] as $en => $fa) {
            $clans[] = Clan::create(['name' => 'Sample Branch '.$en, 'name_local' => 'شاخهٔ نمونهٔ '.$fa]);
        }
        $people = ['rep' => ['Family Representative', $clans[0]->id], 'coord' => ['Coordinator', null], 'shura' => ['Shura Member', null], 'visitor1' => ['Field Staff', null], 'visitor2' => ['Field Staff', null]];
        $users = [];
        foreach ($people as $key => [$role, $clan]) {
            $users[$key] = User::create(['name' => ucfirst($key).' (sample)', 'email' => $key.'@demo.test', 'password' => $this->password, 'clan_id' => $clan]);
            $users[$key]->assignRole($role);
        }

        $year = now()->year;
        $places = [['Afghanistan', 'Kabul'], ['Afghanistan', 'Kabul'], ['Afghanistan', 'Laghman'], ['Afghanistan', 'Nangarhar'], ['Afghanistan', 'Khost'], ['Afghanistan', 'Balkh'], ['Afghanistan', 'Kunduz'], ['Afghanistan', 'Logar'], ['Afghanistan', 'Paktia'], ['Germany', null], ['Turkey', 'Istanbul'], ['Pakistan', null]];
        $made = 0;
        foreach ($clans as $c => $clan) {
            // one forefather for each branch, his sons, and their sons, who are the heads of today
            $by = ['clan_id' => $clan->id, 'created_by' => $users['rep']->id, 'edited_by' => $users['rep']->id];
            $first = Person::create($by + ['name' => $this->man(), 'gender' => 'm', 'relation' => 'ancestor', 'father_name' => $this->man(), 'birth_year' => $year - 120, 'is_living' => false, 'death_year' => $year - 50]);
            $sons = [];
            for ($i = 0; $i < 4; $i++) {
                $sons[] = Person::create($by + ['name' => $this->man(), 'gender' => 'm', 'relation' => 'ancestor', 'father_id' => $first->id, 'birth_year' => $year - 92 + $i * 3, 'is_living' => false, 'death_year' => $year - 20 + $i]);
            }
            for ($n = 0; $n < intdiv($count, 4); $n++) {
                $this->family($register, $by, $sons[$n % 4], $places[mt_rand(0, count($places) - 1)], $year);
                $made++;
            }
        }

        // some are verified, some checked, one waits for the shura, one for the visitors
        Family::orderBy('id')->limit(intdiv($made * 2, 3))->get()->each(fn (Family $f) => $f->forceFill(['verified_by' => $users['coord']->id, 'verified_at' => now()])->saveQuietly());
        Person::whereHas('family', fn ($q) => $q->whereNotNull('verified_at'))->get()->each(fn (Person $p) => $p->forceFill(['verified_by' => $users['coord']->id, 'verified_at' => now()])->saveQuietly());

        foreach (Family::orderBy('id')->limit(intdiv($made, 2))->get() as $i => $family) {
            $check = NeedChecks::open($family, [$users['visitor1']->id, $users['visitor2']->id], $users['coord'], null);
            if ($i === 1) {
                continue;
            }
            $size = $family->members()->count();
            $poor = $i % 4;
            foreach ($check->visits()->orderBy('id')->get() as $v => $visit) {
                $odd = $i === 0 && $v === 1;
                NeedChecks::submit($visit, ['members' => $size, 'earners' => $poor < 2 ? 0 : 1, 'income' => $odd ? 40000 : [0, $size * 1200, $size * 2000, $size * 5000][$poor], 'orphans' => $poor === 0 ? 3 : 0, 'widow' => $poor === 0, 'ill' => $poor === 0 ? 1 : 0,
                    'debt' => 0, 'housing' => $poor < 2 ? 'rent' : 'own', 'food' => $odd ? 'enough' : ['often', 'sometimes', 'enough', 'enough'][$poor], 'note' => null], today_iso());
            }
        }
        NeedCheck::query()->update(['created_at' => now()->subDays(6)]);
    }

    private function family(Register $register, array $by, Person $father, array $place, int $year): void
    {
        $family = Family::create(['clan_id' => $by['clan_id'], 'created_by' => $by['created_by'], 'edited_by' => $by['edited_by'], 'country' => $place[0], 'province' => $place[1], 'consent_on' => today_iso(), 'phone' => '0700 000 000', 'address' => 'Sample street']);
        $age = mt_rand(30, 62);
        $head = Person::create($by + ['family_id' => $family->id, 'relation' => 'head', 'name' => $this->man(), 'gender' => 'm', 'father_id' => $father->id, 'birth_year' => $year - $age, 'marital_status' => 'married', 'education' => $this->from(['none', 'reads', 'high', 'bachelor', 'primary']), 'work_status' => $this->from(['works', 'daily', 'own', 'unemployed']), 'profession' => $this->from(self::JOBS), 'can_help' => mt_rand(0, 5) === 0]);
        $family->forceFill(['head_id' => $head->id])->saveQuietly();
        $wife = Person::create($by + ['family_id' => $family->id, 'relation' => 'wife', 'name' => $this->from(self::WOMEN), 'gender' => 'f', 'name_visible' => mt_rand(0, 2) === 0, 'father_name' => $this->man(), 'birth_year' => $year - $age + mt_rand(1, 6), 'education' => $this->from(['none', 'reads', 'high', 'primary']), 'work_status' => 'home']);
        $register->marry($head, $wife);
        for ($k = 0, $kids = mt_rand(2, 5); $k < $kids; $k++) {
            $boy = mt_rand(0, 1) === 1;
            $child = max(1, $age - 24 - $k * 3);
            Person::create($by + ['family_id' => $family->id, 'relation' => $boy ? 'son' : 'daughter', 'name' => $boy ? $this->man() : $this->from(self::WOMEN), 'gender' => $boy ? 'm' : 'f', 'name_visible' => $boy, 'father_id' => $head->id, 'mother_id' => $wife->id, 'birth_year' => $year - $child,
                'education' => $child > 17 ? $this->from(['high', 'bachelor', 'institute']) : ($child > 6 ? 'primary' : null), 'work_status' => $child > 17 ? $this->from(['works', 'student', 'unemployed']) : ($child > 6 ? 'student' : 'child'), 'marital_status' => 'single']);
        }
    }

    private function from(array $list): string
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    private function man(): string
    {
        return $this->from(self::MEN).(mt_rand(0, 2) === 0 ? ' '.$this->from(['خان', 'جان', 'گل']) : '');
    }
}
