<x-filament-panels::page>
    @php
        $jobs = $this->getJobs();
        $tz = config('garage.timezone');
    @endphp

    <style>
        .mj-card { border: 1px solid var(--gv-line); border-radius: 12px; padding: 14px 16px; margin-bottom: 10px; }
        .mj-row { display: flex; justify-content: space-between; gap: 12px; align-items: center; flex-wrap: wrap; }
        .mj-code { font-weight: 700; font-size: 1.05rem; }
        .mj-muted { color: var(--gv-muted); font-size: 13px; }
        .mj-late { color: var(--gv-danger); font-weight: 700; }
        .mj-waiting { color: #c2570c; font-weight: 700; }
        .mj-lines { display: grid; gap: 4px; margin: 6px 0 0 18px; list-style: disc; }
        .mj-pending { display: inline-block; margin-left: 6px; border-radius: 6px; padding: 1px 8px; background: #fff1e0; color: #9a3d06; font-size: 12px; font-weight: 700; }
        .mj-moves { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 12px; }
        /* Thợ bấm bằng ngón tay, nhiều khi đeo găng: nút cao từ 44px và cách nhau. */
        .mj-card .fi-btn { min-height: 44px; padding-inline: 16px; }
        .mj-bay { display: inline-block; border: 1px solid var(--gv-line); border-radius: 6px; padding: 2px 8px; font-size: 12px; }
    </style>

    @include('filament.partials.workshop-realtime')
    <div wire:poll.60s style="display: none"></div>

    @forelse ($jobs as $order)
        @php($late = $order->promised_at && $order->promised_at->isPast())
        <div class="mj-card" data-job="{{ $order->code }}">
            <div class="mj-row">
                <div>
                    <div class="mj-code">{{ $order->code }} — {{ $order->vehicle?->license_plate }}</div>
                    <div class="mj-muted">
                        @if (\App\Services\WorkshopBoardService::columnFor($order) === \App\Services\WorkshopBoardService::WAITING_PARTS)
                            <span class="mj-waiting">Chờ phụ tùng</span>
                        @else
                            {{ $order->status->getLabel() }}
                        @endif
                        @if($order->lift_bay)
                            · <span class="mj-bay">{{ $order->lift_bay }}</span>
                        @endif
                        @if($order->promised_at)
                            · hẹn
                            <span class="{{ $late ? 'mj-late' : '' }}">
                                {{ $order->promised_at->timezone($tz)->format('H:i d/m/Y') }}
                            </span>
                        @endif
                    </div>
                    <div class="mj-muted">{{ $order->vehicle?->customer?->name }} · {{ \Illuminate\Support\Str::limit($order->customer_request, 80) }}</div>
                </div>
                <x-filament::button tag="a" :href="$this->orderUrl($order)" size="sm">
                    Mở lệnh
                </x-filament::button>
            </div>
            <p class="mj-muted">ODO {{ number_format($order->reception_odo, 0, ',', '.') }} km · {{ $order->lift_bay ?: 'Chưa xếp cầu' }}</p>
            @unless ($order->status->stockIsCommitted())
                <p class="mj-waiting">Khách chưa duyệt báo giá: chỉ kiểm tra, chưa sửa.</p>
            @endunless
            <ul class="mj-lines">
                @foreach ($this->lines($order) as $line)
                    <li>{{ $line['label'] }}@if ($line['pending'])<span class="mj-pending">Phát sinh, chờ khách duyệt</span>@endif</li>
                @endforeach
            </ul>
            @if ($moves = $this->moves($order))
                <div class="mj-moves">
                    @foreach ($moves as $column => $label)
                        <x-filament::button :color="$label === 'Bắt đầu sửa' ? 'primary' : 'gray'" wire:click="moveJob({{ $order->id }}, '{{ $column }}')" wire:confirm="{{ $label === 'Bắt đầu sửa' ? 'Bắt đầu sửa xe này?' : 'Chuyển lệnh sang '.$label.'?' }}">{{ $label }}</x-filament::button>
                    @endforeach
                </div>
            @endif
        </div>
    @empty
        <x-filament::section>
            <p class="mj-muted">Không có việc đang mở.</p>
        </x-filament::section>
    @endforelse
</x-filament-panels::page>
