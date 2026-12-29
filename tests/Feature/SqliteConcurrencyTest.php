<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\TestCase;

/**
 * Hai người cùng lưu trên SQLite: người sau phải chờ, không được nhận lỗi "database is locked" (PCL BDP-C21).
 */
class SqliteConcurrencyTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = (string) tempnam(sys_get_temp_dir(), 'gara-lock-');
        config(['database.connections.lock_test' => [...config('database.connections.sqlite'), 'url' => null, 'database' => $this->file]]);
        DB::connection('lock_test')->statement('create table cars (id integer primary key autoincrement, bay text)');
        DB::connection('lock_test')->table('cars')->insert(['bay' => 'Cầu 1']);
    }

    protected function tearDown(): void
    {
        DB::purge('lock_test');
        @unlink($this->file);
        parent::tearDown();
    }

    private function otherUserCanWrite(): bool
    {
        $other = new PDO('sqlite:'.$this->file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 0]);

        try {
            $other->exec('begin immediate');
            $other->exec('rollback');

            return true;
        } catch (PDOException) {
            return false;
        }
    }

    public function test_transaction_takes_the_write_lock_before_reading(): void
    {
        $connection = DB::connection('lock_test');

        $connection->transaction(function () use ($connection): void {
            // Mới đọc, chưa ghi: người khác đã phải chờ, nên lúc mình ghi không thể bị từ chối.
            $connection->table('cars')->get();
            $this->assertFalse($this->otherUserCanWrite());
            $connection->transaction(fn (): int => $connection->table('cars')->update(['bay' => 'Cầu 2']));
        });

        $this->assertTrue($this->otherUserCanWrite());
        $this->assertSame('Cầu 2', $connection->table('cars')->value('bay'));
    }

    public function test_rolled_back_transaction_releases_the_lock(): void
    {
        $connection = DB::connection('lock_test');
        $connection->beginTransaction();
        $connection->table('cars')->update(['bay' => 'Cầu 9']);
        $connection->rollBack();

        $this->assertTrue($this->otherUserCanWrite());
        $this->assertSame('Cầu 1', $connection->table('cars')->value('bay'));
    }

    public function test_transaction_works_on_a_database_without_tables_yet(): void
    {
        $connection = DB::connection('lock_test');
        $connection->statement('drop table cars');
        config(['database.connections.lock_empty' => [...config('database.connections.lock_test'), 'database' => ':memory:']]);

        $this->assertSame(1, DB::connection('lock_empty')->transaction(fn (): int => (int) DB::connection('lock_empty')->scalar('select 1')));
    }
}
