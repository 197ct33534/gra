<?php

namespace App\Services;

use App\Enums\CustomerType;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PartCategory;
use App\Support\CsvSpreadsheet;
use App\Support\VietnameseMoney;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogImportService
{
    /**
     * @return array{created: int, updated: int, skipped: int, errors: list<string>}
     */
    public function importCustomers(string $path): array
    {
        $rows = CsvSpreadsheet::readAssoc($path);
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $row) {
            $line = $row['_line'] ?? '?';

            try {
                $phone = $this->normalizePhone($row['phone'] ?? '');
                $name = trim((string) ($row['name'] ?? ''));

                if ($phone === '' || $name === '') {
                    throw new DomainException('Thiếu tên hoặc số điện thoại.');
                }

                if (! preg_match('/^(0|\+84)(3|5|7|8|9)\d{8}$/', $phone)) {
                    throw new DomainException('SĐT không hợp lệ: '.$phone);
                }

                // Chỉ ghi những ô có dữ liệu: cột thiếu hoặc để trống không được xóa thông tin đang có của khách.
                $payload = ['name' => $name];

                foreach (['email', 'address', 'tax_code'] as $field) {
                    if (filled($row[$field] ?? null)) {
                        $payload[$field] = trim((string) $row[$field]);
                    }
                }

                if (filled($row['customer_type'] ?? null)) {
                    $payload['customer_type'] = $this->parseCustomerType((string) $row['customer_type']);
                }

                // Hạn mức nợ là việc của chủ gara, nhập file cũng không đi vòng được.
                if (CustomerResource::canEditCreditLimit() && array_key_exists('credit_limit', $row) && trim((string) $row['credit_limit']) !== '') {
                    $payload['credit_limit'] = VietnameseMoney::parse($row['credit_limit']);
                }

                if (array_key_exists('payment_terms_days', $row) && trim((string) $row['payment_terms_days']) !== '') {
                    $payload['payment_terms_days'] = max(0, (int) $row['payment_terms_days']);
                }

                $existing = QuickReceptionService::findCustomer($phone);

                if ($existing instanceof Customer) {
                    $existing->fill($payload);
                    $existing->save();
                    $updated++;
                } else {
                    Customer::query()->create([
                        'customer_type' => CustomerType::Individual,
                        ...$payload,
                        'phone' => $phone,
                        'payment_terms_days' => $payload['payment_terms_days'] ?? 0,
                    ]);
                    $created++;
                }
            } catch (DomainException $e) {
                $skipped++;
                $errors[] = "Dòng {$line}: ".$e->getMessage();
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = "Dòng {$line}: ".$e->getMessage();
            }
        }

        return compact('created', 'updated', 'skipped', 'errors');
    }

    /**
     * @return array{created: int, updated: int, skipped: int, errors: list<string>}
     */
    public function importParts(string $path): array
    {
        $rows = CsvSpreadsheet::readAssoc($path);
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $seen = [];

        foreach ($rows as $row) {
            $line = $row['_line'] ?? '?';

            try {
                $sku = trim((string) ($row['sku'] ?? ''));

                if ($sku === '') {
                    throw new DomainException('Thiếu SKU.');
                }

                if (isset($seen[strtolower($sku)])) {
                    throw new DomainException("SKU {$sku} đã có ở dòng {$seen[strtolower($sku)]} của file.");
                }

                DB::transaction(function () use ($row, $sku, &$created, &$updated): void {
                    $payload = $this->partPayload($row);
                    $branchId = Part::defaultBranchIdForCurrentUser();
                    $existing = Part::findBySku($sku, $branchId);

                    if ($existing instanceof Part) {
                        // Không đè tồn kho khi cập nhật — tránh phá số kiểm kê.
                        $existing->fill($payload);
                        $existing->save();
                        $updated++;

                        return;
                    }

                    $missing = array_diff_key(['name' => 'tên phụ tùng', 'category_id' => 'nhóm phụ tùng', 'cost_price' => 'giá vốn', 'selling_price' => 'giá bán'], $payload);

                    if ($missing !== []) {
                        throw new DomainException('Mã mới còn thiếu '.implode(', ', $missing).'.');
                    }

                    app(InventoryService::class)->createPart([
                        'unit' => 'cái',
                        'min_stock_alert' => 5,
                        ...$payload,
                        'branch_id' => $branchId,
                        'sku' => $sku,
                        'stock_quantity' => filled($row['stock_quantity'] ?? null) ? $this->wholeNumber((string) $row['stock_quantity'], 'Tồn kho') : 0,
                        'reserved_quantity' => 0,
                    ], auth()->id());
                    $created++;
                });

                $seen[strtolower($sku)] = $line;
            } catch (DomainException $e) {
                $skipped++;
                $errors[] = "Dòng {$line}: ".$e->getMessage();
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = "Dòng {$line}: ".$e->getMessage();
            }
        }

        return compact('created', 'updated', 'skipped', 'errors');
    }

    /**
     * Chỉ lấy những ô có dữ liệu: cột thiếu hoặc để trống không được xóa thông tin đang có của mã.
     *
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function partPayload(array $row): array
    {
        $payload = [];

        foreach (['name', 'unit', 'oem_code', 'shelf_location'] as $field) {
            if (filled($row[$field] ?? null)) {
                $payload[$field] = trim((string) $row[$field]);
            }
        }

        foreach (['cost_price' => 'Giá vốn', 'selling_price' => 'Giá bán'] as $field => $label) {
            if (filled($row[$field] ?? null)) {
                $payload[$field] = $this->money((string) $row[$field], $label);
            }
        }

        foreach (['min_stock_alert' => 'Ngưỡng cảnh báo tồn', 'warranty_months' => 'Số tháng bảo hành', 'warranty_km' => 'Số km bảo hành'] as $field => $label) {
            if (filled($row[$field] ?? null)) {
                $payload[$field] = $this->wholeNumber((string) $row[$field], $label);
            }
        }

        if (filled($row['category'] ?? null)) {
            $payload['category_id'] = (PartCategory::findByName($row['category'])
                ?? PartCategory::query()->create(['name' => Str::squish((string) $row['category'])]))->id;
        }

        return $payload;
    }

    /**
     * "1.500.000", "1,500,000 đ", "1.500.000,00" → 1500000. Chữ và số âm thì báo lỗi, không đoán.
     */
    private function money(string $raw, string $label): int
    {
        $value = preg_replace('/\s|vnđ|vnd|đ|₫/iu', '', $raw) ?? '';

        if (preg_match('/^(\d+|\d{1,3}(?:[.,]\d{3})+)(?:[.,](\d{1,2}))?$/', $value, $matches) !== 1) {
            throw new DomainException("{$label} không đọc được: {$raw}.");
        }

        return (int) round((float) (preg_replace('/\D/', '', $matches[1]).'.'.($matches[2] ?? '0')));
    }

    /**
     * "12", "1.000", "12.0" → số nguyên. "2,5", "mười", "-3" thì báo lỗi.
     */
    private function wholeNumber(string $raw, string $label): int
    {
        $value = trim($raw);

        return match (1) {
            preg_match('/^\d{1,3}([.,]\d{3})+$/', $value) => (int) preg_replace('/\D/', '', $value),
            preg_match('/^\d{1,9}([.,]0{1,2})?$/', $value) => (int) $value,
            default => throw new DomainException("{$label} phải là số nguyên, không âm: {$raw}."),
        };
    }

    /**
     * @return list<string>
     */
    public function customerTemplateHeaders(): array
    {
        return ['name', 'phone', 'email', 'address', 'customer_type', 'tax_code', 'credit_limit', 'payment_terms_days'];
    }

    /**
     * @return list<string>
     */
    public function partTemplateHeaders(): array
    {
        return [
            'sku', 'name', 'category', 'unit', 'cost_price', 'selling_price',
            'stock_quantity', 'min_stock_alert', 'oem_code', 'shelf_location',
            'warranty_months', 'warranty_km',
        ];
    }

    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[\s.\-]/', '', trim($phone)) ?? '';

        if (str_starts_with($phone, '84') && strlen($phone) === 11) {
            $phone = '0'.substr($phone, 2);
        }

        if (str_starts_with($phone, '+84')) {
            $phone = '0'.substr($phone, 3);
        }

        // Excel coi số điện thoại là con số nên bỏ mất số 0 đầu.
        if (preg_match('/^[35789]\d{8}$/', $phone) === 1) {
            $phone = '0'.$phone;
        }

        return $phone;
    }

    private function parseCustomerType(string $raw): CustomerType
    {
        // Nhận cả chữ có dấu như trên màn hình: "Doanh nghiệp", "Cá nhân", "Công ty".
        $normalized = str_replace([' ', '-'], '_', mb_strtolower(Str::ascii(trim($raw))));

        return match (true) {
            in_array($normalized, ['company', 'doanh_nghiep', 'dn', 'cty', 'cong_ty'], true) => CustomerType::Company,
            in_array($normalized, ['individual', 'ca_nhan', 'cn', 'khach_le', ''], true) => CustomerType::Individual,
            default => throw new DomainException('Loại khách không hợp lệ: '.$raw),
        };
    }
}
