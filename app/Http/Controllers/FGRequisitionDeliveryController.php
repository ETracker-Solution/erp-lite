<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFGRequisitionDeliveryRequest;
use App\Models\DeliveryReceive;
use App\Models\InventoryTransaction;
use App\Models\Requisition;
use App\Models\RequisitionDelivery;
use App\Models\RequisitionItem;
use App\Models\Store;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as Pdf;
use Yajra\DataTables\Facades\DataTables;

class FGRequisitionDeliveryController extends Controller
{
    public function index()
    {
        if (request()->ajax()) {
            $query = RequisitionDelivery::query()
                ->select([
                    'requisition_deliveries.id',
                    'requisition_deliveries.uid',
                    'requisition_deliveries.date',
                    'requisition_deliveries.status',
                    'requisition_deliveries.total_quantity',
                    'requisition_deliveries.from_store_id',
                    'requisition_deliveries.to_store_id',
                    'requisition_deliveries.requisition_id',
                    'requisition_deliveries.created_at',
                ])
                ->where('requisition_deliveries.type', 'FG')
                ->with([
                    'fromStore:id,name',
                    'toStore:id,name',
                    'requisition:id,uid',
                ])
                ->latest('requisition_deliveries.id');

            return DataTables::eloquent($query)
                ->addIndexColumn()
                ->editColumn('status', fn ($row) => showStatus($row->status))
                ->editColumn('total_quantity', fn ($row) => number_format((float) $row->total_quantity, 2))
                ->addColumn('action', function ($row) {
                    return view('fg_requisition_delivery.action', compact('row'));
                })
                ->addColumn('created_at', function ($row) {
                    return view('common.created_at', compact('row'));
                })
                ->rawColumns(['action', 'created_at', 'status'])
                ->make(true);
        }

        return view('fg_requisition_delivery.index');
    }

