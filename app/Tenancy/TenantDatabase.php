<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Creates and removes the database of a community. */
class TenantDatabase
{
    public function __construct(private Tenancy $tenancy, private Cpanel $cpanel) {}

    public function create(string $name): void
    {
        $this->check($name);

        if ($this->driver() === 'sqlite') {
            $file = $this->tenancy->sqliteFile($name);
            if (! is_dir(dirname($file))) {
                mkdir(dirname($file), 0775, true);
            }
            if (is_file($file)) {
                throw new InvalidArgumentException("The database $name already exists.");
            }
            touch($file);

            return;
        }

        // made beforehand: it has to be there, and empty
        if (config('tenancy.databases_ready')) {
            $connection = DB::connection($this->tenancy->central());
            if ($connection->selectOne('select count(*) as n from information_schema.schemata where schema_name = ?', [$name])->n < 1) {
                throw new InvalidArgumentException("The database $name is not there yet. Create it first and give the MySQL user its rights.");
            }
            if ($connection->selectOne('select count(*) as n from information_schema.tables where table_schema = ?', [$name])->n > 0) {
                throw new InvalidArgumentException("The database $name already holds tables.");
            }

            return;
        }

        // cPanel hosting: the panel makes the database and gives the MySQL user of the system its rights on it
        if ($this->cpanel->enabled()) {
            $this->cpanel->createDatabase($name, (string) config('database.connections.'.$this->tenancy->central().'.username'));

            return;
        }

        DB::connection($this->tenancy->central())->statement("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    public function drop(string $name): void
    {
        $this->check($name);
        DB::purge('tenant');

        if ($this->driver() === 'sqlite') {
            $file = $this->tenancy->sqliteFile($name);
            if (is_file($file)) {
                unlink($file);
            }

            return;
        }

        // a database made by hand is also removed by hand
        if (config('tenancy.databases_ready')) {
            return;
        }

        if ($this->cpanel->enabled()) {
            try {
                $this->cpanel->dropDatabase($name);
            } catch (\RuntimeException $e) {
                // a database that is no longer there is already removed
                if (! preg_match('/does not exist|doesn.t exist|not exist|no such|unknown database/i', $e->getMessage())) {
                    throw $e;
                }
            }

            return;
        }

        DB::connection($this->tenancy->central())->statement("DROP DATABASE IF EXISTS `$name`");
    }

    private function driver(): string
    {
        return (string) config('database.connections.'.$this->tenancy->central().'.driver');
    }

    /** The name is written into the statement, so it may hold nothing but small letters, digits and "_". */
    private function check(string $name): void
    {
        if (! preg_match('/^[a-z0-9_]{1,60}$/', $name)) {
            throw new InvalidArgumentException('A database name may only have small letters, digits and "_".');
        }
    }
}
