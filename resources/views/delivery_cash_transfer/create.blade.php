@extends('layouts.app')
@section('title', 'Delivery Cash Transfer Entry')
@push('style')

@endpush
@section('content')
    @php
        $links = [
            'Home' => route('dashboard'),
            'Accounts Module'=>'',
            'General Accounts'=>'',
            'Delivery Cash Transfer Entry' => '',
        ];
    @endphp
    <x-breadcrumb title='Delivery Cash Transfer' :links="$links"/>
    <!-- Basic Inputs start -->
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-12">
                    <div class="row">
                        <div class="col-md-12">
                            <div class="card card-info">
                                <div class="card-header">
                                    <h4 class="card-title">Account Type</h4>
                                    <div class="card-tools">
                                        <a href="{{route('delivery-cash-transfers.index')}}">
                                            <button class="btn btn-sm btn-primary"><i class="fa fa-list" aria-hidden="true"></i>
                                                &nbsp;See List
                                            </button>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <form action="{{ route('delivery-cash-transfers.store') }}" method="POST" class="prevent-enter-submit" enctype="multipart/form-data">
                                @csrf
                                <input type="hidden" name="submission_token"
                                       value="{{ session()->get('submission_token') ?? Str::random(40) }}">
                                {{-- <div class="card">
                                    <div class="card-header">
                                        <h4 class="card-title">Account Type</h4>
                                    </div>
                                    <hr style="margin: 0;"> --}}
                                <div class="card-body">
                                    <div class="col-md-12">
                                        <div class="card">
                                            <div class="card-body">
                                                <div class="row">
                                                    <div class="col-xl-4 col-md-4 col-12">
                                                        <div class="form-group">
                                                            <label for="uid">Others Outlet Invoice</label>
                                                            <select class="form-control"
                                                                    id="invoice_number"
                                                                    style="width:100%">
                                                                <option value="">---Select One---</option>
                                                            </select>
                                                            <input type="hidden" name="sale_id">
                                                            <small class="text-muted">Type invoice number to search</small>
                                                        </div>
                                                    </div>
                                                    <div class="col-xl-4 col-md-4 col-12">
                                                        <div class="form-group">
                                                            <label for="date">Date</label>
                                                            <div class="input-group date" id="reservationdate"
                                                                 data-target-input="nearest">
                                                                <input type="text" name="date" value="{{ date('Y-m-d') }}" class="form-control datetimepicker-input"
                                                                       data-target="#reservationdate" />
                                                                <div class="input-group-append" data-target="#reservationdate"
                                                                     data-toggle="datetimepicker">
                                                                    <div class="input-group-text"><i class="fa fa-calendar"></i>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-xl-4 col-md-4 col-12">
                                                        <div class="form-group">
                                                            <label for="credit_account_id">Transfer From</label>
                                                            <select class="form-control" name="credit_account_id_display"
                                                                    id="credit_account_id" disabled>
                                                                <option value="">---Select Account---</option>
                                                                @foreach ($chartOfAccounts as $row)
                                                                    <option value="{{ $row->id }}" {{ old('credit_account_id') == $row->id ? 'selected' : '' }}>{{ $row->name }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                            <input type="hidden" name="credit_account_id" value="{{ old('credit_account_id') }}">
                                                            <small class="text-muted">Filled automatically from the account the delivery cash was received in.</small>
                                                            <div id="transfer-lines" class="mt-2" style="display:none;">
                                                                <div class="alert alert-info py-2 mb-0 small">
                                                                    <strong>Split payment:</strong> one transfer will be created per account.
                                                                    <ul class="mb-0 pl-3" id="transfer-lines-list"></ul>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                {{-- </div> --}}
                                {{-- <div class="card">
                                    <div class="card-header">
                                        <h4 class="card-title">Account Type</h4>
                                    </div> --}}
                                <hr style="margin: 0;">
                                <div class="card-body">
                                    <div class="col-md-12">
                                        <div class="card">
                                            <div class="card-body">
                                                <div class="row">
                                                    <div class="col-md-6">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="col-xl-12 col-md-12 col-12">
                                                            <div class="form-group">
                                                                <label for="debit_account_id">Transfer To</label>
                                                                <select class="form-control select2" name="debit_account_id"
                                                                        id="debit_account_id">
                                                                    <option value="">---Select Account---</option>
                                                                    @foreach ($toChartOfAccounts as $row)
                                                                        <option value="{{ $row->id }}" {{ old('debit_account_id') == $row->id ? 'selected' : '' }}>{{ $row->name }}
                                                                        </option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="col-xl-12 col-md-12 col-12">
                                                            <div class="form-group">
                                                                <label for="amount">Amount</label>
                                                                <input type="number" class="form-control" id="amount"
                                                                       name="amount" placeholder="Select an invoice"
                                                                       value="{{ old('amount') }}" readonly>
                                                                <small class="text-muted">Cash received at delivery (after change), taken from the invoice.</small>
                                                                @if ($errors->has('amount'))
                                                                    <small class="text-danger">{{ $errors->first('amount') }}</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                        <div class="col-xl-12 col-md-12 col-12">
                                                            <div class="form-group">
                                                                <label for="reference_no">Referance No</label>
                                                                <input type="text" class="form-control" id="reference_no"
                                                                       name="reference_no" placeholder="Enter Referance No"
                                                                       value="{{ old('reference_no') }}">
                                                                @if ($errors->has('reference_no'))
                                                                    <small class="text-danger">{{ $errors->first('reference_no') }}</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                        <div class="col-xl-12 col-md-12 col-12">
                                                            <div class="form-group">
                                                                <label for="narration">Description</label>
                                                                <textarea class="form-control" name="narration" id="narration" cols="" rows="3" placeholder="Enter Description">{{ old('narration') }}</textarea>
                                                                @if ($errors->has('narration'))
                                                                    <small class="text-danger">{{ $errors->first('narration') }}</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <button class="float-right btn btn-info waves-effect waves-float waves-light"
                                            type="submit" onclick="return confirm('Are you sure?');">Save</button>
                                </div>
                                {{-- <div class="card-footer">
                                    <button class="float-right btn btn-info waves-effect waves-float waves-light"
                                        type="submit" onclick="return confirm('Are you sure?');">Save</button>
                                </div> --}}
                                {{-- </div> --}}
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
@push('js_scripts')
    <script>
        $(function () {
            var $invoice = $('#invoice_number');

            if (!$invoice.length || typeof $.fn.select2 !== 'function') {
                return;
            }

            $invoice.select2({
                width: '100%',
                placeholder: '---Select One---',
                allowClear: true,
                minimumInputLength: 0,
                ajax: {
                    url: @json(route('delivery-cash-transfers.invoices')),
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return {q: params.term || ''};
                    },
                    processResults: function (data) {
                        return {results: data.results || []};
                    },
                    cache: true
                }
            });

            // Each selection gets a number; a slower, older response is ignored so it can never
            // fill the form for an invoice that is no longer selected.
            var loadSeq = 0;

            function resetDetails() {
                $('input[name=sale_id]').val('');
                $('input[name=amount]').val('');
                $('select[name=credit_account_id_display]').val('').trigger('change');
                $('input[name=credit_account_id]').val('');
                $('#transfer-lines').hide();
                $('#transfer-lines-list').empty();
            }

            $invoice.on('select2:select', function (e) {
                var id = String(e.params.data.id);
                var seq = ++loadSeq;
                resetDetails();

                $.get(@json(route('delivery-cash-transfers.invoice', ['id' => '__ID__'])).replace('__ID__', id))
                    .done(function (data) {
                        if (seq !== loadSeq || String($invoice.val()) !== id) {
                            return;
                        }
                        $('input[name=sale_id]').val(data.id);
                        $('input[name=amount]').val(data.amount);
                        if (data.paid_account) {
                            $('select[name=credit_account_id_display]').val(data.paid_account).trigger('change');
                            $('input[name=credit_account_id]').val(data.paid_account);
                        }
                        var lines = data.lines || [];
                        if (lines.length > 1) {
                            lines.forEach(function (l) {
                                $('<li>').text(l.name + ': ' + Number(l.amount).toFixed(2)).appendTo('#transfer-lines-list');
                            });
                            $('#transfer-lines').show();
                        }
                    })
                    .fail(function (xhr) {
                        if (seq !== loadSeq) {
                            return;
                        }
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to load invoice details';
                        $invoice.val(null).trigger('change');
                        resetDetails();
                        if (window.toastr) {
                            toastr.error(msg, {closeButton: true, progressBar: true});
                        }
                    });
            });

            $invoice.on('select2:clear', function () {
                ++loadSeq;
                resetDetails();
            });
        });
    </script>
@endpush
