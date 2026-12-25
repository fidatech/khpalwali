<?php

/*
| Sidebar menu of a community. See App\Support\Menu.
| icon    a Font Awesome solid icon name; after adding one run: php tools/build-assets.php
| active  route-name pattern that highlights the entry (defaults to the route)
| can     permission needed to see the entry
| badge   a count shown in red beside the entry when it is not zero
*/

return [
    ['label' => 'Dashboard', 'icon' => 'gauge-high', 'route' => 'dashboard'],
    ['heading' => 'Register'],
    ['label' => 'Tree of the tribe', 'icon' => 'folder-tree', 'route' => 'tribe.index', 'active' => 'tribe.*', 'can' => 'clans.view'],
    ['label' => 'Families', 'icon' => 'house', 'route' => 'families.index', 'active' => 'families.*', 'can' => 'families.view'],
    ['label' => 'People', 'icon' => 'users', 'route' => 'people.index', 'active' => 'people.*', 'can' => 'families.view'],
    ['label' => 'Family tree', 'icon' => 'sitemap', 'route' => 'tree.index', 'active' => 'tree.*', 'can' => 'families.view'],
    ['label' => 'Branches', 'icon' => 'code-branch', 'route' => 'clans.index', 'active' => 'clans.*', 'can' => 'clans.view'],
    ['label' => 'To verify', 'icon' => 'user-check', 'route' => 'verify.index', 'can' => 'verify.manage', 'badge' => 'verify'],
    ['heading' => 'Need of families'],
    ['label' => 'Need checks', 'icon' => 'clipboard-list', 'route' => 'checks.index', 'active' => 'checks.*', 'can' => 'needs.view', 'badge' => 'decisions'],
    ['label' => 'My visits', 'icon' => 'location-dot', 'route' => 'visits.index', 'active' => 'visits.*', 'can' => 'visits.manage', 'badge' => 'visits'],
    ['heading' => 'System'],
    ['label' => 'Administration', 'icon' => 'user-shield', 'children' => [
        ['label' => 'Users', 'route' => 'users.index', 'active' => 'users.*', 'can' => 'users.view'],
        ['label' => 'Roles', 'route' => 'roles.index', 'active' => 'roles.*', 'can' => 'users.view'],
        ['label' => 'Permissions', 'route' => 'permissions.index', 'can' => 'users.view'],
        ['label' => 'Audit Log', 'route' => 'audit.index', 'can' => 'audit.view'],
    ]],
    ['label' => 'Settings', 'icon' => 'gear', 'route' => 'settings.index', 'active' => 'settings.*', 'can' => 'settings.view'],
];
