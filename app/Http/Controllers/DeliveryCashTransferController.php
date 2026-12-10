<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDeliveryCashTransferRequest;
use App\Http\Requests\UpdateDeliveryCashTransferRequest;
use App\Models\AccountTransaction;
use App\Models\ChartOfAccount;
use App\Models\DeliveryCashTransfer;
use App\Models\OthersOutletSale;
use App\Models\OutletAccount;
use App\Models\Sale;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Yajra\DataTables\Facades\DataTables;

class DeliveryCashTransferController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        if (request()->ajax()) {
            $outletId = auth()->user()?->employee?->outlet_id;

            $query = DeliveryCashTransfer::query()
                ->select([
                    'delivery_cash_transfers.id',
                    'delivery_cash_transfers.date',
                    'delivery_cash_transfers.invoice_number',
                    'delivery_cash_transfers.amount',
                    'delivery_cash_transfers.status',
                    'delivery_cash_transfers.credit_account_id',
                    'delivery_cash_transfers.debit_account_id',
                    'delivery_cash_transfers.from_outlet',
                    'delivery_cash_transfers.created_at',
                ])
                ->with([
                    'creditAccount:id,name',
                    'debitAccount:id,name',
                ])
                ->when($outletId, fn ($q) => $q->where('from_outlet', $outletId))
                ->latest('delivery_cash_transfers.id');

