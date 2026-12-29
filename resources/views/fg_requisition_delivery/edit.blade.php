@extends('layouts.app')
@section('title')
    FG Requisition Delivery Edit
@endsection
@section('content')
    @php
        $links = [
            'Home' => route('dashboard'),
            'FG Requisition Delivery' => route('fg-requisition-deliveries.index'),
            'Edit' => '',
        ];
    @endphp
    <x-breadcrumb title="FG Requisition Delivery Edit" :links="$links"/>

    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="card card-info">
                        <div class="card-header">
                            <h3 class="card-title mb-0">
                                Edit Delivery {{ $fgRequisitionDelivery->uid ?: ('#' . $fgRequisitionDelivery->id) }}
                                <span class="ml-2">{!! showStatus($fgRequisitionDelivery->status) !!}</span>
                            </h3>
                            <div class="card-tools">
                                <a href="{{ route('fg-requisition-deliveries.index') }}" class="btn btn-sm btn-primary">
                                    <i class="fa fa-list"></i> List
                                </a>
                            </div>
                        </div>
                        <div class="invoice p-3 mb-3">
                            <div class="row invoice-info mb-3">
                                <div class="col-sm-4 invoice-col">
                                    <p class="mb-1"><b>FGRD No :</b> {{ $fgRequisitionDelivery->uid ?: '—' }}</p>
                                    <p class="mb-1"><b>FGR No :</b> {{ $fgRequisitionDelivery->requisition->uid ?? 'Not Available' }}</p>
                                    <p class="mb-1"><b>Date :</b> {{ $fgRequisitionDelivery->date }}</p>
                                </div>
                                <div class="col-sm-4 invoice-col">
                                    <p class="mb-1"><b>From Store :</b> {{ $fgRequisitionDelivery->fromStore->name ?? '—' }}</p>
                                    <p class="mb-1"><b>To Store :</b> {{ $fgRequisitionDelivery->toStore->name ?? '—' }}</p>
                                    <p class="mb-1"><b>Status :</b> {!! showStatus($fgRequisitionDelivery->status) !!}</p>
                                </div>
                                <div class="col-sm-4 invoice-col">
                                    <p class="mb-1"><b>Outlet :</b> {{ $fgRequisitionDelivery->requisition?->outlet?->name ?? '—' }}</p>
                                    <p class="mb-1"><b>Address :</b> {{ $fgRequisitionDelivery->requisition?->outlet?->address ?? '—' }}</p>
                                </div>
                            </div>

                            <form action="{{ route('fg-requisition-deliveries.update', encrypt($fgRequisitionDelivery->id)) }}" method="POST">
                                @csrf
                                @method('PUT')

                                <div class="row">
                                    <div class="col-12 table-responsive">
                                        <table class="table table-bordered table-striped table-sm">
                                            <thead class="thead-light">
                                            <tr>
                                                <th style="width:5%">#</th>
                                                <th>Group</th>
                                                <th>Item</th>
                                                <th>Unit</th>
                                                <th class="text-right">Requisition QTY</th>
                                                <th class="text-right" style="width:16%">Delivery QTY</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @foreach ($fgRequisitionDelivery->items as $item)
                                                @php
                                                    $requisition_qty = (float) ($requisitionItemQtys[$item->coi_id] ?? 0);
                                                    $delivery_qty = old('items.' . $item->id, $item->quantity);
                                                @endphp
                                                <tr>
                                                    <td>{{ $loop->iteration }}</td>
                                                    <td>{{ $item->coi->parent->name ?? '' }}</td>
                                                    <td>{{ $item->coi->name ?? '' }}</td>
                                                    <td>{{ $item->coi->unit->name ?? '' }}</td>
                                                    <td class="text-right">{{ number_format($requisition_qty, 2) }}</td>
                                                    <td>
                                                        <input type="number"
                                                               step="0.01"
                                                               min="0"
                                                               required
                                                               class="form-control form-control-sm text-right js-delivery-qty @error('items.' . $item->id) is-invalid @enderror"
                                                               name="items[{{ $item->id }}]"
                                                               value="{{ $delivery_qty }}">
                                                        @error('items.' . $item->id)
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                        @enderror
                                                    </td>
                                                </tr>
                                            @endforeach
                                            </tbody>
                                            <tfoot>
                                            <tr class="bg-light">
                                                <th colspan="5" class="text-right">Total Delivery QTY</th>
                                                <th class="text-right" id="js-total-delivery-qty">
                                                    {{ number_format((float) $fgRequisitionDelivery->items->sum('quantity'), 2) }}
                                                </th>
                                            </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                    <div class="col-12 mt-2 d-flex justify-content-end">
                                        <a href="{{ route('fg-requisition-deliveries.index') }}" class="btn btn-secondary mr-2">Cancel</a>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fa fa-save"></i> Update
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
@push('script')
    <script>
        $(document).ready(function () {
            function recalculateTotalQty() {
                let total = 0;
                $('.js-delivery-qty').each(function () {
                    const val = parseFloat($(this).val());
                    if (!isNaN(val) && val > 0) {
                        total += val;
                    }
                });
                $('#js-total-delivery-qty').text(total.toFixed(2));
            }

            $(document).on('input change', '.js-delivery-qty', recalculateTotalQty);
            recalculateTotalQty();
        });
    </script>
@endpush
