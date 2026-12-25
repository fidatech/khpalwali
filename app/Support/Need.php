<?php

namespace App\Support;

/**
 * How much help a family needs, worked out from what a visitor saw. The points are written here in the open,
 * so the shura can read them, discuss them and change them. They sort families; the shura decides.
 */
class Need
{
    public const LEVELS = ['urgent' => 'Urgent', 'high' => 'High', 'medium' => 'Medium', 'none' => 'No need'];

    /** Points from which a level starts. */
    public const FROM = ['urgent' => 70, 'high' => 45, 'medium' => 20, 'none' => 0];

    public const HOUSING = ['own' => 'Own house', 'relatives' => 'Lives with relatives', 'rent' => 'Rents', 'none' => 'Tent or no house'];

    public const FOOD = ['enough' => 'Enough food', 'sometimes' => 'Sometimes short of food', 'often' => 'Often without food'];

    /**
     * @param  array{members: int, earners: int, income: float|int|string, orphans?: int, widow?: bool, ill?: int, housing: string, food: string, debt?: float|int|string}  $a
     * @return array<string, int> what each fact adds
     */
    public static function points(array $a, float $perPerson): array
    {
        $needed = max(1, (int) $a['members']) * max(1, $perPerson);
        $share = (float) $a['income'] / $needed;

        return [
            'Income' => $share < .25 ? 35 : ($share < .5 ? 25 : ($share < .75 ? 15 : ($share < 1 ? 5 : 0))),
            'Food' => ['often' => 20, 'sometimes' => 10][$a['food']] ?? 0,
            'Nobody earns' => (int) $a['earners'] === 0 ? 15 : 0,
            'Orphans' => min(15, 5 * (int) ($a['orphans'] ?? 0)),
            'Widow without an earner' => ! empty($a['widow']) && (int) $a['earners'] === 0 ? 10 : 0,
            'Illness or disability' => min(10, 5 * (int) ($a['ill'] ?? 0)),
            'Housing' => ['none' => 10, 'rent' => 5][$a['housing']] ?? 0,
            'Debt' => (float) ($a['debt'] ?? 0) > 3 * $needed ? 5 : 0,
        ];
    }

    public static function level(int $score): string
    {
        foreach (self::FROM as $level => $from) {
            if ($score >= $from) {
                return $level;
            }
        }

        return 'none';
    }

    public static function tone(?string $level): string
    {
        return ['urgent' => 'danger', 'high' => 'warning', 'medium' => 'info', 'none' => 'success'][$level] ?? 'secondary';
    }
}
