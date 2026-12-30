<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Requisition extends Model
{
    use HasFactory;

    protected $guarded = ['id'];


    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function items()
    {
        return $this->hasMany(RequisitionItem::class);
    }

    public function deliveries()
    {
        return $this->hasMany(RequisitionDelivery::class, 'requisition_id');
    }

//    public static function availableRequisitions()
//    {
//        $requisitions = \App\Models\Requisition::where('production_house_id', auth('factory')->user()->production_house_id)->where('status', '=', 'approved')->get();
//        $available_requisitions = [];
//        foreach ($requisitions as $requisition) {
//            $quantity = 0;
//            foreach ($requisition->deliveries as $delivery) {
//                $quantity += $delivery->items->sum('quantity');
//            }
//            if ($requisition->items->sum('quantity') > $quantity) {
//                $available_requisitions[] = $requisition;
//            }
//        }
//        return $available_requisitions;
//    }
//
//    public function availableItems()
//    {
//        foreach ($this->items as $key => $item) {
//            $this->items[$key]->quantity -= DeliveryItem::where('product_id', $item->product_id)
//                ->where('requisition_id', $this->id)
//                ->sum('quantity');
//        }
//        return $this->items;
//    }

    public static function availableRequisitions($type, $store_id)
    {
        return static::availableRequisitionsQuery()
            ->where(['from_store_id' => $store_id, 'type' => $type, 'status' => 'approved'])
            ->whereIn('delivery_status', ['pending', 'partial'])
            ->get();
    }

    public function availableItems()
    {
        $this->loadMissing('items');
        $delivered = RequisitionDeliveryItem::query()
            ->select('coi_id', DB::raw('SUM(quantity) as qty'))
            ->where('requisition_id', $this->id)
            ->groupBy('coi_id')
            ->pluck('qty', 'coi_id');

        foreach ($this->items as $item) {
            $item->quantity -= $delivered[$item->coi_id] ?? 0;
        }
        return $this->items;
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function outlet()
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public function productionHouse()
    {
        return $this->belongsTo(ProductionHouse::class);
    }

    public function fromStore()
    {
        return $this->belongsTo(Store::class, 'from_store_id');
    }

    public function toStore()
    {
        return $this->belongsTo(Store::class, 'to_store_id');
    }

    /**
     * Requisitions with at least one item still to be delivered. Measured per item: sending more
     * of one item does not make up for another item that is short.
     */
    public static function availableRequisitionsQuery()
    {
        return static::query()
            ->select('requisitions.*')
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('requisition_items as ri')
                    ->whereColumn('ri.requisition_id', 'requisitions.id')
                    ->whereNotNull('ri.coi_id')
                    ->groupBy('ri.requisition_id', 'ri.coi_id')
                    ->havingRaw('SUM(ri.quantity) > COALESCE((
                        SELECT SUM(rdi.quantity)
                        FROM requisition_delivery_items as rdi
                        JOIN requisition_deliveries as rd ON rd.id = rdi.requisition_delivery_id
                        WHERE rd.requisition_id = ri.requisition_id AND rdi.coi_id = ri.coi_id
                    ), 0)');
            });
    }

    /**
     * Quantity still to be delivered, one row per requisition and item (only what is above zero).
     *
     * @return \Illuminate\Support\Collection<int, object{requisition_id:int, outlet_id:?int, coi_id:int, qty:float}>
     */
    public static function remainingItems($requisitionIds)
    {
        $requisitionIds = collect($requisitionIds)->filter()->unique()->values();
        if ($requisitionIds->isEmpty()) {
            return collect();
        }

        $delivered = DB::table('requisition_delivery_items as rdi')
            ->join('requisition_deliveries as rd', 'rd.id', '=', 'rdi.requisition_delivery_id')
            ->whereIn('rd.requisition_id', $requisitionIds)
            ->groupBy('rd.requisition_id', 'rdi.coi_id')
            ->selectRaw('rd.requisition_id, rdi.coi_id, SUM(rdi.quantity) as qty')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->requisition_id . ':' . $row->coi_id => (float) $row->qty]);

        return DB::table('requisition_items as ri')
            ->join('requisitions as r', 'r.id', '=', 'ri.requisition_id')
            ->whereIn('ri.requisition_id', $requisitionIds)
            ->whereNotNull('ri.coi_id')
            ->groupBy('ri.requisition_id', 'r.outlet_id', 'ri.coi_id')
            ->selectRaw('ri.requisition_id, r.outlet_id, ri.coi_id, SUM(ri.quantity) as qty')
            ->get()
            ->map(function ($row) use ($delivered) {
                $row->qty = round((float) $row->qty - ($delivered[$row->requisition_id . ':' . $row->coi_id] ?? 0), 4);

                return $row;
            })
            ->filter(fn ($row) => $row->qty > 0)
            ->values();
    }

    public static function todayFGAvailableRequisitions($to_factory_id)
    {
        return static::availableRequisitionsQuery()
            ->where('to_factory_id', $to_factory_id)
            ->where('type', 'FG')
            ->where('status', 'approved')
            ->whereIn('delivery_status', ['pending', 'partial'])
            ->get()
            ->all();
    }
}
