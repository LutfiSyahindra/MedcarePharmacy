<style>
    .purchase-type-modal .modal-dialog { max-width: 860px; }
    .purchase-type-modal .modal-content { border: 0; border-radius: 24px; overflow: hidden; box-shadow: 0 28px 80px rgba(15, 32, 65, .24); }
    .purchase-type-modal .purchase-type-header { position: relative; align-items: flex-start; padding: 30px 32px; border: 0; color: #fff; background: radial-gradient(ellipse at top right, #28557b 0, transparent 65%), #142d4e; }
    .purchase-type-eyebrow { display: inline-flex; align-items: center; gap: 8px; margin-bottom: 14px; color: #a8d5f3; font-size: 11px; font-weight: 700; letter-spacing: 1.6px; }
    .purchase-type-header h2 { margin: 0 24px 10px 0; color: #fff; font-size: 25px; font-weight: 700; line-height: 1.35; }
    .purchase-type-header p { max-width: 610px; margin: 0; color: #d1deec; font-size: 13px; line-height: 1.7; }
    .purchase-type-header .btn-close { flex-shrink: 0; margin: 0 0 0 12px; }
    .purchase-type-modal .purchase-type-body { padding: 28px 32px 20px; background: #f7f9fc; }
    .purchase-type-options { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
    .purchase-type-option { --type-color: #2563b0; --type-soft: #eaf2fd; display: flex; flex-direction: column; align-items: flex-start; min-width: 0; padding: 24px; border: 1px solid #dce4ee; border-radius: 18px; background: #fff; color: #243950; text-align: left; transition: border-color .18s, box-shadow .18s, transform .18s; }
    .purchase-type-option.is-urgent { --type-color: #af6510; --type-soft: #fff3df; }
    .purchase-type-option:hover, .purchase-type-option:focus-visible { border-color: var(--type-color); box-shadow: 0 10px 26px rgba(20, 45, 78, .1); transform: translateY(-3px); }
    .purchase-type-option:focus-visible { outline: 3px solid var(--type-color); outline-offset: 3px; }
    .purchase-type-icon { display: grid; place-items: center; width: 52px; height: 52px; margin-bottom: 20px; border-radius: 15px; background: var(--type-soft); color: var(--type-color); font-size: 28px; }
    .purchase-type-source { margin-bottom: 8px; color: var(--type-color); font-size: 10px; font-weight: 700; letter-spacing: .8px; line-height: 1.5; }
    .purchase-type-option > strong { margin-bottom: 12px; color: #172e49; font-size: 21px; line-height: 1.3; }
    .purchase-type-description { margin-bottom: 18px; color: #56687c; font-size: 13px; line-height: 1.8; }
    .purchase-type-example { display: flex; align-items: flex-start; gap: 7px; width: 100%; margin-top: auto; padding: 12px; border-radius: 10px; background: var(--type-soft); color: #536173; font-size: 11px; line-height: 1.65; }
    .purchase-type-example i { color: var(--type-color); font-size: 16px; }
    .purchase-type-action { display: flex; align-items: center; justify-content: space-between; gap: 12px; width: 100%; margin-top: 20px; padding-top: 18px; border-top: 1px solid #edf0f5; color: var(--type-color); font-size: 12px; font-weight: 700; }
    .purchase-type-action i { font-size: 19px; }
    .purchase-type-footnote { display: flex; align-items: flex-start; justify-content: center; gap: 7px; margin: 20px 0 0; color: #6b7c90; font-size: 11px; line-height: 1.6; }
    .purchase-type-modal .purchase-type-footer { justify-content: space-between; padding: 16px 32px; border-top: 1px solid #e8edf4; }
    .purchase-type-footer > span { color: #718095; font-size: 12px; }
    .purchase-source-notice { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; padding: 12px 15px; border: 1px solid #dae7f6; border-radius: 12px; background: #f0f6fd; color: #275a91; font-size: 12px; line-height: 1.6; }
    .purchase-source-notice.is-urgent { border-color: #f4dfbc; background: #fff8ec; color: #925710; }
    .purchase-source-notice > i { font-size: 23px; }
    .purchase-source-notice strong { display: block; }
    .purchase-urgent-badge { display: inline-flex; align-items: center; gap: 4px; margin-top: 5px; padding: 3px 7px; border-radius: 6px; background: #fff3df; color: #925710; font-size: 10px; font-weight: 600; line-height: 1.5; }
    .purchase-kind-filter-group { border-bottom: 1px solid var(--purchase-border); }
    @media (min-width: 576px) and (max-height: 800px) {
        .purchase-type-modal .purchase-type-header { padding: 22px 28px; }
        .purchase-type-eyebrow { margin-bottom: 10px; }
        .purchase-type-header h2 { font-size: 23px; margin-bottom: 7px; }
        .purchase-type-modal .purchase-type-body { padding: 20px 28px 14px; }
        .purchase-type-option { padding: 18px 20px; }
        .purchase-type-icon { width: 44px; height: 44px; margin-bottom: 12px; font-size: 25px; }
        .purchase-type-option > strong { font-size: 20px; margin-bottom: 9px; }
        .purchase-type-description { margin-bottom: 12px; line-height: 1.65; }
        .purchase-type-example { padding: 9px 10px; }
        .purchase-type-action { margin-top: 14px; padding-top: 12px; }
        .purchase-type-footnote { margin-top: 14px; }
        .purchase-type-modal .purchase-type-footer { padding: 12px 28px; }
    }
    @media (max-width: 575.98px) {
        .purchase-type-modal .modal-dialog { margin: 12px; }
        .purchase-type-modal .modal-content { border-radius: 18px; }
        .purchase-type-modal .purchase-type-header { padding: 24px 20px; }
        .purchase-type-header h2 { font-size: 21px; }
        .purchase-type-modal .purchase-type-body { padding: 20px; }
        .purchase-type-options { grid-template-columns: 1fr; gap: 14px; }
        .purchase-type-option { padding: 20px; }
        .purchase-type-icon { width: 44px; height: 44px; margin-bottom: 14px; font-size: 25px; }
        .purchase-type-option > strong { font-size: 20px; }
        .purchase-type-modal .purchase-type-footer { padding: 12px 20px; }
        .purchase-type-footer > span { max-width: 65%; font-size: 11px; }
    }
    @media (prefers-reduced-motion: reduce) {
        .purchase-type-option { transition: none; }
        .purchase-type-option:hover, .purchase-type-option:focus-visible { transform: none; }
    }
</style>
