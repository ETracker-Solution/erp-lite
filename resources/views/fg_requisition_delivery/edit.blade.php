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

                            <form action="{{ route('fg-requisition-deliveries.update', encrypt($fgRequisitionDelivery->id)) }}" method="POST" id="js-delivery-edit-form">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="confirm_over" id="js-confirm-over" value="0">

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
                                                               data-coi="{{ $item->coi_id }}"
                                                               data-name="{{ $item->coi->name ?? '' }}"
                                                               data-saved="{{ (float) $item->quantity }}"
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
                                    @php
                                        $currentDeliveryStatus = old('delivery_status', $fgRequisitionDelivery->requisition->delivery_status ?? 'full');
                                    @endphp
                                    <div class="col-md-5 mt-2">
                                        <div class="form-group mb-0">
                                            <label for="delivery_status">Delivery Status <span class="text-danger">*</span></label>
                                            <select name="delivery_status" id="delivery_status"
                                                    class="form-control @error('delivery_status') is-invalid @enderror" required>
                                                <option value="full" @selected($currentDeliveryStatus === 'full')>Full Delivery</option>
                                                <option value="partial" @selected($currentDeliveryStatus === 'partial')>Partial</option>
                                                <option value="close" @selected($currentDeliveryStatus === 'close')>Partial &amp; Close</option>
                                            </select>
                                            <small class="text-muted">Partial keeps the rest open for production; Partial &amp; Close drops it.</small>
                                        </div>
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

            const requested = @json((object) $requisitionItemQtys->toArray());
            const otherDelivered = @json((object) $otherDeliveredQtys->toArray());

            // Same comparison as the server: whole requisition, all of its deliveries.
            function compareWithRequisition() {
                const rows = {};
                $('.js-delivery-qty').each(function () {
                    const coi = $(this).data('coi');
                    rows[coi] = rows[coi] || {name: $(this).data('name'), now: 0, saved: 0};
                    rows[coi].now += parseFloat($(this).val()) || 0;
                    rows[coi].saved += parseFloat($(this).data('saved')) || 0;
                });
                const over = [];
                let short = false;
                new Set(Object.keys(rows).concat(Object.keys(requested))).forEach(function (coi) {
                    const row = rows[coi] || {now: 0, saved: 0};
                    const need = parseFloat(requested[coi]) || 0;
                    const diff = row.now + (parseFloat(otherDelivered[coi]) || 0) - need;
                    if (diff > 0.0001 && row.now > row.saved + 0.0001) {
                        over.push(row.name + ': requisition ' + need + ', delivery ' + (need + diff).toFixed(2) + ' (+' + diff.toFixed(2) + ')');
                    } else if (diff < -0.0001) {
                        short = true;
                    }
                });
                return {over: over, short: short};
            }

            $('#js-delivery-edit-form').on('submit', function (e) {
                const result = compareWithRequisition();
                $('#js-confirm-over').val(0);

                if (result.short && $('#delivery_status').val() === 'full') {
                    e.preventDefault();
                    toastr.warning('Some items are less than the requisition. Choose Partial or Partial & Close.', '', {closeButton: true, progressBar: true});
                    $('#delivery_status').focus();
                    return;
                }
                if (result.over.length) {
                    if (!window.confirm('More than the requisition:\n\n' + result.over.join('\n') + '\n\nSave anyway?')) {
                        e.preventDefault();
                        return;
                    }
                    $('#js-confirm-over').val(1);
                }
            });
        });
    </script>
@endpush
