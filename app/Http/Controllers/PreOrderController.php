<?php

namespace App\Http\Controllers;

use App\Classes\PreOrderNumber;
use App\Http\Requests\StorePreOrderRequest;
use App\Models\AccountTransaction;
use App\Models\ChartOfInventory;
use App\Models\Customer;
use App\Models\InventoryTransaction;
use App\Models\OthersOutletSale;
use App\Models\Outlet;
use App\Models\PreOrder;
use App\Models\PreOrderItem;
use App\Models\Production;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierGroup;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as Pdf;
use App\Services\ExportService;

class PreOrderController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    protected $exportService;

    public function __construct(ExportService $exportService)
    {
        $this->exportService = $exportService;
    }


    public function exportPreOrder($type)
    {
        $outlet_id = false;
        if (auth()->user()->employee && auth()->user()->employee->outlet_id) {
            $outlet_id = auth()->user()->employee->outlet_id;
            $preOrderItem = PreOrderItem::with('coi.parent', 'preOrder.outlet', 'preOrder.customer')
            ->latest();
        } else {
            if (\request()->filled('outlet_id')) {
                $outlet_id = \request()->outlet_id;
            }
            $preOrderItem = PreOrderItem::with('coi.parent', 'preOrder.outlet', 'preOrder.customer')->latest();
        }

        if ($outlet_id) {
            $preOrderItem = $preOrderItem->whereHas('preOrder', function ($query) use ($outlet_id) {
                $query->where('delivery_point_id', $outlet_id);
            });
        }

        if (\request()->filled('status')) {
            $status = \request()->status;
            $preOrderItem = $preOrderItem->whereHas('preOrder', function ($query) use ($status) {
                $query->where('status', $status);
            });
        }

        $hasDateFilter = \request()->filled('filter_by')
            && \request()->filled('from_date')
            && \request()->filled('to_date');

        if ($hasDateFilter) {
            $allowed = ['order_date', 'delivery_date'];
            $column = \request()->filter_by;
            if (in_array($column, $allowed, true)) {
                $from_date = Carbon::parse(request()->from_date)->format('Y-m-d');
                $to_date = Carbon::parse(request()->to_date)->format('Y-m-d');

                $preOrderItem = $preOrderItem->whereHas('preOrder', function ($query) use ($column, $from_date, $to_date) {
                    $query->whereBetween($column, [$from_date, $to_date]);
                });
            }
        } elseif (!$outlet_id) {
            $preOrderItem = $preOrderItem->whereHas('preOrder', function ($query) {
                $query->where('delivery_date', '>=', now()->subMonths(3)->toDateString());
            });
        }

        $exportableData = [
            'preOrderItems' => $preOrderItem->get()
        ];

        $viewFileName = 'pre_orders';
        $filenameToDownload = date('ymdHis') . '_pre_orders';
        return $this->exportService->exportFile($type, $viewFileName, $exportableData, $filenameToDownload, 'L'); // L stands for Landscape, if Portrait needed, just remove this params

    }
    public function index()
    {
        if (\request()->ajax()) {
            $pre_orders = $this->getFilteredData();
            return DataTables::of($pre_orders)
                ->addIndexColumn()
                ->addColumn('action', function ($row) {
                    return view('pre_order.action', compact('row'));
                })
                ->addColumn('created_at', function ($row) {
                    return view('common.created_at', compact('row'));
                })
                ->editColumn('status', function ($row) {
                    return showStatus($row->status);
                })
                ->rawColumns(['action', 'created_at', 'status'])
                ->make(true);
        }
        $outlets = Outlet::where('status', 'active')->get();
        $factoryStores = Store::where(['doc_type' => 'factory', 'type' => 'FG'])->get();
        $outletStores = Store::where(['doc_type' => 'outlet', 'type' => 'FG'])->get();
        if (auth()->user()->employee && auth()->user()->employee->outlet_id) {
            $outletStores = Store::where(['doc_type' => 'outlet', 'type' => 'FG', 'doc_id' => auth()->user()->employee->outlet_id])->get();
        }
        return view('pre_order.index', compact('outlets', 'factoryStores', 'outletStores'));
    }

    protected function getFilteredData()
    {
        // Scalar subquery avoids LEFT JOIN + DISTINCT (slow for factory/HO full lists,
        // and wrong when truncated invoice_numbers collide across many OOS rows).
        $orders = PreOrder::query()
            ->with([
                'customer:id,name,mobile',
                'outlet:id,name',
                'deliveryPoint:id,name',
            ])
            ->select('pre_orders.*')
            ->selectRaw("
                (
                    SELECT GREATEST(
                        pre_orders.grand_total - (
                            pre_orders.advance_amount +
                            COALESCE(oos.delivery_point_receive_amount, 0)
                        ),
                        0
                    )
                    FROM others_outlet_sales AS oos
                    WHERE oos.invoice_number = pre_orders.order_number
                    ORDER BY oos.id DESC
                    LIMIT 1
                ) AS due_amount
            ")
            ->orderByDesc('pre_orders.id');

        if (auth()->user()->employee && auth()->user()->employee->outlet_id) {
            $orders->where('pre_orders.delivery_point_id', auth()->user()->employee->outlet_id);
        }

        if (request()->filled('outlet_id')) {
            $orders->where('pre_orders.delivery_point_id', request()->outlet_id);
        }

        if (request()->filled('status')) {
            $orders->where('pre_orders.status', request()->status);
        }

        $hasDateFilter = request()->filled('filter_by')
            && request()->filled('from_date')
            && request()->filled('to_date');

        if ($hasDateFilter) {
            $allowed = ['order_date', 'delivery_date'];
            $column = request()->filter_by;
            if (in_array($column, $allowed, true)) {
                $from_date = Carbon::parse(request()->from_date)->format('Y-m-d');
                $to_date = Carbon::parse(request()->to_date)->format('Y-m-d');
                $orders->whereBetween('pre_orders.' . $column, [$from_date, $to_date]);
            }
        } elseif (!(auth()->user()->employee && auth()->user()->employee->outlet_id)) {
            // Factory / HO: default to recent delivery window so first load stays usable.
            $orders->where('pre_orders.delivery_date', '>=', now()->subMonths(3)->toDateString());
        }

        return $orders;
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $data = [
            'groups' => ChartOfInventory::where(['type' => 'group', 'rootAccountType' => 'FG'])->get(),
            'supplier_groups' => SupplierGroup::query()->select('id', 'name')->get(),
            'suppliers' => Supplier::query()->select('id', 'name', 'mobile')->get(),
            'customers' => Customer::query()->select('id', 'name', 'mobile')->get(),
            'stores' => Store::where(['type' => 'RM', 'doc_type' => 'ho', 'doc_id' => null])->get(),
            'outlets' => Outlet::where(['status' => 'active'])->get(),
            // 'outlets' => Outlet::where(['status' => 'active'])->get(),
            'uid' => 'Assigned on save',

        ];

        return view('pre_order.create', $data);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePreOrderRequest $request)
    {
        $validated = $request->validated();
        DB::beginTransaction();
        try {
            if (count($validated['products']) < 1) {
                Toastr::info('At Least One Product Required.', '', ["progressBar" => true]);
                return back();
            }
            $filename = '';
            if ($request->hasfile('image')) {
                $file = $request->file('image');
                $filename = date('Ymdmhs') . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('/upload'), $filename);
            }
            $validated['image'] = $filename ?? null;

            $pre_order = PreOrder::query()->create($validated);
            $pre_order->amount = $pre_order->net_payable;
            foreach ($validated['products'] as $product) {
                $pre_order->items()->create($product);
            }
            DB::commit();
        } catch (\Exception $exception) {
            DB::rollBack();
            Toastr::info('Something went wrong!.', '', ["progressBar" => true]);
            return back();
        }
        Toastr::success('Pre Order Created Successfully!.', '', ["progressBar" => true]);
        return redirect()->route('pre-orders.index');
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        return view('pre_order.show', [
            'model' => $this->loadPreOrderForDisplay((int) $id),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $preOrder = PreOrder::findOrFail(decrypt($id));
        $data = [
            'model' => $preOrder,
        ];

        return view('pre_order.edit', $data);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $preOrder = PreOrder::findOrFail(decrypt($id));
        $preOrder->update($request->only(['size', 'flavour', 'cake_message', 'remark','delivery_date','delivery_time']));
        Toastr::success('Pre Order Updated Successfully!.', '', ["progressBar" => true]);
        return redirect()->back();
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        DB::beginTransaction();
        try {
            PreOrder::findOrFail(decrypt($id))->delete();
            DB::commit();
        } catch (\Exception $error) {
            DB::rollBack();
            Toastr::info('Something went wrong!.', '', ["progressBar" => true]);
            return back();
        }
        Toastr::success('Pre Order Deleted Successfully!.', '', ["progressBar" => true]);
        return redirect()->route('pre-orders.index');
    }

    public function pdf($id)
    {
        $data = [
            'model' => PreOrder::find($id),

        ];
//        return view( 'pre_order.pdf',$data);
        $pdf = PDF::loadView('pre_order.pdf', $data);

        $name = \Carbon\Carbon::now()->format('d-m-Y');
        return $pdf->stream($name . '.pdf');
    }

    public function updateStatus(Request $request, $id)
    {
        $isAjax = $request->ajax() || $request->wantsJson();

        DB::beginTransaction();
        try {
            $req = PreOrder::query()->lockForUpdate()->findOrFail($id);
            $products = $req->items;
            $productIds = $req->items()->pluck('coi_id')->toArray();
            $updatableData = [
                'status' => $request->status,
            ];
            if ($request->status == 'delivered') {
                if (!$request->factory_store) {
                    DB::rollBack();
                    if ($isAjax) {
                        return response()->json(['status' => 'error', 'message' => 'Select A Store'], 422);
                    }
                    Toastr::error('Select A Store');
                    return back();
                }
                $store = Store::find($request->factory_store);

                $storeStocks = fetchStoreProductBalances($productIds, [$request->factory_store]);
                foreach ($products as $product) {
                    $current_stock = count($storeStocks) > 0 && isset($storeStocks[$store->id][$product->coi_id]) ? $storeStocks[$store->id][$product->coi_id] : 0;

                    $deliveredQty = $product->coi->requisitionDeliveryItems()->whereHas('requisitionDelivery', function ($q) {
                        return $q->where('status', 'completed');
                    })->sum('quantity');

                    $preOrderDeliveredQty = $product->coi->preOrderItems()->whereHas('preOrder', function ($q) {
                        return $q->where('status', 'delivered');
                    })->sum('quantity');

                    $current_stock = max(($current_stock - $deliveredQty - $preOrderDeliveredQty), 0);
                    if ($current_stock < $product->quantity) {
                        DB::rollBack();
                        $message = $product->coi->name . ' is not available';
                        if ($isAjax) {
                            return response()->json(['status' => 'error', 'message' => $message], 422);
                        }
                        Toastr::error($message);
                        return back();
                    }
                }
                $updatableData = [
                    'status' => $request->status,
                    'factory_delivery_store_id' => $request->factory_store
                ];
            }
            if ($request->status == 'received') {
                // Receiving twice would add the same cake to the outlet stock twice.
                if ($req->status !== 'delivered') {
                    DB::rollBack();
                    $message = $req->status === 'received'
                        ? 'This order is already received.'
                        : 'The factory has not delivered this order yet.';
                    if ($isAjax) {
                        return response()->json(['status' => 'error', 'message' => $message], 422);
                    }
                    Toastr::error($message);
                    return back();
                }

                if (!$request->outlet_store) {
                    DB::rollBack();
                    if ($isAjax) {
                        return response()->json(['status' => 'error', 'message' => 'Select A Store'], 422);
                    }
                    Toastr::error('Select A Store');
                    return back();
                }

                $updatableData = [
                    'status' => $request->status,
                    'outlet_receive_store_id' => $request->outlet_store
                ];

                foreach ($products as $product) {
                    InventoryTransaction::query()->create([
                        'store_id' => $req->factory_delivery_store_id,
                        'doc_type' => 'PO',
                        'doc_id' => $req->id,
                        'quantity' => $product->quantity,
                        'rate' => $product->unit_price,
                        'amount' => $product->quantity * $product->unit_price,
                        'date' => date('Y-m-d'),
                        'type' => -1,
                        'coi_id' => $product->coi_id,
                    ]);
                    InventoryTransaction::query()->create([
                        'store_id' => $request->outlet_store,
                        'doc_type' => 'PO',
                        'doc_id' => $req->id,
                        'quantity' => $product->quantity,
                        'rate' => $product->unit_price,
                        'amount' => $product->quantity * $product->unit_price,
                        'date' => date('Y-m-d'),
                        'type' => 1,
                        'coi_id' => $product->coi_id,
                    ]);
                }
            }

            if ($request->status == 'cancelled') {
                $sale_of_pre_order = $req->sale;
                if ($sale_of_pre_order) {
                    $delivery_of_pre_order = OthersOutletSale::where('invoice_number', $sale_of_pre_order->invoice_number)
                        ->where('outlet_id', $sale_of_pre_order->outlet_id)
                        ->orderByDesc('id')
                        ->first();
                    $customer = $sale_of_pre_order->customer;
                    $membership = $customer?->membership;
                    $membershipPointHistory = $customer
                        ? $customer->membershipPointHistories()->where('sale_id', $sale_of_pre_order->id)->first()
                        : null;
                    AccountTransaction::where([
                        'doc_type' => 'POS',
                        'doc_id' => $sale_of_pre_order->id,
                    ])->delete();
                    if ($membership && $membershipPointHistory) {
                        $membership->decrement('point', $membershipPointHistory->point);
                        $membershipPointHistory->delete();
                    }
                    if ($delivery_of_pre_order) {
                        $delivery_of_pre_order->delete();
                    }
                    $sale_of_pre_order->delete();
                }
            }

            if ($request->status == 'ready_to_delivery') {
                if (!$request->factory_store) {
                    DB::rollBack();
                    if ($isAjax) {
                        return response()->json(['status' => 'error', 'message' => 'Select A Store'], 422);
                    }
                    Toastr::error('Select A Store');
                    return back();
                }
                $store = Store::find($request->factory_store);
                $uid = generateUniqueUUID($store->doc_id, Production::class, 'uid', $store->doc_type == 'factory');
                $productionData = [
                    'uid' => $uid,
                    'store_id' => $store->id,
                    'factory_id' => $store->doc_id,
                    'date' => date('Y-m-d'),
                    'status' => 'completed',
                    'remark' => 'Auto Production From Pre Order',
                    'subtotal' => 0,
                    'total_quantity' => 0,
                    'created_by' => auth()->user()->id,
                ];
                $production = Production::query()->create($productionData);

                $totalRate = 0;
                $totalQty = 0;
                foreach ($req->items as $item) {
                    $qty = $item->quantity;
                    $rate = $item->unit_price;
                    $amount = $qty * $rate;
                    $totalRate += $amount;
                    $totalQty += $qty;
                    $itemData = [
                        'coi_id' => $item->coi_id,
                        'rate' => $rate,
                        'quantity' => $qty,
                    ];
                    $production->items()->create($itemData);
                    // Inventory Transaction Effect
                    InventoryTransaction::query()->create([
                        'store_id' => $production->store_id,
                        'doc_type' => 'FGP',
                        'doc_id' => $production->id,
                        'quantity' => $qty,
                        'rate' => $rate,
                        'amount' => $amount,
                        'date' => $production->date,
                        'type' => 1,
                        'coi_id' => $item->coi_id,
                    ]);

                }
                $production->update([
                    'subtotal' => $totalRate,
                    'total_quantity' => $totalQty,
                ]);
            }

            $req->update($updatableData);

            DB::commit();
            if ($request->status == 'received') {
                forgetPosTransactionAbleStockMap((int) $request->outlet_store);
            }
        } catch (\Exception $exception) {
            DB::rollBack();
            \Log::emergency("File:" . $exception->getFile() . "Line:" . $exception->getLine() . "Message:" . $exception->getMessage());
            if ($isAjax) {
                return response()->json(['status' => 'error', 'message' => 'Something went wrong!.'], 500);
            }
            Toastr::info('Something went wrong!.', '', ["progressBar" => true]);
            return back();
        }
        if ($isAjax) {
            return response()->json([
                'status' => 'success',
                'message' => 'Pre Order Status Updated Successfully!.',
            ]);
        }
        Toastr::success('Pre Order Status Updated Successfully!.', '', ["progressBar" => true]);
        return redirect()->route('pre-orders.index');
    }

    private function loadPreOrderForDisplay(int $id): PreOrder
    {
        $preOrder = PreOrder::query()
            ->select([
                'id',
                'order_number',
                'order_date',
                'delivery_date',
                'delivery_time',
                'size',
                'flavour',
                'cake_message',
                'remark',
                'status',
                'subtotal',
                'discount',
                'grand_total',
                'advance_amount',
                'customer_id',
                'outlet_id',
                'delivery_point_id',
                'sale_id',
                'image',
            ])
            ->with([
                'customer:id,name,mobile,type',
                'attachments:id,pre_order_id,image',
            ])
            ->findOrFail($id);

        $outletIds = array_values(array_unique(array_filter([
            $preOrder->outlet_id,
            $preOrder->delivery_point_id,
        ])));

        if ($outletIds !== []) {
            $outlets = Outlet::query()
                ->whereIn('id', $outletIds)
                ->get(['id', 'name'])
                ->keyBy('id');

            $preOrder->setRelation('outlet', $outlets->get($preOrder->outlet_id));
            $preOrder->setRelation('deliveryPoint', $outlets->get($preOrder->delivery_point_id));
        } else {
            $preOrder->setRelation('outlet', null);
            $preOrder->setRelation('deliveryPoint', null);
        }

        $preOrder->setRelation(
            'sale',
            $preOrder->sale_id
                ? Sale::query()
                    ->select(['id', 'delivery_charge', 'additional_charge'])
                    ->find($preOrder->sale_id)
                : null
        );

        $preOrder->setRelation('items', $this->loadPreOrderLineItems($preOrder->id));

        return $preOrder;
    }

    private function loadPreOrderLineItems(int $preOrderId)
    {
        return DB::table('pre_order_items as items')
            ->join('chart_of_inventories as coi', 'items.coi_id', '=', 'coi.id')
            ->leftJoin('chart_of_inventories as grp', 'coi.parent_id', '=', 'grp.id')
            ->leftJoin('units', 'coi.unit_id', '=', 'units.id')
            ->where('items.pre_order_id', $preOrderId)
            ->orderBy('items.id')
            ->get([
                'items.id',
                'items.quantity',
                'items.unit_price',
                'items.discount',
                'coi.name as coi_name',
                'grp.name as group_name',
                'units.name as unit_name',
            ])
            ->map(fn ($row) => (object) [
                'id' => $row->id,
                'quantity' => $row->quantity,
                'unit_price' => $row->unit_price,
                'discount' => $row->discount,
                'coi' => (object) [
                    'name' => $row->coi_name,
                    'parent' => $row->group_name ? (object) ['name' => $row->group_name] : null,
                    'unit' => $row->unit_name ? (object) ['name' => $row->unit_name] : null,
                ],
                'product' => (object) [
                    'unit' => $row->unit_name ? (object) ['name' => $row->unit_name] : null,
                ],
            ]);
    }
}
