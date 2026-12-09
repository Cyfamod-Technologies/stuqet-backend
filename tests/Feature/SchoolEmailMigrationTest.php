<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchoolEmailMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'school_email_migration_test', 'database.connections.school_email_migration_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::create('users', function (Blueprint $table) { $table->id(); });
        Schema::create('shops', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->text('business_info')->nullable(); });
        DB::table('users')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);
    }

    private function migration()
    {
        return require database_path('migrations/2026_12_09_000002_add_unique_school_email_to_users_table.php');
    }

    public function test_backfill_normalizes_school_email_and_preserves_verified_ownership(): void
    {
        DB::table('shops')->insert(['user_id' => 1, 'business_info' => json_encode(['school_email' => ' Student@SCHOOL.EDU.NG ', 'school_email_verified_at' => '2026-12-09T10:00:00+00:00'])]);
        $migration = $this->migration();
        $migration->up();
        $this->assertSame('student@school.edu.ng', DB::table('users')->where('id', 1)->value('school_email'));
        $this->assertNotNull(DB::table('users')->where('id', 1)->value('school_email_verified_at'));
        $this->assertNull(DB::table('users')->where('id', 2)->value('school_email'));
        DB::table('users')->whereIn('id', [2, 3])->update(['school_email' => null]);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'school_email'));
    }

    public function test_duplicate_legacy_owners_abort_before_schema_changes(): void
    {
        DB::table('shops')->insert([
            ['user_id' => 1, 'business_info' => json_encode(['school_email' => 'student@school.edu.ng'])],
            ['user_id' => 2, 'business_info' => json_encode(['school_email' => 'STUDENT@SCHOOL.EDU.NG'])],
        ]);
        try {
            $this->migration()->up();
            $this->fail('Duplicate legacy owners were silently accepted');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Resolve ownership', $error->getMessage());
            $this->assertFalse(Schema::hasColumn('users', 'school_email'));
        }
    }

    public function test_database_constraint_blocks_duplicate_school_email(): void
    {
        $this->migration()->up();
        DB::table('users')->where('id', 1)->update(['school_email' => 'student@school.edu.ng']);
        $this->expectException(QueryException::class);
        DB::table('users')->where('id', 2)->update(['school_email' => 'student@school.edu.ng']);
    }
}
