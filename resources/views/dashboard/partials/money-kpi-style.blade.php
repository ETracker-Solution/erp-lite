{{-- Shared styles for the money KPI cards (taka badge, info tooltip, collection split). --}}
<style>
    .dash-kpi-head {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .dash-kpi-head .label { margin-bottom: 0; }
    .dash-taka {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        border-radius: 50%;
        font-size: 15px;
        font-weight: 800;
        line-height: 1;
        flex: 0 0 auto;
        background: #e8f4ee;
        color: #2f7d5b;
    }
    .erp-kpi.accent .dash-taka { background: rgba(255, 255, 255, 0.2); color: #fff; }
    .dash-taka.due { background: #fdecea; color: #c0392b; }
    .dash-info {
        margin-left: auto;
        cursor: help;
        color: #9aa3ad;
        font-size: 14px;
    }
    .erp-kpi.accent .dash-info { color: rgba(255, 255, 255, 0.85); }
    .dash-kpi-head + .value { margin-top: 8px; }
    .dash-split {
        margin-top: 10px;
        padding-top: 8px;
        border-top: 1px solid var(--erp-line, #e3e6ea);
        font-size: 12px;
        color: var(--erp-muted, #6c757d);
    }
    .dash-split-row {
        display: flex;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 3px;
    }
    .dash-split-row strong { color: var(--erp-ink, #212529); font-weight: 700; }
    .dash-due-value { color: #c0392b !important; }
    .dash-sub { display: block; font-size: 11px; color: #6c757d; font-weight: 400; }
</style>
