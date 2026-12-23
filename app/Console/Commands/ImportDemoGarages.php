<?php

namespace App\Console\Commands;

use App\Support\DemoGarage;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Đọc danh sách gara (xuất từ Google Maps) để tạo bản website xem thử mang tên từng gara. */
class ImportDemoGarages extends Command
{
    protected $signature = 'garage:demo-import {file : File Excel có cột "Tên trên Google Maps"}';

    protected $description = 'Tạo bản website xem thử theo tên từng gara từ file Excel';

    private const DAYS = ['Thứ Hai' => 'Thứ 2', 'Thứ Ba' => 'Thứ 3', 'Thứ Tư' => 'Thứ 4', 'Thứ Năm' => 'Thứ 5', 'Thứ Sáu' => 'Thứ 6', 'Thứ Bảy' => 'Thứ 7', 'Chủ Nhật' => 'Chủ nhật'];

    /** Chữ trong tên gara → nhóm dịch vụ chắc chắn gara có làm. */
    private const SERVICE_HINTS = [
        'aircon' => 'điện lạnh|máy lạnh|điều h[oò][aà]',
        'tires' => 'lốp|vỏ xe|cân chỉnh|thước lái|mâm',
        'detailing' => 'rửa xe|chăm sóc|detailing|ceramic|spa',
        'accessories' => 'phụ kiện|nội thất|đồ chơi|độ xe|nâng cấp',
        'rescue' => 'cứu hộ|lưu động',
        'insurance' => 'bảo hiểm',
    ];

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (! is_file($path)) {
            $this->error("Không thấy file: {$path}");

            return self::FAILURE;
        }

        $sheet = IOFactory::load($path)->getSheet(0);
        [$headerRow, $columns] = $this->findHeader($sheet);
        if (! $headerRow) {
            $this->error('File không có cột "Tên trên Google Maps".');

            return self::FAILURE;
        }

        $previous = DemoGarage::all();
        $garages = [];
        $count = 0;
        for ($row = $headerRow + 1; $row <= $sheet->getHighestDataRow(); $row++) {
            $get = fn (string $title): string => isset($columns[$title])
                ? trim((string) \Normalizer::normalize((string) $sheet->getCell($columns[$title].$row)->getValue()))
                : '';
            $link = fn (string $title): string => isset($columns[$title])
                ? (string) $sheet->getCell($columns[$title].$row)->getHyperlink()->getUrl()
                : '';

            $fullName = preg_replace('/\s+/u', ' ', $get('Tên trên Google Maps'));
            if ($fullName === '') {
                continue;
            }
            $province = $get('Tỉnh / thành hiện hành');
            $name = self::shortName($fullName, $province);
            $address = self::cleanAddress($get('Địa chỉ trên Google Maps'));
            // Địa chỉ trên Maps nhiều khi chỉ có số nhà, tên đường: thêm tỉnh cho khách dễ nhận ra.
            if ($address !== '' && $province !== '' && ! str_contains($address, ',') && mb_stripos($address, $province) === false) {
                $address .= ', '.$province;
            }
            $maps = $link('Google Maps') ?: 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($fullName.' '.$get('Địa chỉ trên Google Maps'));
            // Mã lấy từ tên gốc và địa điểm nên nhập lại file không làm hỏng link đã gửi hay thư mục ảnh.
            $slug = trim(Str::limit(Str::slug($fullName), 40, ''), '-').'-'.substr(sha1($maps), 0, 6);

            $garages[$slug] = [
                'name' => $name,
                'full_name' => $fullName,
                'province' => $province ?: $get('Khu vực theo địa giới cũ'),
                'address' => $address,
                'phone' => self::cleanPhone($get('Điện thoại')),
                'hours' => self::hours(array_map($get, array_keys(self::DAYS))),
                'maps' => $maps,
                'website' => $link('Website / mạng xã hội') ?: $get('Website / mạng xã hội'),
                'services' => self::services($fullName),
            ];
            // Tên đã sửa tay bằng garage:demo-rename thì giữ lại.
            if (isset($previous[$slug]['custom_name'])) {
                $garages[$slug]['name'] = $garages[$slug]['custom_name'] = $previous[$slug]['custom_name'];
            }
            $count++;
        }

