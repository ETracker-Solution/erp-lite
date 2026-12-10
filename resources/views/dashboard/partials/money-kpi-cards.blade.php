{{--
    Today's Collection and Today's Due cards, shared by the admin and outlet dashboards.
    Expects: $totalCollection, $todayCollection, $previousCollection, $todayDue, $dueInvoiceCount
    Optional: $colClass (bootstrap column classes)
--}}
@php($colClass = $colClass ?? 'col-xl-4 col-md-6 col-12 mb-3')
<div class="{{ $colClass }}">
    <div class="erp-kpi">
        <div class="dash-kpi-head">
            <span class="dash-taka" aria-hidden="true">৳</span>
            <div class="label">Today's Collection</div>
            <i class="fas fa-info-circle dash-info" data-toggle="tooltip" data-placement="top"
               title="Money actually received today (cash, card, mobile banking, online). Includes payments on today's invoices and balances collected today on earlier invoices (e.g. pre-order or other-outlet delivery). 'Due' and 'exchange' entries are not counted. Cancelled invoices are excluded."></i>
        </div>
        <div class="value">{{ number_format((float) $totalCollection, 2) }}</div>
        <div class="dash-split">
            <div class="dash-split-row">
                <span>From today's invoices</span>
                <strong>{{ number_format((float) $todayCollection, 2) }}</strong>
            </div>
            <div class="dash-split-row">
                <span>From previous invoices</span>
                <strong>{{ number_format((float) $previousCollection, 2) }}</strong>
            </div>
        </div>
    </div>
</div>
<div class="{{ $colClass }}">
    <div class="erp-kpi">
        <div class="dash-kpi-head">
            <span class="dash-taka due" aria-hidden="true">৳</span>
            <div class="label">Today's Due</div>
            <i class="fas fa-info-circle dash-info" data-toggle="tooltip" data-placement="top"
               title="Amount still unpaid on today's final invoices (Today's Sales minus what was collected on them). Balances collected later move to 'From previous invoices' on the day they are paid."></i>
        </div>
        <div class="value {{ (float) $todayDue > 0 ? 'dash-due-value' : '' }}">{{ number_format((float) $todayDue, 2) }}</div>
        <div class="hint">
            {{ (int) $dueInvoiceCount }} invoice{{ (int) $dueInvoiceCount === 1 ? '' : 's' }} with balance due
        </div>
    </div>
</div>
