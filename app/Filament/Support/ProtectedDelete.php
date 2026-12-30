<?php

namespace App\Filament\Support;

use App\Models\WorkOrder;
use App\Services\WarrantyService;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Nút xóa trong admin: bản ghi đã gắn chứng từ (khóa ngoại restrict) thì báo lý do thay vì lỗi 500.
 */
class ProtectedDelete
{
    public static function register(): void
    {
        DeleteAction::configureUsing(fn (DeleteAction $action): DeleteAction => $action
            ->using(fn (Model $record): bool => self::delete($record))
            ->failureNotificationTitle('Không xóa được vì đã có dữ liệu liên quan')
            ->failureNotificationBody(fn (?Model $record): string => self::blocker($record) ?? 'Bản ghi này đã gắn với chứng từ hoặc giao dịch nên phải giữ lại để đối chiếu.'));

        DeleteBulkAction::configureUsing(fn (DeleteBulkAction $action): DeleteBulkAction => $action
            ->using(function (DeleteBulkAction $action, iterable $records): void {
                foreach ($records as $record) {
                    $blocker = self::blocker($record);

                    if ($blocker !== null) {
                        $action->reportBulkProcessingFailure('blocked_'.$record->getKey(), $blocker);

                        continue;
                    }

                    self::delete($record) || $action->reportBulkProcessingFailure(
                        'linked_records',
                        fn (int $failureCount): string => "{$failureCount} mục đã gắn với chứng từ hoặc giao dịch nên không xóa được.",
                    );
                }
            }));
    }

    /**
     * Trả về false nếu còn dữ liệu liên quan chặn xóa.
     */
    public static function delete(Model $record): bool
    {
        if (self::blocker($record) !== null) {
            return false;
        }

        DB::beginTransaction();

        try {
            // Lệnh bảo hành lập nhầm: trả thẻ về còn hiệu lực trước. Không xóa được lệnh thì phần này cũng hoàn tác.
            if ($record instanceof WorkOrder) {
                app(WarrantyService::class)->releaseClaim($record);
            }

            // Phải hỏi database trước: medialibrary xóa file ảnh ngay ở sự kiện "deleting",
            // nên gọi $record->delete() rồi mới bị khóa ngoại chặn là mất ảnh vĩnh viễn.
            $deleted = ! self::isReferenced($record) && (bool) $record->delete();
            $deleted ? DB::commit() : DB::rollBack();

            return $deleted;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Lý do model tự khai không cho xóa (hàm deleteBlocker), dùng khi database không có khóa ngoại để chặn.
     */
    private static function blocker(?Model $record): ?string
    {
        return $record !== null && method_exists($record, 'deleteBlocker') ? $record->deleteBlocker() : null;
    }

    private static function isReferenced(Model $record): bool
    {
        DB::beginTransaction();

        try {
            // Xóa thử không qua sự kiện model, luôn hoàn tác.
            $record->newQueryWithoutScopes()->whereKey($record->getKey())->toBase()->delete();

            return false;
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }

            return true;
        } finally {
            DB::rollBack();
        }
    }
}