            return DataTables::eloquent($query)
                ->addIndexColumn()
                ->editColumn('status', fn ($row) => showStatus($row->status))
                ->editColumn('amount', fn ($row) => number_format((float) $row->amount, 2))
                ->addColumn('action', function ($row) {
                    return view('delivery_cash_transfer.action-button', compact('row'));
                })
                ->addColumn('created_at', function ($row) {
                    return view('common.created_at', compact('row'));
                })
                ->rawColumns(['action', 'status', 'created_at'])
                ->make(true);
        }

        return view('delivery_cash_transfer.index');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $outletId = auth()->user()?->employee?->outlet_id;
        $exceptToAccountIds = [];
        $chartOfAccounts = collect();

        if ($outletId) {
            $outletAccounts = OutletAccount::query()
                ->with('coa:id,name')
                ->where('outlet_id', $outletId)
                ->get(['id', 'outlet_id', 'coa_id']);

            $chartOfAccounts = $outletAccounts->pluck('coa')->filter()->values();
            $exceptToAccountIds = $outletAccounts->pluck('coa_id')->filter()->values()->all();
        } else {
            $chartOfAccounts = ChartOfAccount::query()
                ->where(['is_bank_cash' => 'yes', 'type' => 'ledger', 'status' => 'active'])
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        $toChartOfAccounts = ChartOfAccount::query()
            ->where(['is_bank_cash' => 'yes', 'type' => 'ledger', 'status' => 'active'])
            ->when(!empty($exceptToAccountIds), fn ($q) => $q->whereNotIn('id', $exceptToAccountIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('delivery_cash_transfer.create', compact('chartOfAccounts', 'toChartOfAccounts'));
    }

    /**
     * Select2 search for transferable others-outlet invoices.
     */
    public function searchInvoices()
    {
        $outletId = auth()->user()?->employee?->outlet_id;
        $term = trim((string) request('q', ''));

        // Same rules for every user: paid, delivered by another outlet than the one that sold it,
        // cash taken at delivery, and not transferred yet (by anyone).
        $query = $this->transferableInvoices()
            ->select(['others_outlet_sales.id', 'others_outlet_sales.invoice_number']);

        if ($outletId) {
            $query->where('delivery_point_id', $outletId);
        }

        if ($term !== '') {
            $query->where('invoice_number', 'like', '%' . $term . '%');
        }

        $rows = $query->latest('others_outlet_sales.id')->limit(20)->get();

        return response()->json([
            'results' => $rows->map(fn ($row) => [
                'id' => $row->id,
                'text' => $row->invoice_number,
            ]),
        ]);
    }

    /**
     * Load amount + paid credit account for one invoice (on select).
     */
    public function invoiceDetails($id)
    {
        $sale = OthersOutletSale::query()->findOrFail($id);

        $reason = $this->transferRejectionReason($sale);
        if ($reason !== null) {
            return response()->json(['message' => $reason], 422);
        }

        $lines = $this->transferLines($sale);
        $names = ChartOfAccount::whereIn('id', array_column($lines, 'coa_id'))->pluck('name', 'id');

        return response()->json([
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'amount' => round(array_sum(array_column($lines, 'amount')), 2),
            // Kept for the existing form: the first (largest) account.
            'paid_account' => $lines[0]['coa_id'] ?? null,
            'delivery_point_receive_amount' => round(array_sum(array_column($lines, 'amount')), 2),
            'lines' => array_map(fn ($l) => [
                'coa_id' => $l['coa_id'],
                'name' => $names[$l['coa_id']] ?? ('#' . $l['coa_id']),
                'amount' => $l['amount'],
            ], $lines),
        ]);
    }

    /**
     * Invoices that may still be transferred: paid, delivered by an outlet other than the
     * selling outlet, with cash taken at delivery, and with no transfer recorded yet.
     */
    private function transferableInvoices()
    {
        return OthersOutletSale::query()
            ->where('payment_status', 'paid')
            ->whereColumn('outlet_id', '!=', 'delivery_point_id')
            ->where('delivery_point_receive_amount', '>', 0)
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')
                    ->from('delivery_cash_transfers')
                    ->whereColumn('delivery_cash_transfers.other_outlet_sale_id', 'others_outlet_sales.id');
            });
    }

    /**
     * Why this invoice cannot be transferred by the current user, or null when it can.
     */
    private function transferRejectionReason(OthersOutletSale $sale): ?string
    {
        if ($sale->payment_status !== 'paid') {
            return 'This invoice is not paid yet.';
        }
        if ((int) $sale->outlet_id === (int) $sale->delivery_point_id) {
            return 'This invoice was delivered by the selling outlet; there is no cash to transfer.';
        }

        $outletId = auth()->user()?->employee?->outlet_id;
        if ($outletId && (int) $sale->delivery_point_id !== (int) $outletId) {
            return 'This invoice was not delivered by your outlet.';
        }

        if (DeliveryCashTransfer::where('other_outlet_sale_id', $sale->id)->exists()) {
            return 'Cash for this invoice has already been transferred.';
        }

        if (empty($this->transferLines($sale))) {
            return 'No cash was received for this invoice at the delivery outlet.';
        }

        return null;
    }

    /**
     * The cash this invoice actually brought into the delivery outlet's accounts, per account,
     * taken from the sale's posted payment entries (net of change, split payments kept apart).
     *
     * @return array<int, array{coa_id:int, amount:float}> largest first
     */
    private function transferLines(OthersOutletSale $sale): array
    {
        $coaIds = OutletAccount::query()
            ->where('outlet_id', $sale->delivery_point_id)
            ->pluck('coa_id')
            ->filter()
            ->values();

        if ($coaIds->isEmpty()) {
            return [];
        }

        // Same lookup the delivery uses (SalesDeliveryController::store).
        $saleId = Sale::query()
            ->where('invoice_number', $sale->invoice_number)
            ->where('outlet_id', $sale->outlet_id)
            ->orderByDesc('id')
            ->value('id');

        if (!$saleId) {
            return [];
        }

        return AccountTransaction::query()
            ->where('doc_type', 'POS')
            ->where('doc_id', $saleId)
            ->where('transaction_type', 1)
            ->whereIn('chart_of_account_id', $coaIds)
            ->groupBy('chart_of_account_id')
            ->selectRaw('chart_of_account_id, SUM(amount) as amount')
            ->get()
            ->map(fn ($r) => ['coa_id' => (int) $r->chart_of_account_id, 'amount' => round((float) $r->amount, 2)])
            ->filter(fn ($l) => $l['amount'] > 0)
            ->sortByDesc('amount')
            ->values()
            ->all();
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreDeliveryCashTransferRequest $request)
    {
        $validated = $request->validated();

        DB::beginTransaction();
        try {
            // Lock the invoice so two submits for the same invoice are serialised.
            $otherOutlet = OthersOutletSale::query()->lockForUpdate()->findOrFail($validated['sale_id']);

            $reason = $this->transferRejectionReason($otherOutlet);
            if ($reason !== null) {
                DB::rollBack();
                Toastr::error($reason, '', ["progressBar" => true]);
                return back()->withInput();
            }

            // Amount and "transfer from" account always come from the posted payments,
            // never from the browser. A split payment becomes one transfer per account.
            $lines = $this->transferLines($otherOutlet);
            $fromAccountIds = OutletAccount::where('outlet_id', $otherOutlet->delivery_point_id)->pluck('coa_id')->all();

            $debitAccountId = (int) $validated['debit_account_id'];
            $debitOk = ChartOfAccount::query()
                ->where(['id' => $debitAccountId, 'is_bank_cash' => 'yes', 'type' => 'ledger', 'status' => 'active'])
                ->exists();
            if (!$debitOk || in_array($debitAccountId, array_map('intval', $fromAccountIds), true)) {
                DB::rollBack();
                Toastr::error('Please choose a valid "Transfer To" account that does not belong to the delivery outlet.', '', ["progressBar" => true]);
                return back()->withInput();
            }

            foreach ($lines as $line) {
                DeliveryCashTransfer::create([
                    'date' => $validated['date'],
                    'amount' => $line['amount'],
                    'credit_account_id' => $line['coa_id'],
                    'debit_account_id' => $debitAccountId,
                    'narration' => $validated['narration'] ?? null,
                    'reference_no' => $validated['reference_no'] ?? null,
                    'other_outlet_sale_id' => $otherOutlet->id,
                    'invoice_number' => $otherOutlet->invoice_number,
                    'from_outlet' => $otherOutlet->delivery_point_id,
                    'to_outlet' => $otherOutlet->outlet_id,
                    'created_by' => auth()->id(),
                ]);
            }
            DB::commit();
        } catch (\Exception $error) {
            DB::rollBack();
            Log::emergency('File:' . $error->getFile() . ' Line:' . $error->getLine() . ' Message:' . $error->getMessage());
            Toastr::info('Something went wrong!.', '', ["progressBar" => true]);
            return back()->withInput();
        }
        Toastr::success('Delivery Cash Transfer Created Successfully!.', '', ["progressBar" => true]);
        return redirect()->route('delivery-cash-transfers.index');
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $deliveryCashTransfer = DeliveryCashTransfer::query()
            ->with([
                'otherOutlet:id,outlet_id,invoice_number,delivery_point_id',
                'otherOutlet.outlet:id,name',
                'creditAccount:id,name',
                'debitAccount:id,name',
            ])
            ->findOrFail(decrypt($id));

        return view('delivery_cash_transfer.show', compact('deliveryCashTransfer'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(DeliveryCashTransfer $deliveryCashTransfer)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateDeliveryCashTransferRequest $request, DeliveryCashTransfer $deliveryCashTransfer)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        DB::beginTransaction();
        try {
            $transfer = DeliveryCashTransfer::query()->lockForUpdate()->findOrFail(decrypt($id));

            // A received transfer is already posted to the accounts; deleting it would leave the
            // entries behind and let the invoice be transferred again.
            if ($transfer->status === 'received') {
                DB::rollBack();
                Toastr::error('A received transfer cannot be deleted.', '', ["progressBar" => true]);
                return back();
            }

            $outletId = auth()->user()?->employee?->outlet_id;
            if ($outletId && (int) $transfer->from_outlet !== (int) $outletId) {
                DB::rollBack();
                Toastr::error('This transfer does not belong to your outlet.', '', ["progressBar" => true]);
                return back();
            }

            $transfer->delete();
            DB::commit();
        } catch (\Exception $error) {
            DB::rollBack();
            Toastr::info('Something went wrong!.', '', ["progressBar" => true]);
            return back();
        }
        Toastr::success('Delivery Cash Transfer Deleted Successfully!.', '', ["progressBar" => true]);
        return redirect()->route('delivery-cash-transfers.index');
    }
}
