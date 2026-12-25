<?php

/** Lists the words of the screens that have no Dari or Pashto yet: php tools/missing-words.php [--check] */
$root = dirname(__DIR__);
$words = [];
$files = [];
foreach (['resources/views', 'app', 'config'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS)) as $file) {
        $files[] = $file->getPathname();
    }
}
foreach ($files as $file) {
    $s = file_get_contents($file);
    preg_match_all('/(?:__|trans_choice)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', $s, $m);
    $found = array_merge(array_map('stripslashes', $m[1]), array_map('stripslashes', $m[2]));
    // labels that are translated later: 'label' => 'Text', help, title, text, and the constant lists of the models
    preg_match_all('/\'(?:label|help|heading|text)\' => (?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', $s, $m);
    $found = array_merge($found, array_map('stripslashes', $m[1]), $m[2]);
    preg_match_all('/\$(?:title|singular) = \'([^\']+)\'/', $s, $m);
    $found = array_merge($found, $m[1]);
    foreach ($found as $w) {
        if ($w !== '' && ! preg_match('/^(app|auth|validation)\./', $w) && ! str_contains($w, '$')) {
            $words[$w] = true;
        }
    }
}
require "$root/vendor/autoload.php";
foreach ([App\Models\Person::RELATIONS, App\Models\Person::GENDERS, App\Models\Person::MARITAL, App\Models\Person::EDUCATION, App\Models\Person::WORK, App\Support\Need::LEVELS, App\Support\Need::HOUSING, App\Support\Need::FOOD, App\Models\NeedCheck::STATUSES, App\Models\Central\Tenant::STATUSES,
    array_keys(App\Support\Need::points(['members' => 1, 'earners' => 1, 'income' => 0, 'housing' => 'own', 'food' => 'enough'], 1)), array_keys(App\Support\Roles::DEFAULTS), [App\Models\User::ADMIN_ROLE]] as $list) {
    foreach ($list as $w) {
        $words[$w] = true;
    }
}
$more = is_file("$root/tools/words.txt") ? array_filter(array_map('trim', file("$root/tools/words.txt"))) : [];
foreach ($more as $w) {
    $words[$w] = true;
}
foreach ((require "$root/config/places.php")['provinces']['Afghanistan'] as $w) {
    $words[$w] = true;
}
// examples in comments, not words of a screen
unset($words['...'], $words['New supplier'], $words['Currency']);
$bad = 0;
foreach (['fa', 'ps'] as $l) {
    $have = is_file("$root/lang/$l.json") ? json_decode(file_get_contents("$root/lang/$l.json"), true) : [];
    foreach (array_keys($words) as $w) {
        if (! isset($have[$w])) {
            $bad++;
            echo "$l\t$w\n";
        }
    }
}
exit($bad && in_array('--check', $argv, true) ? 1 : 0);
