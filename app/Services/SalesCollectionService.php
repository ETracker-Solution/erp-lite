<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Today's sales, collection and due, in total and per outlet. Read-only.
 *
 * - Sales: final invoices dated today (cancelled excluded).
 * - Today's-invoice collection: payments on today's final invoices, booked to the selling outlet.
 * - Previous-invoice collection: payments made today on final invoices dated before today
 *   (pre-order / other-outlet delivery balances), booked to the outlet that collected them
 *   (the delivery point when there is one, else the selling outlet).
 * - Due: what is still unpaid on today's final invoices, so per outlet
 *   sales = today's-invoice collection + due.
 *
 * Payment methods that are not money received (due, exchange) are never counted as collection.
 */
class SalesCollectionService
{
    public const NON_CASH_METHODS = ['due', 'exchange'];

    /**
     * @return array{
     *     totals: array<string, float|int>,
     *     byOutlet: array<int, array<string, float|int>>
     * }
     */
    public function todayBreakdown(string $today, ?int $outletId = null): array
    {
        $byOutlet = [];
        $blank = [
            'sales' => 0.0,
            'invoices' => 0,
            'discount' => 0.0,
            'today_collection' => 0.0,
            'previous_collection' => 0.0,
            'total_collection' => 0.0,
            'due' => 0.0,
            'due_invoices' => 0,
        ];

        // Collected per invoice for today's final invoices.
        $paidPerSale = DB::table('payments')
            ->join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('sales.status', 'final')
            ->where('sales.date', $today)
            ->whereNotIn('payments.payment_method', self::NON_CASH_METHODS)
            ->when($outletId, fn ($q) => $q->where('sales.outlet_id', $outletId))
            ->groupBy('payments.sale_id')
            ->select('payments.sale_id', DB::raw('SUM(payments.amount) as paid'));

        $todayRows = DB::table('sales')
            ->leftJoinSub($paidPerSale, 'pp', 'pp.sale_id', '=', 'sales.id')
            ->whereNull('sales.deleted_at')
            ->where('sales.status', 'final')
            ->where('sales.date', $today)
            ->when($outletId, fn ($q) => $q->where('sales.outlet_id', $outletId))
            ->groupBy('sales.outlet_id')
            ->select(
                'sales.outlet_id',
                DB::raw('COUNT(*) as invoices'),
                DB::raw('COALESCE(SUM(sales.grand_total), 0) as sales'),
                DB::raw('COALESCE(SUM(sales.discount), 0) as discount'),
                // Never count more than the invoice value as "collected for today's invoice".
                DB::raw('COALESCE(SUM(LEAST(COALESCE(pp.paid, 0), sales.grand_total)), 0) as today_collection'),
                DB::raw('COALESCE(SUM(GREATEST(sales.grand_total - COALESCE(pp.paid, 0), 0)), 0) as due'),
                DB::raw('SUM(CASE WHEN sales.grand_total - COALESCE(pp.paid, 0) > 0.009 THEN 1 ELSE 0 END) as due_invoices')
            )
            ->get();

        foreach ($todayRows as $row) {
            $id = (int) $row->outlet_id;
            $byOutlet[$id] = array_merge($blank, [
                'sales' => (float) $row->sales,
                'invoices' => (int) $row->invoices,
                'discount' => (float) $row->discount,
                'today_collection' => (float) $row->today_collection,
                'due' => (float) $row->due,
                'due_invoices' => (int) $row->due_invoices,
            ]);
        }

        // Money received today against earlier invoices, booked to the collecting outlet.
        // One delivery point per invoice, so a duplicated others_outlet_sales row can never
        // count the same payment twice.
        $deliveryPoints = DB::table('others_outlet_sales')
            ->groupBy('invoice_number', 'outlet_id')
            ->select('invoice_number', 'outlet_id', DB::raw('MAX(delivery_point_id) as delivery_point_id'));

        $collectingOutlet = 'COALESCE(oos.delivery_point_id, sales.outlet_id)';
        $previousRows = DB::table('payments')
            ->join('sales', 'sales.id', '=', 'payments.sale_id')
            ->leftJoinSub($deliveryPoints, 'oos', function ($join) {
                $join->on('oos.invoice_number', '=', 'sales.invoice_number')
                    ->on('oos.outlet_id', '=', 'sales.outlet_id');
            })
            ->whereNull('sales.deleted_at')
            ->where('sales.status', 'final')
            ->where('sales.date', '<', $today)
            ->whereBetween('payments.created_at', [$today . ' 00:00:00', $today . ' 23:59:59'])
            ->whereNotIn('payments.payment_method', self::NON_CASH_METHODS)
            ->when($outletId, fn ($q) => $q->whereRaw("{$collectingOutlet} = ?", [$outletId]))
            ->groupBy(DB::raw($collectingOutlet))
            ->select(DB::raw("{$collectingOutlet} as outlet_id"), DB::raw('COALESCE(SUM(payments.amount), 0) as amount'))
            ->get();

        foreach ($previousRows as $row) {
            $id = (int) $row->outlet_id;
            $byOutlet[$id] = $byOutlet[$id] ?? $blank;
            $byOutlet[$id]['previous_collection'] = (float) $row->amount;
        }

        $totals = $blank;
        foreach ($byOutlet as $id => $row) {
            $byOutlet[$id]['total_collection'] = $row['today_collection'] + $row['previous_collection'];
            foreach (array_keys($blank) as $key) {
                $totals[$key] += $byOutlet[$id][$key];
            }
        }

        return ['totals' => $totals, 'byOutlet' => $byOutlet];
    }
}