    public function create()
    {
        $factoryId = auth()->user()?->employee?->factory_id;

        return view('fg_requisition_delivery.create', [
            'from_stores' => Store::query()
                ->where(['type' => 'FG', 'doc_type' => 'factory', 'status' => 'active'])
                ->when($factoryId, fn ($q) => $q->where('doc_id', $factoryId))
                ->orderBy('name')
                ->get(['id', 'name']),
            'to_stores' => Store::query()
                ->where(['type' => 'FG', 'doc_type' => 'outlet', 'status' => 'active'])
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function store(StoreFGRequisitionDeliveryRequest $request)
    {
        $data = $request->validated();
        $products = collect($request->get('products', []))
            ->filter(fn ($p) => (float) ($p['quantity'] ?? 0) > 0)
            ->values()
            ->all();

        if (empty($products)) {
            Toastr::info('At Least One Product Required.', '', ["progressBar" => true]);
            return back();
        }

        try {
            DB::beginTransaction();

            $fromStore = Store::findOrFail($data['from_store_id']);
            $data['uid'] = generateUniqueUUID(
                $fromStore->doc_id,
                RequisitionDelivery::class,
                'uid',
                $fromStore->doc_type === 'factory',
                $fromStore->doc_type === 'ho'
            );

            $requisitionDelivery = RequisitionDelivery::query()->create($data);

            foreach ($products as $product) {
                $product['requisition_id'] = $data['requisition_id'];
                $requisitionDelivery->items()->create($product);
            }

            Requisition::where('id', $data['requisition_id'])->update([
                'delivery_status' => $request->input('delivery_status', 'full'),
            ]);

            DB::commit();
            Toastr::success('FG Requisition Delivery Entry Successful!.', '', ["progressBar" => true]);
            return redirect()->route('fg-requisition-deliveries.index');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::emergency('File:' . $e->getFile() . ' Line:' . $e->getLine() . ' Message:' . $e->getMessage());
            Toastr::info('Something went wrong!.', '', ["progressBar" => true]);
            return back();
        }
    }

    public function show(string $id)
    {
        $fgRequisitionDelivery = RequisitionDelivery::query()
            ->with([
                'toStore:id,name',
                'fromStore:id,name',
                'requisition:id,uid,outlet_id',
                'requisition.outlet:id,name,address',
                'createdBy:id,name',
                'items.coi:id,name,parent_id,unit_id',
                'items.coi.parent:id,name',
                'items.coi.unit:id,name',
            ])
            ->findOrFail(decrypt($id));

        $requisitionItemQtys = $this->requisitionItemQuantities($fgRequisitionDelivery);

        return view('fg_requisition_delivery.show', compact('fgRequisitionDelivery', 'requisitionItemQtys'));
    }

    public function edit(string $id)
    {
        $fgRequisitionDelivery = RequisitionDelivery::query()
            ->with([
                'toStore:id,name',
                'fromStore:id,name',
                'requisition:id,uid,outlet_id',
                'requisition.outlet:id,name,address',
                'items.coi:id,name,parent_id,unit_id',
                'items.coi.parent:id,name',
                'items.coi.unit:id,name',
            ])
            ->findOrFail(decrypt($id));

        if ($this->isLockedAfterReceipt($fgRequisitionDelivery)) {
            Toastr::warning('This FG Requisition Delivery has already been received and cannot be edited.', '', ["progressBar" => true]);
            return redirect()->route('fg-requisition-deliveries.index');
        }

        $requisitionItemQtys = $this->requisitionItemQuantities($fgRequisitionDelivery);

        return view('fg_requisition_delivery.edit', compact('fgRequisitionDelivery', 'requisitionItemQtys'));
    }

    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            DB::beginTransaction();

            $fgRequisitionDelivery = RequisitionDelivery::query()
                ->with(['items.coi'])
                ->lockForUpdate()
                ->findOrFail(decrypt($id));

            if ($this->isLockedAfterReceipt($fgRequisitionDelivery)) {
                DB::rollBack();
                Toastr::error('This FG Requisition Delivery has already been received and is locked from editing.', '', ["progressBar" => true]);
                return redirect()->route('fg-requisition-deliveries.index');
            }

            $submittedItems = $validated['items'];
            $deliveryItems = $fgRequisitionDelivery->items->keyBy('id');
            $updatedQuantities = [];

            foreach ($deliveryItems as $itemId => $prev) {
                $newQty = array_key_exists($itemId, $submittedItems)
                    ? (float) $submittedItems[$itemId]
                    : (float) $prev->quantity;

                if ($newQty > 0) {
                    $currentStock = (float) InventoryTransaction::where('coi_id', $prev->coi_id)
                        ->where('store_id', $fgRequisitionDelivery->from_store_id)
                        ->selectRaw('COALESCE(SUM(quantity * type), 0) AS total_sum')
                        ->value('total_sum');

                    $deliveredQty = (float) $prev->coi->requisitionDeliveryItems()
                        ->where('requisition_delivery_id', '!=', $fgRequisitionDelivery->id)
                        ->whereHas('requisitionDelivery', function ($q) {
                            return $q->where('status', 'completed');
                        })->sum('quantity');

                    $preOrderDeliveredQty = (float) $prev->coi->preOrderItems()
                        ->whereHas('preOrder', function ($q) {
                            return $q->where('status', 'delivered');
                        })->sum('quantity');

                    $availableStock = max($currentStock - $deliveredQty - $preOrderDeliveredQty, 0);
                    if ($availableStock + 0.0001 < $newQty) {
                        DB::rollBack();
                        Toastr::warning('No Available Stock for ' . ($prev->coi->name ?? 'Item') . ' (Available: ' . number_format($availableStock, 2) . ')', '', ["progressBar" => true]);
                        return back()->withInput();
                    }
                }

                $updatedQuantities[$itemId] = $newQty;
            }

            $totalQty = array_sum($updatedQuantities);
            if ($totalQty <= 0) {
                DB::rollBack();
                Toastr::warning('Total delivery quantity must be greater than zero.', '', ["progressBar" => true]);
                return back()->withInput();
            }

            $activeItemCount = 0;
            foreach ($updatedQuantities as $itemId => $newQty) {
                $prev = $deliveryItems->get($itemId);
                $prev->update([
                    'quantity' => $newQty,
                ]);
                if ($newQty > 0) {
                    $activeItemCount++;
                }
            }

            $fgRequisitionDelivery->update([
                'total_item' => $activeItemCount,
                'total_quantity' => $totalQty,
            ]);

            DB::commit();
            Toastr::success('FG Requisition Delivery Updated Successfully!.', '', ["progressBar" => true]);
            return redirect()->route('fg-requisition-deliveries.index');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::emergency('File:' . $e->getFile() . ' Line:' . $e->getLine() . ' Message:' . $e->getMessage());
            Toastr::info('Something went wrong!.', '', ["progressBar" => true]);
            return back()->withInput();
        }
    }

    public function destroy(string $id)
    {
        DB::beginTransaction();
        try {
            $fgRequisitionDelivery = RequisitionDelivery::query()
                ->lockForUpdate()
                ->findOrFail(decrypt($id));

            if ($this->isLockedAfterReceipt($fgRequisitionDelivery)) {
                DB::rollBack();
                Toastr::error('This FG Requisition Delivery has already been received and cannot be deleted.', '', ["progressBar" => true]);
                return redirect()->route('fg-requisition-deliveries.index');
            }

            $fgRequisitionDelivery->delete();
            DB::commit();
        } catch (\Exception $error) {
            DB::rollBack();
            Toastr::info('Something went wrong!.', '', ["progressBar" => true]);
            return back();
        }

        Toastr::success('FG Requisition Delivery Deleted Successfully!.', '', ["progressBar" => true]);
        return redirect()->route('fg-requisition-deliveries.index');
    }

    private function isLockedAfterReceipt(RequisitionDelivery $delivery): bool
    {
        if ($delivery->type !== 'FG') {
            return true;
        }

        if ($delivery->status === 'received') {
            return true;
        }

        return DeliveryReceive::query()
            ->where('requisition_delivery_id', $delivery->id)
            ->exists();
    }

    public function pdfDownload($id)
    {
        $fgRequisitionDelivery = RequisitionDelivery::query()
            ->with([
                'toStore:id,name',
                'fromStore:id,name',
                'requisition:id,uid,outlet_id',
                'requisition.outlet:id,name,address',
                'createdBy:id,name',
                'items.coi:id,name,parent_id,unit_id',
                'items.coi.parent:id,name',
                'items.coi.unit:id,name',
            ])
            ->findOrFail(decrypt($id));

        $requisitionItemQtys = $this->requisitionItemQuantities($fgRequisitionDelivery);

        $pdf = Pdf::loadView(
            'fg_requisition_delivery.pdf',
            [
                'fgRequisitionDelivery' => $fgRequisitionDelivery,
                'requisitionItemQtys' => $requisitionItemQtys,
            ],
            [],
            [
                'format' => 'A4-P',
                'orientation' => 'P',
                'margin_left' => 8,
                'margin_right' => 8,
                'margin_top' => 8,
                'margin_bottom' => 8,
            ]
        );

        return $pdf->stream('FGRD-' . ($fgRequisitionDelivery->uid ?: $fgRequisitionDelivery->id) . '.pdf');
    }

    private function requisitionItemQuantities(RequisitionDelivery $delivery)
    {
        return RequisitionItem::query()
            ->where('requisition_id', $delivery->requisition_id)
            ->pluck('quantity', 'coi_id');
    }
}
