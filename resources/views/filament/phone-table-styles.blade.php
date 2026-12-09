{{--
    Bảng trên điện thoại (< 768px), áp cho toàn panel. Đi kèm App\Filament\Support\PhoneTable:
    - .phone-only : dòng phụ dưới cột chính, chỉ hiện trên điện thoại.
    - .act-inline : nút rời trên dòng, ẩn trên điện thoại.
    - .act-more   : nút ⋮ 'Thao tác', dùng chung mọi màn hình.
    - .hide-phone : cột (th/td) của bảng HTML tự làm, ẩn trên điện thoại.
--}}
<style>
    .phone-only { display: none; }
    .act-inline { display: none !important; }
    .act-more { display: inline-flex !important; }
    :root:not(.dark) .fi-body { background:#f8f5ef; color:#25201e; }
    :root:not(.dark) .fi-sidebar { background:#fffdf9; border-right:1px solid #e8e2d9; }
    :root:not(.dark) .fi-sidebar-item.fi-active > a { background:#fbe7e7; }
    .fi-sidebar-item-label { text-wrap:balance; }
    .fi-main .fi-header-heading { letter-spacing:-.035em; }
    .fi-wi-stats-overview-stat { border-top:3px solid #af1928; }
    .fi-wi-stats-overview-stat-value { font-size:clamp(1.1rem,1.65vw,1.85rem); font-variant-numeric:tabular-nums; }
    .fi-ta-table .fi-ta-header-cell, .fi-ta-table .fi-ta-cell { padding-inline:.6rem; }
    .fi-ta-table .fi-ta-header-cell-label, .fi-ta-table .fi-ta-text-item-label { white-space:normal; }
    .fi-ta-table .fi-ta-text { font-size:.83rem; white-space:normal; }
    .fi-ta-table td, .fi-ta-table th { white-space:normal; }
    .fi-ta-table .fi-ta-text-description { white-space:normal; }
    .fi-ta-table .fi-ta-header-cell button { white-space:normal; }
    .fi-ta-table td:has(> .fi-ta-actions), .fi-ta-actions-header-cell {
        position:sticky; right:0; z-index:2; background:#fffdf9; box-shadow:-1px 0 #e7dfd4;
    }
    .dark .fi-ta-table td:has(> .fi-ta-actions), .dark .fi-ta-actions-header-cell { background:#222228; }
    .fi-ta-table .fi-badge, .fi-ta-table .fi-badge-label { white-space:normal; text-align:center; height:auto; }
    .fi-ta-table .fi-ta-text-item { min-width:0; }
    .fi-ta-table .fi-ta-cell:has(.fi-badge) { min-width:6rem; }
    .fi-ta-content-ctn { max-width:100%; }
    .fi-body :focus-visible { outline:2px solid #d3414b; outline-offset:2px; }

    @media (max-width: 767px) {
        .phone-only { display: block; font-size: 13px; line-height: 1.45; white-space: normal; min-width: 150px; }
        .act-inline { display: none !important; }
        .act-more { display: inline-flex !important; }
        .hide-phone { display: none !important; }

        /* Cột chính (ô có dòng phụ) được xuống dòng, để tên dài không đẩy bảng rộng quá màn hình. */
        .fi-ta-cell:has(.phone-only) { max-width: 50vw; }
        .fi-ta-cell:has(.phone-only) .fi-ta-text,
        .fi-ta-cell:has(.phone-only) .fi-ta-text-item,
        .fi-ta-cell:has(.phone-only) .fi-ta-text-item-label { white-space: normal; overflow-wrap: anywhere; }

        /* Tiêu đề cột dài (VD 'Giá theo bảng giá') được xuống dòng. */
        .fi-ta-header-cell { white-space: normal; }
        .fi-ta-header-cell .fi-ta-header-cell-label, .fi-ta-header-cell button { white-space: normal; text-align: inherit; }

        /* Ô tích chọn để xoá hàng loạt: ẩn trên điện thoại (dễ bấm nhầm, chiếm chỗ); máy tính vẫn có. */
        .fi-ta-selection-cell { display: none !important; }

        /* Nút chữ đơn lẻ trên dòng (VD 'Sửa'): chỉ còn biểu tượng; chữ vẫn còn cho trình đọc màn hình. */
        .fi-ta-actions .fi-ac-link-action { font-size: 0; gap: 0; }
        .fi-ta-actions .fi-ac-link-action > .fi-icon { width: 1.25rem; height: 1.25rem; }
    }
</style>
