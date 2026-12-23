<?php

namespace App\Console\Commands;

use App\Support\DemoGarage;
use Illuminate\Console\Command;

/** Sửa tên hiện trên bản xem thử của một gara khi tên trong file Excel sai hoặc là tiếng Anh. */
class RenameDemoGarage extends Command
{
    protected $signature = 'garage:demo-rename {gara : Mã gara, phần sau ?gara= trong link} {name : Tên muốn hiện}';

    protected $description = 'Sửa tên gara trên bản website xem thử, giữ nguyên link và không mất khi nhập lại Excel';

    public function handle(): int
    {
        $garages = DemoGarage::all();
        $slug = (string) $this->argument('gara');
        $name = trim((string) \Normalizer::normalize((string) $this->argument('name')));
        if (! isset($garages[$slug]) || $name === '') {
            $this->error($name === '' ? 'Chưa nhập tên mới.' : "Không có gara nào mang mã: {$slug}");

            return self::FAILURE;
        }

        $old = $garages[$slug]['name'];
        $garages[$slug]['name'] = $garages[$slug]['custom_name'] = $name;
        DemoGarage::save($garages);
        $this->info("Đã đổi \"{$old}\" thành \"{$name}\".");

        return self::SUCCESS;
    }
}
