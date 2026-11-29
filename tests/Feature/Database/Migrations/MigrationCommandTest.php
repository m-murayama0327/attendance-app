<?php

namespace Tests\Feature\Database\Migrations;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationCommandTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * 全部のテーブルを消した空のデータベースで migrate --seed を動かすと、全部の up() と DatabaseSeeder の run() が成功で終わることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_migrate_seed_runs(): void
    {
        $this->artisan('db:wipe')->assertSuccessful();

        $this->artisan('migrate', ['--seed' => true])->assertSuccessful();
    }

    /**
     * 全部のマイグレーションを動かした後に migrate を動かすと、全部の up() が作ったアプリのテーブルがそろっていることを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_tables_exist(): void
    {
        $this->artisan('migrate')->assertSuccessful();

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertTrue(Schema::hasTable('failed_jobs'));
        $this->assertTrue(Schema::hasTable('personal_access_tokens'));
        $this->assertTrue(Schema::hasTable('attendance_records'));
        $this->assertTrue(Schema::hasTable('breaks'));
        $this->assertTrue(Schema::hasTable('applications'));
        $this->assertTrue(Schema::hasTable('proposal_breaks'));
        $this->assertTrue(Schema::hasTable('migrations'));
    }

    /**
     * 全部のマイグレーションを動かした後に自分たちの分だけを戻すと、自分たちの down() が自分たちのテーブルだけを消すことを確かめる。
     * 自分たちのマイグレーションは最後に動く4つのため、戻す数を4にする。
     *
     * @return void 返す値はない
     */
    public function test_rollback_removes_changes(): void
    {
        $this->artisan('migrate:rollback', ['--step' => 4])->assertSuccessful();

        $this->assertFalse(Schema::hasTable('attendance_records'));
        $this->assertFalse(Schema::hasTable('breaks'));
        $this->assertFalse(Schema::hasTable('applications'));
        $this->assertFalse(Schema::hasTable('proposal_breaks'));
        $this->assertTrue(Schema::hasTable('users'));
    }
}
