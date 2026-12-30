<x-filament-panels::page>
    @php($rows = $this->getSuggestions())
    @php($canSeeCosts = \App\Models\User::currentCanSeeCosts())
    @php($manyBranches = \App\Models\Branch::isMultiple())

    <style>
        .ro-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .ro-table th, .ro-table td { padding: 8px 10px; border-bottom: 1px solid var(--gv-line); text-align: left; }
        .ro-table .num { text-align: right; white-space: nowrap; }
        .ro-toolbar { display: flex; gap: 12px; align-items: end; flex-wrap: wrap; margin-bottom: 12px; }
        .ro-muted { opacity: .65; font-size: 12px; }
        .ro-danger { color: var(--gv-danger); font-weight: 700; }
        @media (max-width: 767px) {
            .ro-table th, .ro-table td { padding: 8px 6px; }
            .ro-table th.num { white-space: normal; }
            .ro-table input[type="number"] { width: 64px; }
        }
    </style>

    <div class="ro-toolbar">
        <div>
            <label style="font-weight:600;display:block;margin-bottom:4px">Nhà cung cấp</label>
            <x-filament::input.wrapper style="min-width:240px">
                <x-filament::input.select wire:model="supplier_id">
                    <option value="">— Chọn NCC —</option>
                    @foreach (\App\Models\Supplier::query()->active()->orderBy('name')->get() as $supplier)
                        <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
        <x-filament::button wire:click="createDraftPo" wire:confirm="Tạo đơn mua nháp với các dòng đã chọn?">
            Tạo đơn mua nháp
        </x-filament::button>
        <span class="ro-muted">Đề xuất nhập = đủ để tồn khả dụng lên gấp đôi ngưỡng, trừ số đang đặt mua chưa về. Khả dụng = tồn kho trừ phần đang giữ cho xe.</span>
    </div>

    <x-filament::section>
        <div style="overflow-x:auto">
            <table class="ro-table">
                <thead>
                <tr>
                    <th></th>
                    <th class="hide-phone">SKU</th>
                    <th>Tên</th>
                    <th class="hide-phone">Nhóm</th>
                    <th class="num">Khả dụng</th>
                    <th class="num hide-phone">Ngưỡng</th>
                    <th class="hide-phone">Đang đặt</th>
                    <th class="num">Đề xuất nhập</th>
                    @if ($canSeeCosts)
                        <th class="num hide-phone">Giá vốn</th>
                    @endif
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr wire:key="part-{{ $row['part']->id }}">
                        <td>
                            <input type="checkbox" value="{{ $row['part']->id }}" wire:model="selected" aria-label="Chọn {{ $row['part']->name }}" @disabled($row['suggest_qty'] === 0)>
                        </td>
                        <td class="hide-phone">{{ $row['part']->sku }}</td>
                        <td>
                            {{ $row['part']->name }}@if ($manyBranches && $row['part']->branch) <span class="ro-muted">({{ $row['part']->branch->code }})</span>@endif

                            {{-- Điện thoại: SKU / nhóm / ngưỡng / giá vốn bị ẩn nên ghi gọn dưới tên. --}}
                            <span class="phone-only" style="opacity:.7">{{ collect([
                                $row['part']->sku,
                                $row['part']->category?->name,
                                'Ngưỡng '.$row['part']->min_stock_alert,
                                $row['incoming'] > 0 ? 'Đang đặt '.$row['incoming'].': '.implode(', ', $row['incoming_codes']) : null,
                                $canSeeCosts ? \App\Filament\Pages\ReorderSuggestions::money((float) $row['part']->cost_price) : null,
                            ])->filter()->implode(' · ') }}</span>
                        </td>
                        <td class="hide-phone">{{ $row['part']->category?->name }}</td>
                        <td class="num {{ $row['available'] <= 0 ? 'ro-danger' : '' }}">{{ $row['available'] }}</td>
                        <td class="num hide-phone">{{ $row['part']->min_stock_alert }}</td>
                        <td class="hide-phone">
                            @if ($row['incoming'] > 0)
                                {{ $row['incoming'] }}
                                <span class="ro-muted">{{ implode(', ', $row['incoming_codes']) }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="num">{{ $row['suggest_qty'] }}</td>
                        @if ($canSeeCosts)
                            <td class="num hide-phone">{{ \App\Filament\Pages\ReorderSuggestions::money((float) $row['part']->cost_price) }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="9" class="ro-muted">Không có mã dưới ngưỡng tồn.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
