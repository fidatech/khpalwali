<?php

/*
| What a role can be allowed to do. "view" opens and reads, "manage" adds and changes.
| A module lists only the switches that mean something for it.
| The Administrator role always has everything, but the rules of two people still bind him:
| he cannot verify what he wrote or decide a check he took part in.
*/

$both = ['view', 'manage'];

return [
    'clans' => ['text' => 'Branches of the tribe', 'levels' => $both],
    'families' => ['text' => 'Families, members and the family tree', 'levels' => $both],
    'contacts' => ['text' => 'Phone numbers and addresses (every look is written in the audit log)', 'levels' => ['view']],
    'women' => ['text' => 'Names of women who keep their name private', 'levels' => ['view']],
    'verify' => ['text' => 'Verify what others have written', 'levels' => ['manage']],
    'needs' => ['text' => 'Need of families: open checks and choose the visitors', 'levels' => $both],
    'visits' => ['text' => 'Visit families and report what was seen', 'levels' => ['manage']],
    'decisions' => ['text' => 'Decide when two visitors disagree (shura)', 'levels' => ['manage']],
    'users' => ['text' => 'Users and roles', 'levels' => $both],
    'settings' => ['text' => 'Settings of the community', 'levels' => $both],
    'audit' => ['text' => 'Audit log', 'levels' => ['view']],
];
