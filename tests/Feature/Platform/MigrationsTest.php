<?php

namespace Tests\Feature\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Every migration can be undone and done again (on SQLite here, and on
 * MySQL/MariaDB in CI): the rollback plan of a release depends on it.
 */
class MigrationsTest extends TestCase
{
    public function test_all_migrations_roll_back_and_run_again(): void
    {
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $tables = count($this->tables());

        $this->artisan('migrate:reset', ['--force' => true])->assertSuccessful();
        $this->assertSame(['migrations'], $this->tables(), 'only the migrations table is left');

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertSame($tables, count($this->tables()));
    }

    /** @return list<string> tables of this database only (MySQL lists every database the user can see) */
    private function tables(): array
    {
        $db = DB::connection();
        $schema = $db->getDriverName() === 'sqlite' ? null : $db->getDatabaseName();

        return array_values(Schema::getTableListing($schema, false));
    }
}
