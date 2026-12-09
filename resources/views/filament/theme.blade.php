{{-- The approved design's look for every admin screen. Loaded after Filament's own styles. --}}
<link rel="stylesheet" href="https://fonts.bunny.net/css?family=fraunces:600&display=swap">
<style>
    .fi-body { background: #F7F1E8; color: #1C1A17; }
    .fi-header-heading { font-family: 'Fraunces', Georgia, serif; font-size: 30px; line-height: 1.2; font-weight: 600; letter-spacing: 0; color: #1C1A17; }
    .fi-header-subheading { margin-top: 2px; font-size: 14px; color: #5C5348; }
    .fi-main { padding-inline: 28px; }
    .fi-page-header-main-ctn { padding-block: 20px 28px; row-gap: 22px; }
    .fi-section, .fi-ta-ctn { border-radius: 16px; box-shadow: none; border: 1px solid #EADFCF; --tw-ring-shadow: 0 0 #0000; }
    .fi-btn.fi-color-primary:not(.fi-outlined) { background: #E85D2A; color: #1C1A17; font-weight: 700; border-radius: 12px; }
    .fi-btn.fi-color-primary:not(.fi-outlined):hover { background: #F0763F; }

    /* Sidebar */
    .fi-sidebar.fi-main-sidebar { background: #FFFFFF; border-inline-end: 1px solid #EADFCF; }
    .fi-sidebar-header-ctn, .fi-sidebar-header { background: #FFFFFF; box-shadow: none; --tw-ring-shadow: 0 0 #0000; }
    .fi-sidebar-header { height: auto; padding: 20px 22px 12px; }
    .fi-sidebar-nav { padding: 8px 14px 16px; row-gap: 16px; scrollbar-gutter: auto; scrollbar-width: thin; }
    .fi-sidebar-nav-groups { margin-inline: 0; row-gap: 4px; }
    .fi-sidebar-item-btn { min-height: 46px; padding: 0 14px; gap: 12px; border-radius: 12px; }
    .fi-sidebar-item-label { font-size: 15px; font-weight: 500; color: #3E362E; }
    .fi-sidebar-item-icon { width: 20px; height: 20px; color: #5C5348; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: #FBE3D6; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label { color: #1C1A17; font-weight: 700; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-icon { color: #B8431A; }
    .fi-sidebar-sub-group-items .fi-sidebar-item-btn { min-height: 38px; }
    .fi-sidebar-sub-group-items .fi-sidebar-item-label { font-size: 14px; }
    .fi-sidebar-footer { margin: 0; padding: 10px 14px 16px; border: none; }

    .eh-brand { display: flex; align-items: center; gap: 10px; text-align: start; }
    .eh-brand > span { display: flex; flex-direction: column; line-height: 1.3; }
    .eh-brand b { font-family: 'Fraunces', Georgia, serif; font-size: 21px; font-weight: 600; color: #1C1A17; }
    .eh-brand small { font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; color: #8F3212; }
    .eh-links { margin-top: auto; padding-top: 16px; border-top: 1px solid #EADFCF; display: flex; flex-direction: column; gap: 4px; }
    .eh-links a { display: flex; align-items: center; min-height: 40px; padding: 0 14px; border-radius: 10px; font-size: 14px; font-weight: 700; color: #1C1A17; }
    .eh-links a:hover { background: #FBF6EF; }

    /* Overview */
    .eh-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; }
    .eh-chips { display: flex; gap: 8px; }
    .eh-chip { min-height: 40px; padding: 0 14px; border-radius: 999px; font-size: 14px; font-weight: 700; white-space: nowrap; cursor: pointer; background: #FFFFFF; color: #1C1A17; border: 1.5px solid #DCCFBD; }
    .eh-chip[aria-pressed='true'] { background: #1C1A17; color: #F7F1E8; border-color: #1C1A17; }
    .eh-overview { display: flex; flex-direction: column; gap: 16px; font-variant-numeric: tabular-nums; }
    .eh-card { min-width: 0; background: #FFFFFF; border: 1px solid #EADFCF; border-radius: 16px; padding: 18px; display: flex; flex-direction: column; gap: 12px; }
    .eh-card h2 { font-size: 16px; font-weight: 700; }
    .eh-note { font-size: 13px; color: #5C5348; }
    .eh-up { font-weight: 700; color: #2F6B1A; }
    .eh-down { font-weight: 700; color: #A3261B; }
    .eh-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; }
    .eh-kpi-label { font-size: 13px; font-weight: 700; color: #5C5348; }
    .eh-kpi-value { font-size: 30px; font-weight: 700; line-height: 1.1; }
    .eh-row { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; }
    @media (min-width: 1200px) {
        .eh-row-sales { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); }
        .eh-row-detail { grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr) minmax(0, 0.9fr); }
    }

    .eh-chart { display: flex; gap: 10px; height: 230px; }
    .eh-axis { display: flex; flex-direction: column; justify-content: space-between; min-width: 44px; padding-bottom: 22px; text-align: end; font-size: 12px; color: #6B5F52; }
    .eh-plot { flex: 1; min-width: 0; display: flex; flex-direction: column; }
    .eh-bars { flex: 1; display: flex; gap: 4px; border-bottom: 1px solid #CDBFAB; background: linear-gradient(#EFE7DB, #EFE7DB) 0 0 / 100% 1px no-repeat, linear-gradient(#EFE7DB, #EFE7DB) 0 50% / 100% 1px no-repeat; }
    .eh-bar { position: relative; flex: 1; min-width: 0; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; cursor: default; }
    .eh-bar-fill { width: 80%; max-width: 56px; border-radius: 4px 4px 0 0; background: #C24A1C; }
    .eh-bar:is(:hover, :focus-visible) .eh-bar-fill { background: #8F3212; }
    .eh-tip { display: none; position: absolute; left: 50%; transform: translateX(-50%); z-index: 2; flex-direction: column; gap: 2px; padding: 8px 10px; border-radius: 10px; background: #1C1A17; color: #F7F1E8; font-size: 12px; white-space: nowrap; pointer-events: none; }
    .eh-bar:is(:hover, :focus-visible) .eh-tip { display: flex; }
    .eh-ticks { display: flex; gap: 4px; height: 22px; align-items: flex-end; font-size: 12px; color: #6B5F52; }
    .eh-ticks span { flex: 1; min-width: 0; display: flex; justify-content: center; white-space: nowrap; }

    .eh-mix-bar { display: flex; gap: 2px; height: 28px; border-radius: 6px; overflow: hidden; background: #F7F1E8; }
    .eh-mix li { display: flex; align-items: center; gap: 10px; padding: 10px 0; border-bottom: 1px solid #F0E6D8; font-size: 14px; }
    .eh-dot { width: 12px; height: 12px; border-radius: 3px; }
    .eh-amount { min-width: 76px; text-align: end; color: #5C5348; }

    .eh-best { display: flex; flex-direction: column; gap: 4px; font-size: 14px; }
    .eh-best > div:first-child { display: flex; justify-content: space-between; gap: 8px; }
    .eh-best strong { white-space: nowrap; }
    .eh-rank { color: #6B5F52; }
    .eh-track { height: 12px; border-radius: 0 4px 4px 0; background: #F7F1E8; }
    .eh-track div { height: 12px; border-radius: 0 4px 4px 0; background: #C24A1C; }

    .eh-heat { display: grid; gap: 3px; font-size: 11px; color: #6B5F52; }
    .eh-hour { text-align: center; }
    .eh-day { display: flex; align-items: center; font-size: 12px; font-weight: 700; color: #5C5348; }
    .eh-heat button { height: 30px; border-radius: 4px; cursor: default; }
    .eh-heat button:is(:hover, :focus-visible) { outline: 2px solid #1C1A17; outline-offset: 1px; }
    .eh-legend { display: flex; align-items: center; gap: 8px; font-size: 12px; color: #6B5F52; }
    .eh-legend div { flex: 1; display: flex; gap: 2px; border-radius: 4px; overflow: hidden; }
    .eh-legend div span { flex: 1; height: 10px; }

    .eh-attention { background: #1C1A17; border-color: #1C1A17; color: #F7F1E8; }
    .eh-attention h2 { color: #F2B441; }
    .eh-attention > div { display: flex; flex-direction: column; gap: 8px; padding: 12px; border-radius: 12px; background: #24211D; font-size: 14px; line-height: 1.4; }
    .eh-attention a { align-self: flex-start; display: inline-flex; align-items: center; min-height: 36px; padding: 0 14px; border-radius: 999px; background: #E85D2A; color: #1C1A17; font-size: 13px; font-weight: 700; }
    /* Customers */
    .cu { display: flex; align-items: flex-start; gap: 16px; font-variant-numeric: tabular-nums; }
    .cu-list { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 12px; }
    .cu-top { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
    .cu-search { flex: 1 1 260px; display: flex; align-items: center; gap: 8px; height: 46px; padding: 0 14px; background: #FFFFFF; border: 1.5px solid #D9CCB9; border-radius: 12px; }
    .cu-search:focus-within { border-color: #E85D2A; }
    .cu-search input { flex: 1; min-width: 0; border: none; outline: none; background: transparent; font-size: 15px; }
    .cu-table { background: #FFFFFF; border: 1px solid #EADFCF; border-radius: 16px; overflow: hidden; }
    .cu-row { display: grid; grid-template-columns: minmax(0, 1.7fr) 64px 92px 72px minmax(0, 0.8fr); gap: 12px; align-items: center; width: 100%; min-height: 64px; padding: 8px 16px; border-bottom: 1px solid #F0E6D8; text-align: start; font-size: 14px; }
    button.cu-row { cursor: pointer; }
    button.cu-row:hover { background: #FBF6EF; }
    button.cu-row[aria-pressed='true'] { background: #FBE3D6; }
    .cu-head { min-height: 0; padding: 10px 16px; font-size: 12px; font-weight: 700; color: #6B5F52; text-transform: uppercase; letter-spacing: 0.8px; }
    .cu-who { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .cu-name { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
    .cu-name b { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cu-avatar { width: 38px; height: 38px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: #EFE4D4; color: #7A4B06; font-weight: 700; font-size: 13px; }
    .cu-avatar-big { width: 52px; height: 52px; background: #F2B441; color: #1C1A17; font-size: 16px; }
    .cu-tag { padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; white-space: nowrap; background: #EFE4D4; color: #5C5348; }
    .cu-tag[data-tag='VIP'] { background: #FBEBD0; color: #7A4B06; }
    .cu-tag[data-tag='New'] { background: #E3F0D8; color: #2F5214; }
    .cu-tag[data-tag='Allergy'] { background: #FBE3D6; color: #7A1F15; }
    .cu-tag[data-tag='Blocked'] { background: #1C1A17; color: #F7F1E8; }
    .cu-mobile { display: none; }
    .cu-panel { width: 430px; flex-shrink: 0; position: sticky; top: 20px; max-height: calc(100vh - 40px); overflow-y: auto; scrollbar-width: thin; scrollbar-color: #CDBFAB transparent; background: #FFFFFF; border: 1px solid #EADFCF; border-radius: 16px; padding: 18px; display: flex; flex-direction: column; gap: 16px; }
    .cu-panel > * { flex-shrink: 0; }
    .cu-title { font-family: 'Fraunces', Georgia, serif; font-size: 22px; line-height: 1.25; font-weight: 600; overflow-wrap: anywhere; }
    .cu-close { width: 36px; height: 36px; flex-shrink: 0; border-radius: 50%; border: 1px solid #DCCFBD; cursor: pointer; }
    .cu-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
    .cu-stats div { display: flex; flex-direction: column; gap: 2px; padding: 10px; border-radius: 12px; background: #F7F1E8; }
    .cu-stats span { font-size: 12px; color: #5C5348; }
    .cu-form { display: flex; flex-direction: column; gap: 12px; }
    .cu-form label { display: flex; flex-direction: column; gap: 6px; font-size: 14px; font-weight: 700; }
    .cu-form small { font-size: 12px; font-weight: 400; color: #6B5F52; }
    .cu-input { width: 100%; min-width: 0; min-height: 44px; padding: 10px 12px; border-radius: 10px; border: 1.5px solid #D9CCB9; background-color: #FFFFFF; font-size: 14px; font-weight: 400; }
    .cu-input[aria-invalid] { border-color: #A3261B; }
    .cu-error { font-size: 13px; color: #A3261B; }
    .cu-block { display: flex; flex-direction: column; gap: 6px; font-size: 14px; }
    .cu-panel h3 { font-size: 14px; font-weight: 700; }
    .cu-order { display: flex; justify-content: space-between; gap: 8px; padding: 6px 0; border-bottom: 1px solid #F0E6D8; }
    .cu-none { color: #5C5348; }
    .cu-points { display: flex; flex-direction: column; gap: 10px; padding: 14px; border-radius: 14px; background: #F7F1E8; }
    .cu-btn { min-height: 40px; padding: 0 14px; border-radius: 10px; border: 1.5px solid #DCCFBD; background: #FFFFFF; font-size: 14px; font-weight: 700; cursor: pointer; }
    .cu-dark { background: #1C1A17; border-color: #1C1A17; color: #F7F1E8; }
    .cu-red { background: #A3261B; border-color: #A3261B; color: #FFFFFF; }
    .cu-actions { display: flex; flex-direction: column; gap: 10px; padding-top: 14px; border-top: 1px solid #F0E6D8; }
    .cu-confirm { display: flex; flex-direction: column; gap: 8px; padding: 12px; border-radius: 12px; background: #FBE3D6; font-size: 14px; }
    .cu-confirm div { display: flex; gap: 8px; }
    .cu-request { padding: 10px 12px; border-radius: 10px; background: #FBEBD0; color: #4A3A1E; font-size: 13px; }
    @media (max-width: 1199px) {
        .cu-open .cu-list { display: none; }
        .cu-panel { width: 100%; position: static; max-height: none; }
    }
    @media (max-width: 767px) {
        .cu-head { display: none; }
        .cu-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .cu-who { grid-column: 1 / -1; }
        .cu-mobile { display: inline; margin-inline-end: 6px; color: #6B5F52; }
    }

    /* Loyalty */
    .lo { display: flex; flex-direction: column; gap: 16px; font-variant-numeric: tabular-nums; }
    .lo-cols { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; align-items: start; }
    @media (min-width: 1100px) { .lo-cols { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .lo-col { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
    .lo-line { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
    .lo-two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .lo-field { display: flex; flex-direction: column; gap: 6px; font-size: 14px; font-weight: 500; }
    .lo-small { font-size: 12px; font-weight: 400; color: #6B5F52; }
    .lo-switch { position: relative; width: 52px; height: 30px; flex-shrink: 0; border-radius: 999px; cursor: pointer; background: #CDBFAB; }
    .lo-switch span { position: absolute; top: 3px; left: 3px; width: 24px; height: 24px; border-radius: 50%; background: #FFFFFF; transition: left 0.15s; }
    .lo-switch[aria-checked='true'] { background: #2F5214; }
    .lo-switch[aria-checked='true'] span { left: 25px; }
    .lo-numbers { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
    .lo-numbers div { display: flex; flex-direction: column; gap: 2px; padding: 14px; background: #FFFFFF; border: 1px solid #EADFCF; border-radius: 14px; }
    .lo-numbers b { font-size: 20px; }
    .lo-numbers span { font-size: 13px; color: #5C5348; }
    .lo-reward { display: grid; grid-template-columns: minmax(64px, 96px) minmax(0, 1fr) minmax(64px, 96px) 36px; gap: 8px; align-items: center; }
    .lo-reward-head { font-size: 12px; font-weight: 700; color: #6B5F52; text-transform: uppercase; letter-spacing: 0.8px; }
    .lo-remove { width: 36px; height: 36px; border-radius: 10px; border: 1px solid #DCCFBD; background: #FFFFFF; color: #A3261B; font-size: 16px; cursor: pointer; }
    .lo-preview { display: flex; flex-direction: column; gap: 10px; padding: 16px; border: 1.5px dashed #CDBFAB; border-radius: 16px; }
    .lo-preview-label { font-size: 12px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; color: #8F3212; }
    .lo-preview > div { display: flex; flex-direction: column; gap: 10px; padding: 18px; border-radius: 16px; background: #1C1A17; color: #F7F1E8; }
    .lo-points { font-family: 'Fraunces', Georgia, serif; font-size: 34px; line-height: 1.2; font-weight: 600; color: #F2B441; }
    .lo-bar { height: 8px; border-radius: 999px; background: #3A352F; overflow: hidden; }
    .lo-bar div { height: 100%; border-radius: 999px; background: #F2B441; }
    .lo-save { position: sticky; bottom: 0; z-index: 5; display: flex; flex-wrap: wrap; align-items: center; gap: 12px 16px; margin: 0 -28px -28px; padding: 14px 28px; background: #FFFFFF; border-top: 1px solid #EADFCF; }
    .lo-submit { min-height: 46px; padding: 0 22px; border-color: #E85D2A; border-radius: 12px; background: #E85D2A; font-size: 15px; }
    :is(.lo-switch, .lo-remove):focus-visible { outline: 3px solid #E85D2A; outline-offset: 2px; }

    /* Hours & delivery */
    .op-day { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; min-height: 52px; padding: 5px 0; border-bottom: 1px solid #F0E6D8; font-size: 14px; color: #6B5F52; }
    .op-day b { width: 88px; color: #1C1A17; }
    .op-day .cu-input { width: auto; min-height: 40px; padding-block: 6px; }
    .op-holiday { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; min-height: 48px; border-bottom: 1px solid #F0E6D8; font-size: 14px; }
    .op-link { min-height: 36px; font-size: 14px; font-weight: 700; color: #B8431A; cursor: pointer; }
    .op-group { display: flex; flex-direction: column; gap: 6px; font-size: 14px; font-weight: 500; }
    .op-stepper { display: flex; align-items: center; gap: 4px; padding: 2px; border: 1px solid #DCCFBD; border-radius: 999px; }
    .op-stepper strong { min-width: 28px; text-align: center; }
    .op-stepper button { width: 36px; height: 36px; border-radius: 50%; background: #F7F1E8; font-size: 18px; font-weight: 700; cursor: pointer; }
    .op-stepper button:last-child { background: #1C1A17; color: #F7F1E8; }
    .op-large { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 10px; align-items: start; }
    .op-band { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 36px; gap: 8px; align-items: center; }
    .op-three { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; align-items: start; }
    :is(.op-link, .op-stepper button):focus-visible { outline: 3px solid #E85D2A; outline-offset: 2px; }

    /* Deals */
    .dl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 290px), 1fr)); gap: 16px; font-variant-numeric: tabular-nums; }
    .dl-card { display: flex; flex-direction: column; overflow: hidden; background: #FFFFFF; border: 1px solid #EADFCF; border-radius: 18px; }
    .dl-photo { position: relative; height: 150px; background: #EFE4D4; }
    .dl-photo img { width: 100%; height: 100%; object-fit: cover; }
    .dl-status { position: absolute; top: 12px; left: 12px; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #FBEBD0; color: #7A4B06; }
    .dl-live { background: #E3F0D8; color: #2F5214; }
    .dl-body { flex: 1; display: flex; flex-direction: column; gap: 8px; padding: 16px; }
    .dl-name { font-family: 'Fraunces', Georgia, serif; font-size: 20px; line-height: 1.25; }
    .dl-layer { position: fixed; inset: 0; z-index: 40; }
    .dl-shade { position: absolute; inset: 0; width: 100%; background: rgba(20, 18, 16, 0.45); }
    .dl-panel { position: absolute; inset-block: 0; right: 0; width: min(560px, 100%); display: flex; flex-direction: column; background: #FFFFFF; font-variant-numeric: tabular-nums; }
    .dl-top { display: flex; align-items: center; justify-content: space-between; padding: 18px 22px; border-bottom: 1px solid #EADFCF; }
    .dl-fields { flex: 1; min-height: 0; overflow-y: auto; scrollbar-width: thin; display: flex; flex-direction: column; gap: 16px; padding: 18px 22px; }
    .dl-fields > * { flex-shrink: 0; }
    .dl-thumb { width: 96px; height: 72px; flex-shrink: 0; border-radius: 12px; object-fit: cover; }
    .dl-item { display: grid; grid-template-columns: minmax(0, 1fr) auto 36px; gap: 8px; align-items: center; }
    .dl-sum { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; padding: 12px 14px; border-radius: 12px; background: #F7F1E8; font-weight: 400; }
    .dl-check { display: flex; align-items: center; gap: 10px; min-height: 36px; font-weight: 400; cursor: pointer; }
    .dl-check input { width: 18px; height: 18px; accent-color: #E85D2A; }
    .dl-foot { display: flex; flex-wrap: wrap; gap: 10px; padding: 14px 22px; border-top: 1px solid #EADFCF; }

    /* Menu, and the tabs it shares with Deals & promos */
    .mn-top { display: flex; flex-direction: column; gap: 14px; }
    .mn-tabs { display: flex; gap: 6px; border-bottom: 1px solid #EADFCF; overflow-x: auto; }
    .mn-tabs a { padding: 10px 14px; font-size: 14px; font-weight: 700; color: #5C5348; border-bottom: 3px solid transparent; white-space: nowrap; }
    .mn-tabs a:hover { color: #1C1A17; }
    .mn-tabs a[aria-current='page'] { color: #1C1A17; border-bottom-color: #E85D2A; }
    .mn-card { font-variant-numeric: tabular-nums; }
    .mn-filters { display: flex; flex-direction: column; gap: 12px; padding: 14px 16px; border-bottom: 1px solid #F0E6D8; }
    .mn-search { flex: none; height: 42px; display: flex; align-items: center; gap: 8px; max-width: 360px; min-height: 42px; padding: 0 12px; border: 1.5px solid #D9CCB9; border-radius: 10px; color: #6B5F52; }
    .mn-row { grid-template-columns: 48px minmax(0, 1.4fr) 110px 110px minmax(0, 1.5fr) 120px 72px; }
    .mn-thumb { width: 48px; height: 40px; border-radius: 8px; object-fit: cover; }
    .mn-nophoto { display: flex; align-items: center; justify-content: center; background: #EFE4D4; color: #7A4B06; font-size: 11px; font-weight: 700; }
    .mn-clip { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .mn-three { display: grid; grid-template-columns: 1fr 1.2fr 1.2fr; gap: 10px; }
    .mn-two { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; align-items: start; }
    .mn-photo { display: flex; align-items: center; gap: 14px; padding: 12px; border: 1.5px dashed #D9CCB9; border-radius: 14px; font-size: 14px; cursor: pointer; }
    .mn-photo-icon { width: 52px; height: 52px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; border-radius: 12px; background: #FBE3D6; color: #B8431A; }
    .mn-group { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid #F0E6D8; font-size: 14px; }
    .mn-range { padding: 10px 12px; border-radius: 10px; background: #E3F0D8; color: #2F5214; font-size: 13px; font-weight: 700; }
    .mn-allergen[aria-pressed='true'] { background: #A3261B; border-color: #A3261B; color: #FFFFFF; }
    .mn-more { display: flex; flex-direction: column; gap: 12px; padding: 12px 14px; border-radius: 12px; background: #F7F1E8; font-size: 14px; }
    .mn-more[open] > * + * { margin-top: 12px; }
    .mn-more summary { font-weight: 700; cursor: pointer; }
    .mn-cat { grid-template-columns: 32px 76px minmax(0, 1.3fr) 80px minmax(0, 1.2fr) minmax(0, 1.2fr) 150px; }
    .mn-hidden { background: #FBF6EF; }
    .mn-name { font-weight: 700; }
    .mn-arrow { width: 32px; height: 32px; border-radius: 8px; border: 1px solid #DCCFBD; background: #FFFFFF; font-weight: 700; cursor: pointer; }
    .mn-arrow:disabled { opacity: 0.35; cursor: default; }
    .mn-cat-foot { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px; align-items: start; }
    .mn-tips { display: flex; flex-direction: column; gap: 6px; padding: 16px; border-radius: 16px; background: #FBEBD0; color: #4A3A1E; font-size: 14px; }
    .mn-options { display: grid; grid-template-columns: 260px minmax(0, 1fr) 300px; gap: 16px; align-items: start; }
    .mn-list { display: flex; flex-direction: column; gap: 4px; padding: 8px; max-height: calc(100vh - 220px); overflow-y: auto; scrollbar-width: thin; background: #FFFFFF; border: 1px solid #EADFCF; border-radius: 16px; }
    .mn-list button { display: flex; flex-direction: column; gap: 2px; padding: 10px 12px; border-radius: 12px; border: 1.5px solid transparent; text-align: start; font-size: 14px; cursor: pointer; }
    .mn-list button:hover { background: #FBF6EF; }
    .mn-list button[aria-current='true'] { background: #FBE3D6; border-color: #E85D2A; }
    .mn-editor { display: flex; flex-direction: column; gap: 16px; font-variant-numeric: tabular-nums; }
    .mn-choices { display: flex; flex-direction: column; gap: 8px; }
    .mn-choice { display: grid; grid-template-columns: 32px minmax(0, 1fr) 110px auto 28px; gap: 8px; align-items: center; }
    .mn-choice.cu-head { padding: 0; }
    .mn-price { display: flex; align-items: center; gap: 4px; min-height: 44px; padding: 0 10px; border: 1.5px solid #D9CCB9; border-radius: 10px; color: #6B5F52; font-size: 14px; }
    .mn-price input { width: 100%; min-width: 0; border: none; outline: none; background: transparent; color: #1C1A17; }
    .mn-off { opacity: 0.5; }
    .mn-default { padding: 6px 10px; border-radius: 999px; border: 1px solid #DCCFBD; font-size: 12px; font-weight: 700; white-space: nowrap; cursor: pointer; }
    .mn-default.mn-on { background: #E3F0D8; border-color: #E3F0D8; color: #2F5214; }
    .mn-default.mn-sold { background: #FBE3D6; border-color: #FBE3D6; color: #7A1F15; }
    .mn-x { width: 28px; height: 28px; border-radius: 50%; color: #A3261B; font-size: 18px; cursor: pointer; }
    .mn-preview { display: flex; flex-direction: column; gap: 10px; padding: 14px; border-radius: 16px; border: 1px solid #EADFCF; background: #FBF6EF; }
    .mn-eyebrow { font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; color: #B8431A; }
    .mn-preview-card { display: flex; flex-direction: column; gap: 8px; padding: 14px; border-radius: 14px; background: #FFFFFF; }
    .mn-pick { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border: 1.5px solid #EADFCF; border-radius: 12px; font-size: 14px; }
    .mn-pick-on { border-color: #E85D2A; background: #FFF7F2; }
    .mn-pick-off { opacity: 0.5; }
    .mn-mark { width: 16px; height: 16px; flex-shrink: 0; border: 2px solid #E85D2A; }
    .mn-radio { border-radius: 50%; }
    .mn-box { border-radius: 4px; }
    .mn-pick-on .mn-mark { background: radial-gradient(#E85D2A 45%, transparent 50%); }
    .mn-pick-on .mn-box { background: #E85D2A; }
    .mn-promos { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 16px; align-items: start; }
    .mn-card-title { padding: 16px; font-size: 16px; font-weight: 700; border-bottom: 1px solid #F0E6D8; }
    .mn-promo { display: flex; align-items: center; gap: 12px; padding: 12px 16px; border-bottom: 1px solid #F0E6D8; }
    .mn-promo-on { background: #FBE3D6; }
    .mn-promo-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px; text-align: start; cursor: pointer; }
    .mn-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: 1px; }
    .mn-good { background: #E3F0D8; color: #2F5214; }
    .mn-warn { background: #FBEBD0; color: #7A4B06; }
    .mn-off.cu-tag { opacity: 1; background: #EFE4D4; color: #5C5348; }
    .mn-promo-form { display: flex; flex-direction: column; gap: 14px; position: sticky; top: 20px; }
    .mn-see { padding: 10px 12px; border-radius: 10px; background: #FBEBD0; color: #4A3A1E; font-size: 13px; }
    @media (max-width: 1279px) {
        .mn-options { grid-template-columns: 220px minmax(0, 1fr); }
        .mn-preview { grid-column: 2; }
    }
    @media (max-width: 1023px) {
        .mn-row { grid-template-columns: 48px minmax(0, 1fr) 100px 72px; }
        .mn-row > :nth-child(4), .mn-row > :nth-child(5), .mn-row > :nth-child(6) { display: none; }
        .mn-cat { grid-template-columns: 76px minmax(0, 1fr) minmax(0, 1fr); }
        .mn-cat > :nth-child(1), .mn-cat > :nth-child(4) { display: none; }
        .mn-cat-foot, .mn-promos, .mn-options { grid-template-columns: minmax(0, 1fr); }
        .mn-preview { grid-column: auto; }
        .mn-list { max-height: 260px; }
        .mn-three { grid-template-columns: 1fr; }
        .mn-promo-form { position: static; }
    }

    /* Home page */
    .hp-preview { display: flex; flex-direction: column; gap: 12px; padding: 22px; border-radius: 18px; background: #1C1A17; color: #F7F1E8; }
    .hp-badge { align-self: flex-start; padding: 6px 12px; border-radius: 999px; border: 1px solid #3A352F; background: #2B2622; color: #F2B441; font-size: 11px; font-weight: 700; letter-spacing: 1.5px; text-transform: uppercase; }
    .hp-title { font-family: 'Fraunces', Georgia, serif; font-size: 32px; line-height: 1.05; font-weight: 600; overflow-wrap: anywhere; }
    .hp-title em { color: #E85D2A; font-weight: 400; }
    .hp-intro { color: #CFC4B4; font-size: 14px; line-height: 1.55; }
    .hp-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; padding-top: 12px; border-top: 1px solid #3A352F; }
    .hp-stats span { display: flex; flex-direction: column; gap: 2px; font-size: 12px; color: #CFC4B4; }
    .hp-stats b { font-family: 'Fraunces', Georgia, serif; font-size: 22px; color: #F2B441; }
    .hp-image { width: 100%; height: 220px; object-fit: cover; border-radius: 120px 120px 18px 18px; }

    /* Orders & refunds */
    .or-row { grid-template-columns: 84px 150px minmax(0, 1fr) 72px 76px 132px; min-height: 56px; }
    .or-good { background: #E3F0D8; color: #2F5214; }
    .or-warn { background: #FBEBD0; color: #7A4B06; }
    .or-bad { background: #FBE3D6; color: #7A1F15; }
    .or-problem { padding: 10px 12px; border-radius: 10px; background: #FBE3D6; color: #7A1F15; font-size: 14px; overflow-wrap: anywhere; }
    .or-prints { display: flex; flex-wrap: wrap; gap: 8px; }
    .or-print { display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 0 14px; border-radius: 999px; border: 1.5px solid #DCCFBD; background: #FFFFFF; color: #1C1A17; font-size: 13px; font-weight: 700; line-height: 1; white-space: nowrap; }
    .or-print:hover { border-color: #1C1A17; }
    .or-print:focus-visible { outline: 3px solid #E85D2A; outline-offset: 2px; }
    .or-sum { display: flex; justify-content: space-between; gap: 8px; padding: 6px 0; font-size: 14px; color: #5C5348; }
    .or-total { font-size: 16px; font-weight: 700; color: #1C1A17; }
    .cu-btn:disabled { opacity: 0.55; cursor: not-allowed; }
    .cu-open .or-row { grid-template-columns: 80px minmax(0, 1fr) 72px 132px; }
    .cu-open .or-row > :nth-child(2), .cu-open .or-row > :nth-child(4) { display: none; }
    @media (max-width: 767px) { .or-row { grid-template-columns: repeat(2, minmax(0, 1fr)); } }

    /* Reservations */
    .re-row { display: grid; grid-template-columns: 72px minmax(0, 1fr) auto; gap: 12px; align-items: start; padding: 12px 0; border-bottom: 1px solid #F0E6D8; font-size: 14px; }
    .re-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
    .re-line { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .re-line .cu-btn { min-height: 36px; }
    .re-enquiry { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 8px 0; border-bottom: 1px solid #F0E6D8; font-size: 14px; }
    .re-enquiry .re-main { flex-basis: 240px; }
    .re-table { display: flex; align-items: center; gap: 10px; min-height: 48px; padding: 4px 0; border-bottom: 1px solid #F0E6D8; font-size: 14px; }
    :is(.cu-btn, .cu-row, .cu-close, .cu-input):focus-visible { outline: 3px solid #E85D2A; outline-offset: -2px; }
    :is(.eh-chip, .eh-links a, .eh-attention a, .eh-bar):focus-visible { outline: 3px solid #E85D2A; outline-offset: 2px; }
</style>
