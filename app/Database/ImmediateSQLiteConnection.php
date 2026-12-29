<?php

namespace App\Database;

use Illuminate\Database\SQLiteConnection;
use PDOException;

/**
 * SQLite chỉ lấy khóa ghi ở câu ghi đầu tiên. Hai người cùng mở transaction, cùng đọc rồi cùng ghi thì một người
 * bị từ chối ngay ("database is locked"), không được chờ. Lấy khóa ngay từ đầu thì người sau xếp hàng chờ.
 *
 * Laravel có sẵn 'transaction_mode' => 'IMMEDIATE' cho việc này nhưng chỉ có tác dụng từ PHP 8.4.
 */
class ImmediateSQLiteConnection extends SQLiteConnection
{
    protected function executeBeginTransactionStatement(): void
    {
        parent::executeBeginTransactionStatement();

        if (PHP_VERSION_ID >= 80400 || $this->getConfig('transaction_mode') !== 'IMMEDIATE') {
            return;
        }

        try {
            // Không đổi dòng nào, chỉ để SQLite cấp khóa ghi (chờ tối đa theo busy_timeout nếu người khác đang ghi).
            $this->getPdo()->exec('update sqlite_sequence set seq = seq where 0');
        } catch (PDOException $exception) {
            // Database chưa có bảng tự tăng nào (lần migrate đầu tiên): chạy như mặc định.
            if (! str_contains($exception->getMessage(), 'no such table')) {
                $this->getPdo()->rollBack();

                throw $exception;
            }
        }
    }
}
