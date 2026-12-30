<div class="report-actions">
    <x-filament::button wire:click="exportExcel" wire:loading.attr="disabled" icon="heroicon-o-arrow-down-tray">Xuất Excel</x-filament::button>
    <x-filament::button color="gray" onclick="window.print()" icon="heroicon-o-printer">In báo cáo</x-filament::button>
</div>
<style>
    .report-actions { display:flex; flex-wrap:wrap; gap:.65rem }
    .report-scroll { overflow-x:auto }
    .report-table { width:100%; border-collapse:collapse; font-size:14px; font-variant-numeric:tabular-nums }
    .report-table th,.report-table td { text-align:left; padding:12px; vertical-align:top; border-bottom:1px solid var(--gv-line) }
    .report-table th { background:var(--gv-sunken); font-weight:600 }
    .report-table .num { text-align:right; white-space:nowrap }
    .report-table small { display:block; margin-top:4px; opacity:.75; line-height:1.45 }
    @media (max-width:767px) {
        .report-table { font-size:13px }
        .report-table th,.report-table td { padding:8px 5px }
        .report-table .phone-only { min-width:0; overflow-wrap:anywhere }
    }
    @media print {
        @page { size:A4 landscape; margin:12mm }
        .fi-sidebar,.fi-topbar-ctn,.fi-topbar,.fi-breadcrumbs,.fi-btn,.report-actions,.report-filter,.fi-modal,.fi-no,.report-edit { display:none!important }
        .fi-main-ctn,.fi-main { padding:0!important; margin:0!important; max-width:none!important; width:100%!important }
        .fi-main * { overflow:visible!important; box-shadow:none!important; color:black!important }
        .fi-main .hide-phone { display:table-cell!important }
        .fi-main table th,.fi-main table td { padding:6px; font-size:10pt }
        tr { break-inside:avoid }
        thead { display:table-header-group }
    }
</style>
