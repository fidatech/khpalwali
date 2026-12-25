# Khpalwali (خپلولي)

A private register of families for tribes, villages and associations, by Fida Technologies: the families and
their members, the family tree, and how much help a family needs, checked by two people. Dari, Pashto and English.

Built from the foundation of fida-sarafi (tenants, sign-in, roles, audit log, layouts, backups). Every community
has its own address and its own database. The central panel at `/admin` opens and suspends communities; it shows
nothing of what they registered and has no way into them.

## Stage 1 (this version)

- **Register**: branches of the tribe and the branches under them, to any depth (one by one or a whole list at once), families, members, marriages. Doubles are found even when a name is spelled differently.
- **Tree of the tribe**: the tribe, its branches at every level, their families and the members, in one picture that can be searched, zoomed and saved.
- **Family tree**: made from father, mother and marriage; more generations load when they are opened.
- **Two people**: a record is verified by someone other than its writer. A change of what matters asks for a new look.
- **Need checks**: two visitors, separately. Same level twice: finished. Different levels: the shura decides, never
  someone who took part. Near relatives are refused. A level expires after six months. The points are in `app/Support/Need.php`.
- **Privacy**: phone numbers, addresses, private notes and visit reports are encrypted; every look at contacts is in the
  audit log, which holds no names or phone numbers of members. A woman's name is shown only when she agrees.
- **Roles**: Administrator, Shura Member, Coordinator, Family Representative (one branch), Field Staff (only their visits).
- **Dashboard** by branch, province and country.

Next: funds, accounts and sponsors; deliveries with proof; reports and public website; mobile app.

## Set up

PHP 8.3 with bcmath, MySQL 8 or MariaDB 10.11. No Node is needed.

```
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan app:create-admin
php artisan tenants:create mytribe --name="My Tribe"
php artisan demo:fill mytribe          # invented families; only for an empty community on a test machine
```

After every update: `php artisan migrate && php artisan tenants:migrate`. The database user must be allowed to create databases.

**Keep a copy of `APP_KEY` in a safe place.** Without it the encrypted phone numbers, addresses and reports cannot be read
again, not even from a backup. Keep it apart from the backups.

## Work on it

```
php artisan test
php tools/build-assets.php             # after a change of styles, scripts or icons
php tools/missing-words.php            # words that have no Dari or Pashto yet
```

No data of real people, passwords or keys in this repository.
