<x-filament-panels::page>
    @php($transfers = $this->getTransfers())

    <style>
        .st-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .st-table th, .st-table td { padding: 8px 10px; border-bottom: 1px solid var(--gv-line); text-align: left; }
        .st-form { display: grid; gap: 12px; margin-bottom: 16px; }
        .st-row { display: flex; gap: 12px; flex-wrap: wrap; align-items: end; }
        .st-muted { opacity: .65; font-size: 12px; }
        .st-lines { display: grid; gap: 8px; }
    </style>

    <x-filament::section>
        <x-slot name="heading">Tạo phiếu chuyển (nháp)</x-slot>
        <div class="st-form">
            <div class="st-row">
                <div>
                    <label style="font-weight:600;display:block;margin-bottom:4px">Từ chi nhánh</label>
                    <x-filament::input.wrapper style="min-width:200px">
                        <x-filament::input.select wire:model.live="from_branch_id">
                            @foreach ($this->branchOptions() as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div>
                    <label style="font-weight:600;display:block;margin-bottom:4px">Đến chi nhánh</label>
                    <x-filament::input.wrapper style="min-width:200px">
                        <x-filament::input.select wire:model="to_branch_id">
                            <option value="">— Chọn —</option>
                            @foreach ($this->branchOptions() as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            </div>

            <div class="st-lines">
                <div style="font-weight:600">Dòng phụ tùng</div>
                @foreach ($lines as $index => $line)
                    <div class="st-row" wire:key="line-{{ $index }}">
                        <x-filament::input.wrapper style="min-width:min(320px,100%);flex:1">
                            <x-filament::input.select wire:model="lines.{{ $index }}.part_id">
                                <option value="">— Chọn phụ tùng —</option>
                                @foreach ($this->partOptions() as $id => $label)
                                    <option value="{{ $id }}">{{ $label }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        <x-filament::input.wrapper style="width:100px">
                            <x-filament::input type="number" min="1" step="1" aria-label="Số lượng" wire:model="lines.{{ $index }}.quantity" />
                        </x-filament::input.wrapper>
                        @if (count($lines) > 1)
                            <x-filament::button type="button" color="gray" size="sm" wire:click="removeLine({{ $index }})">Bỏ dòng</x-filament::button>
                        @endif
                    </div>
                @endforeach
                <x-filament::button type="button" color="gray" size="sm" wire:click="addLine">
                    Thêm dòng
                </x-filament::button>
            </div>

            <div>
                <label style="font-weight:600;display:block;margin-bottom:4px">Ghi chú</label>
                <x-filament::input.wrapper>
                    <x-filament::input type="text" wire:model="notes" />
                </x-filament::input.wrapper>
            </div>

            <div>
                <x-filament::button wire:click="createDraft" wire:confirm="Tạo phiếu chuyển nháp?">
                    Tạo phiếu nháp
                </x-filament::button>
            </div>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Phiếu gần đây</x-slot>
        <div style="overflow-x:auto">
            <table class="st-table">
                <thead>
                <tr>
                    <th>Mã</th>
                    <th>Từ → Đến</th>
                    <th class="hide-phone">Phụ tùng</th>
                    <th class="hide-phone">Trạng thái</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($transfers as $transfer)
                    @php($items = $transfer->items->map(fn ($item) => $item->quantity.' × '.$item->part?->sku.' '.$item->part?->name))
                    @php($when = ($transfer->completed_at ?? $transfer->created_at)?->timezone((string) config('garage.timezone'))->format('d/m/Y H:i'))
                    <tr wire:key="transfer-{{ $transfer->id }}">
                        <td>
                            {{ $transfer->code }}
                            <div class="st-muted">{{ $when }}</div>
                            {{-- Điện thoại: phụ tùng / trạng thái bị ẩn nên ghi gọn dưới mã. --}}
                            <span class="phone-only" style="opacity:.7">{{ \App\Filament\Pages\StockTransfers::statusLabel($transfer->status) }} · {{ $items->implode('; ') }}{{ filled($transfer->notes) ? ' · '.$transfer->notes : '' }}</span>
                        </td>
                        <td>{{ $transfer->fromBranch?->code }} → {{ $transfer->toBranch?->code }}</td>
                        <td class="hide-phone">
                            @foreach ($items as $label)
                                <div>{{ $label }}</div>
                            @endforeach
                            @if (filled($transfer->notes))
                                <div class="st-muted">{{ $transfer->notes }}</div>
                            @endif
                        </td>
                        <td class="hide-phone">{{ \App\Filament\Pages\StockTransfers::statusLabel($transfer->status) }}</td>
                        <td>
                            @if ($transfer->status === \App\Enums\StockTransferStatus::Draft)
                                <x-filament::button size="sm" color="success"
                                    wire:click="completeTransfer({{ $transfer->id }})"
                                    wire:confirm="Hoàn tất chuyển kho {{ $transfer->code }}?">
                                    Hoàn tất
                                </x-filament::button>
                                <x-filament::button size="sm" color="gray"
                                    wire:click="cancelTransfer({{ $transfer->id }})"
                                    wire:confirm="Hủy phiếu {{ $transfer->code }}? Tồn kho không đổi.">
                                    Hủy phiếu
                                </x-filament::button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="st-muted">Chưa có phiếu chuyển.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
