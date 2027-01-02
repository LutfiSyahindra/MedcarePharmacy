<style>
    .purchase-history-entry { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 22px 24px; margin-bottom: 24px; border: 1px solid #c8e5dd; border-radius: 16px; background: #edf7f4; }
    .purchase-history-entry > div { min-width: 0; }
    .purchase-history-entry h5 { margin: 0 0 7px; color: #07675e; font-size: 1rem; font-weight: 800; }
    .purchase-history-entry p { margin: 0; color: #526f70; font-size: .8rem; line-height: 1.6; }
    .purchase-history-entry .btn { flex-shrink: 0; min-height: 44px; }
    .medicine-purchase-history {
        width: min(920px, calc(100% - 32px));
        height: min(780px, calc(100vh - 32px));
        height: min(780px, calc(100dvh - 32px));
        max-width: none;
        max-height: calc(100vh - 32px);
        max-height: calc(100dvh - 32px);
        padding: 0;
        margin: auto;
        border: 1px solid #dce6e6;
        border-radius: 20px;
        color: #183b3c;
        background: #f5f8f8;
        box-shadow: 0 24px 80px #112f3940;
        overflow: hidden;
    }
    .medicine-purchase-history[open] { display: flex; flex-direction: column; }
    .medicine-purchase-history::backdrop { background: #102e3e80; }
    .medicine-history-header { display: flex; justify-content: space-between; gap: 16px; padding: 22px 24px; background: #fff; border-bottom: 1px solid #dce6e6; flex-shrink: 0; }
    .medicine-history-header > div { min-width: 0; }
    .medicine-history-header h5 { margin: 8px 0 4px; font-size: 1.2rem; font-weight: 800; overflow-wrap: anywhere; }
    .medicine-history-header .btn-close { flex-shrink: 0; padding: 12px; }
    .medicine-history-eyebrow { color: #087e73; font-size: .76rem; font-weight: 700; }
    .medicine-history-code { color: #667e80; font-size: .78rem; overflow-wrap: anywhere; }
    .medicine-history-tools { padding: 14px 24px; flex-shrink: 0; border-bottom: 1px solid #dce6e6; background: #fff; }
    .medicine-history-tools label { display: block; margin-bottom: 7px; font-size: .78rem; font-weight: 700; }
    .medicine-history-search-controls { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; align-items: end; gap: 12px; }
    .medicine-history-filter { min-width: 0; }
    .medicine-history-filter .select2-container { width: 100% !important; max-width: 100%; }
    #medicinePurchaseHistory .select2-selection--single { height: 44px; min-height: 44px; border: 1px solid #dce6e6; border-radius: 8px; background: #fff; }
    #medicinePurchaseHistory .select2-selection--single .select2-selection__rendered { padding-left: 12px; padding-right: 34px; line-height: 42px; font-size: .8rem; color: #183b3c; }
    #medicinePurchaseHistory .select2-selection--single .select2-selection__arrow { height: 42px; right: 6px; }
    #medicinePurchaseHistory .select2-container--focus .select2-selection--single { border-color: #087e73; box-shadow: 0 0 0 3px #087e731a; }
    #medicinePurchaseHistory .select2-dropdown { border-color: #dce6e6; border-radius: 8px; overflow: hidden; box-shadow: 0 12px 30px #112f3926; font-size: .8rem; }
    #medicinePurchaseHistory .select2-search--dropdown { padding: 8px; }
    #medicinePurchaseHistory .select2-search__field { min-height: 40px; border: 1px solid #dce6e6; border-radius: 6px; padding: 8px; }
    #medicinePurchaseHistory .select2-results__options { max-height: min(220px, 30dvh); }
    #medicinePurchaseHistory .select2-results__option { min-height: 40px; padding: 10px 12px; overflow-wrap: anywhere; }
    #medicinePurchaseHistory .select2-results__option--highlighted[aria-selected] { background: #087e73; color: #fff; }
    .medicine-history-search-controls .btn { min-height: 44px; }
    #showAllMedicineHistory { margin-top: 6px; min-height: 44px; padding: 8px 0; font-size: .8rem; }
    .medicine-history-body { flex: 1; padding: 18px 24px 24px; overflow-y: auto; overscroll-behavior: contain; min-height: 0; }
    .medicine-history-hint { margin: 0 0 18px; color: #667e80; font-size: .8rem; line-height: 1.6; }
    .medicine-history-status:not(:empty) { padding: 28px 16px; text-align: center; color: #667e80; }
    .medicine-history-list { display: grid; gap: 16px; }
    .medicine-history-card { background: #fff; border: 1px solid #dce6e6; border-radius: 14px; padding: 18px; min-width: 0; }
    .medicine-history-card.is-selected { border-color: #087e73; box-shadow: 0 0 0 1px #087e73; }
    .medicine-history-pick { display: flex; align-items: center; gap: 9px; min-height: 40px; margin-bottom: 12px; color: #087e73; font-size: .8rem; font-weight: 700; cursor: pointer; }
    .medicine-history-pick .form-check-input { flex-shrink: 0; margin: 0; width: 19px; height: 19px; }
    .medicine-history-pick:has(input:disabled) { color: #667e80; cursor: default; }
    .medicine-history-pick input:checked { background-color: #087e73; border-color: #087e73; }
    .medicine-history-card-heading { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 16px; }
    .medicine-history-card-heading h6 { margin: 0 0 4px; font-size: .95rem; font-weight: 800; overflow-wrap: anywhere; }
    .medicine-history-card-heading small { display: block; color: #667e80; font-size: .75rem; overflow-wrap: anywhere; }
    .medicine-history-supplier { margin-top: 10px; font-size: .82rem; font-weight: 700; color: #087e73; overflow-wrap: anywhere; }
    .medicine-history-card-heading > div { min-width: 0; }
    .medicine-history-date { flex-shrink: 0; color: #087e73; background: #ebf6f3; padding: 5px 8px; border-radius: 6px; font-size: .72rem; font-weight: 700; }
    .medicine-history-prices { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin: 0; }
    .medicine-history-prices > div { min-width: 0; padding: 12px; border: 1px solid #e4ebeb; border-radius: 10px; }
    .medicine-history-prices dt { color: #667e80; font-size: .72rem; font-weight: 500; margin-bottom: 7px; overflow-wrap: anywhere; }
    .medicine-history-prices dd { margin: 0; font-size: 1rem; font-weight: 800; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
    .medicine-history-prices small { display: block; font-size: .72rem; color: #667e80; margin-top: 5px; font-weight: 500; overflow-wrap: anywhere; }
    .medicine-history-prices .medicine-history-net { background: #ebf6f3; border-color: #c8e5dd; color: #07675e; }
    .medicine-history-discounts { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 14px 0 10px; font-size: .75rem; }
    .medicine-history-discounts > span { color: #667e80; }
    .medicine-history-discounts b { background: #f0f4f7; border-radius: 5px; padding: 4px 8px; font-weight: 700; }
    .medicine-history-discounts small { color: #667e80; }
    .medicine-history-documents { margin-top: 12px; }
    .medicine-history-documents summary { cursor: pointer; font-size: .75rem; color: #667e80; min-height: 32px; padding: 6px 0; }
    .medicine-history-documents dl { display: grid; grid-template-columns: 120px minmax(0, 1fr); gap: 6px 12px; margin: 8px 0 0; font-size: .75rem; }
    .medicine-history-documents dt { font-weight: 500; color: #667e80; }
    .medicine-history-documents dd { margin: 0; overflow-wrap: anywhere; }
    .medicine-history-order-tools { display: flex; align-items: center; flex-shrink: 0; gap: 10px; padding: 12px 24px; border-top: 1px solid #dce6e6; background: #edf7f4; }
    .medicine-history-order-summary { flex: 1; min-width: 0; font-size: .78rem; font-weight: 700; overflow-wrap: anywhere; }
    .medicine-history-order-summary span { display: block; }
    #medicineHistoryOrderError:not(:empty) { margin-top: 5px; font-weight: 500; }
    .medicine-history-order-tools .btn { flex-shrink: 0; min-height: 44px; }
    .medicine-history-footer { display: flex; align-items: center; flex-shrink: 0; gap: 12px; padding: 14px 24px; border-top: 1px solid #dce6e6; background: #fff; }
    .medicine-history-footer > span { margin-right: auto; font-size: .75rem; color: #667e80; }
    .medicine-history-pagination { display: flex; gap: 10px; align-items: center; font-size: .75rem; }
    .medicine-history-footer .btn { min-height: 44px; }
    .purchase-open-history { display: inline-flex; align-items: center; gap: 5px; min-height: 36px; font-size: .75rem; margin-top: 7px; }
    @media (max-width: 767.98px) {
        .purchase-history-entry { align-items: stretch; flex-direction: column; padding: 18px; gap: 14px; }
        .purchase-history-entry .btn { width: 100%; white-space: normal; }
    }
    @media (max-width: 575.98px) {
        .medicine-purchase-history { width: 100%; height: 100%; max-height: 100vh; max-height: 100dvh; border: 0; border-radius: 0; }
        .medicine-history-header { padding: max(16px, env(safe-area-inset-top)) 16px 14px; }
        .medicine-history-header h5 { font-size: 1.1rem; }
        .medicine-history-tools { padding: 12px; }
        .medicine-history-search-controls { grid-template-columns: minmax(0, 1fr); gap: 10px; }
        #medicinePurchaseHistory .select2-selection--single .select2-selection__rendered,
        #medicinePurchaseHistory .select2-search__field { font-size: 16px; }
        .medicine-history-body { padding: 14px 12px 20px; }
        .medicine-history-hint { font-size: .75rem; }
        .medicine-history-card { padding: 14px; }
        .medicine-history-card-heading { flex-direction: column-reverse; gap: 9px; margin-bottom: 12px; }
        .medicine-history-prices { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .medicine-history-prices > div { padding: 10px; }
        .medicine-history-prices dd { font-size: .92rem; }
        .medicine-history-prices .medicine-history-net { grid-column: 1 / -1; }
        .medicine-history-documents dl { grid-template-columns: 90px minmax(0, 1fr); }
        .medicine-history-order-tools { flex-wrap: wrap; padding: 10px 12px; gap: 8px; }
        .medicine-history-order-summary { flex-basis: 100%; }
        .medicine-history-order-tools .btn { flex: 1; white-space: normal; }
        .medicine-history-footer { flex-wrap: wrap; padding: 12px 16px max(12px, env(safe-area-inset-bottom)); gap: 8px; }
        .medicine-history-footer > span { flex-basis: 100%; }
        .medicine-history-pagination { margin-right: auto; }
        .purchase-open-history { min-height: 44px; }
    }
</style>