        DemoGarage::save($garages);
        $this->info("Đã tạo {$count} bản xem thử. Mở danh sách tại ".url('/demo-gara').' (cần đăng nhập).');

        return self::SUCCESS;
    }

    /** @return array{int, array<string, string>} */
    private function findHeader(Worksheet $sheet): array
    {
        foreach ($sheet->getRowIterator(1, 15) as $row) {
            $columns = [];
            foreach ($row->getCellIterator() as $cell) {
                if (filled($cell->getValue())) {
                    $columns[trim((string) $cell->getValue())] = $cell->getColumn();
                }
            }
            if (isset($columns['Tên trên Google Maps'])) {
                return [$row->getRowIndex(), $columns];
            }
        }

        return [0, []];
    }

    /** Chỉ giữ đoạn có tên riêng, bỏ phần quảng cáo và địa danh thêm vào trên Google Maps. Không chắc thì giữ nguyên. */
    public static function shortName(string $name, string $province = ''): string
    {
        if (mb_strlen($name) <= 26) {
            return $name;
        }
        $generic = 'gara|garage|garaoto|ga ra|xưởng|trung tâm|dịch vụ|công ty|cổ phần|tnhh|tm|dv|sửa chữa|sữa chữa|sửa xe|sửa|chữa|bảo dưỡng|bảo trì|đồng sơn|cứu hộ|giao thông|lưu động|rửa xe|chuyên|ô ?tô|oto|auto|car|services?|totalenergies|quartz|xe|hơi|máy|điện|lạnh|gầm|và|uy tín|24h|24|7|tp|tỉnh|\d+'
            .($province !== '' ? '|'.preg_quote($province, '/') : '');
        foreach (preg_split('/\s*[|(),;:_\/]\s*|\s+\.\s*|\s+[-–—]\s*|\s*[-–—]\s+/u', $name) as $part) {
            $ownWords = preg_replace(["/\b({$generic})\b/iu", '/[^\p{L}]+/u'], '', $part);
            if (mb_strlen($ownWords) >= 2) {
                return trim($part);
            }
        }

        return $name;
    }

    public static function cleanAddress(string $address): string
    {
        $address = preg_replace('/^[23456789CFGHJMPQRVWX]{4,8}\+[23456789CFGHJMPQRVWX]{2,3},?\s*/u', '', $address);

        return trim(preg_replace(['/,?\s*(Vietnam|Việt Nam)\s*$/iu', '/\s+\d{5,6}(?=\s*(,|$))/u'], '', $address), " ,");
    }

    /** "+84 909 912 538" → "0909 912 538" */
    public static function cleanPhone(string $phone): string
    {
        return trim(preg_replace('/^\+84\s*/', '0', $phone));
    }

    /** Gộp các ngày liền nhau cùng giờ: "Thứ 2 – Thứ 7: 08:00–17:00". */
    public static function hours(array $days): string
    {
        $labels = array_values(self::DAYS);
        if (count(array_filter($days, 'filled')) < 7) {
            return '';
        }
        if (count(array_unique($days)) === 1) {
            return $days[0] === '24h' ? 'Mở cửa 24/24, cả tuần' : 'Hằng ngày: '.$days[0];
        }
        $parts = [];
        for ($i = 0; $i < 7; $i = $j) {
            for ($j = $i + 1; $j < 7 && $days[$j] === $days[$i]; $j++);
            if ($days[$i] !== 'Đóng cửa') {
                $time = $days[$i] === '24h' ? '24/24' : $days[$i];
                $parts[] = $labels[$i].($j - $i > 1 ? ' – '.$labels[$j - 1] : '').': '.$time;
            }
        }

        return implode(' · ', $parts);
    }

    /** @return list<string> */
    public static function services(string $name): array
    {
        $found = array_keys(array_filter(self::SERVICE_HINTS, fn (string $hint): bool => (bool) preg_match("/{$hint}/iu", $name)));

        return ['maintenance', 'repair', ...$found, 'bodywork'];
    }
}
