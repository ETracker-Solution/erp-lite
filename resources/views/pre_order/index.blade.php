@extends('layouts.app')
@section('title')
    Pre Order List
@endsection
@section('content')
    @php
        $links = [
        'Home'=>route('dashboard'),
        'Pre Order list'=>''
        ]
    @endphp
    <x-breadcrumb title='Pre Order' :links="$links"/>
    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="card card-info">
                        <div class="card-header">
                            <h3 class="card-title mb-0">Pre Order List</h3>
                        </div>
                        <div class="card-body">
                            <div class="erp-filters mb-3">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="filter_by">Filter By</label>
                                            <select name="filter_by" id="filter_by" class="form-control">
                                                <option value="">All</option>
                                                <option value="delivery_date">Delivery</option>
                                                <option value="order_date">Ordered</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="status">Status</label>
                                            <select name="status" id="status" class="form-control">
                                                <option value="">All</option>
                                                <option value="pending">Pending</option>
                                                <option value="approved">Approved</option>
                                                <option value="delivered">Delivered</option>
                                                <option value="received">Received</option>
                                            </select>
                                        </div>
                                    </div>
                                    @if(!isset(auth()->user()?->employee?->outlet_id))
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label for="outlet_id">Outlet</label>
                                                <select name="outlet_id" id="outlet_id" class="form-control">
                                                    <option value="">All</option>
                                                    @foreach($outlets as $outlet)
                                                        <option value="{{ $outlet->id }}">{{ $outlet->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                    @endif
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="from_date">From Date</label>
                                            <input type="date" name="from_date" id="from_date" class="form-control">
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="to_date">To Date</label>
                                            <input type="date" name="to_date" id="to_date" class="form-control">
                                        </div>
                                    </div>
                                    <div class="col-md-3 d-flex align-items-end mb-3">
                                        <button class="btn btn-primary mr-2" type="button" id="search-btn">Search</button>
                                        <form method="GET" action="{{ route('pre-order.excel.export','xlsx') }}"
                                              id="excelForm" class="mb-0">
                                            @csrf
                                            <button class="btn btn-success" type="button" id="excel-btn">EXCEL</button>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <div class="table-responsive pre-order-table-wrap">
                                <table id="dataTable" class="table table-bordered table-hover table-sm w-100 mb-0">
                                    {{-- filled by DataTables --}}
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /.row -->

        </div><!-- /.container-fluid -->
        <!-- Modal -->
        <div class="modal fade" id="deliverModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"
             aria-hidden="true">
            <div class="modal-dialog" role="document">
                <form method="POST" id="deliverForm">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="status" value="delivered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="exampleModalLabel">Deliver Pre Order</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <div class="form-group">
                                <label for="">Select Store</label>
                                <select name="factory_store" id="" class="form-control">
                                    <option value="">Choose One</option>
                                    @foreach($factoryStores as $store)
                                        <option value="{{ $store->id }}">{{ $store->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                            <button type="button" class="btn btn-primary do-deliver">Confirm Delivery</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <div class="modal fade" id="receiveModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"
             aria-hidden="true">
            <div class="modal-dialog" role="document">
                <form method="POST" id="receiveForm">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="status" value="received">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="exampleModalLabel">Receive Pre Order</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <div class="form-group">
                                <label for="">Select Store</label>
                                <select name="outlet_store" id="" class="form-control">
                                    <option value="">Choose One</option>
                                    @foreach($outletStores as $store)
                                        <option value="{{ $store->id }}">{{ $store->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                            <button type="button" class="btn btn-primary do-receive">Confirm Receive</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <div class="modal fade" id="productionModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"
             aria-hidden="true">
            <div class="modal-dialog" role="document">
                <form method="POST" id="productionForm">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="status" value="ready_to_delivery">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="exampleModalLabel">Production Pre Order</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <div class="form-group">
                                <label for="">Select Store</label>
                                <select name="factory_store" id="" class="form-control">
                                    <option value="">Choose One</option>
                                    @foreach($factoryStores as $store)
                                        <option value="{{ $store->id }}">{{ $store->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                            <button type="button" class="btn btn-primary do-production">Confirm Production</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </section>
    <!-- /.content -->
@endsection
@section('css')
    <!-- DataTables -->
    <link rel="stylesheet" href="{{ asset('assets/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css')}}">
@endsection
@push('style')
    <style>
        /* Keep all columns visible: scroll inside the window instead of DataTables hiding them */
        .pre-order-table-wrap {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        #dataTable {
            width: 100% !important;
        }

        #dataTable th,
        #dataTable td {
            white-space: nowrap;
            vertical-align: middle;
        }

        .dataTables_wrapper .dataTables_scroll {
            width: 100%;
        }
    </style>
@endpush
@section('js')
    <!-- DataTables -->
    <script src="{{ asset('assets/plugins/datatables/jquery.dataTables.min.js')}}"></script>
    <script src="{{ asset('assets/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js')}}"></script>
@endsection
@push('script')
    <!-- page script -->
    <script>

        let table;
        const PRE_ORDER_FILTER_KEYS = {
            filter_by: 'pre_order_filter_by',
            from_date: 'pre_order_from_date',
            to_date: 'pre_order_to_date',
            status: 'pre_order_status',
            outlet_id: 'pre_order_outlet_id'
        };
        const PRE_ORDER_DT_STATE_KEY = 'pre_order_datatable_state';

        function saveFilterValue(key, value) {
            if (value) {
                sessionStorage.setItem(key, value);
            } else {
                sessionStorage.removeItem(key);
            }
        }

        function saveAllFilters() {
            saveFilterValue(PRE_ORDER_FILTER_KEYS.filter_by, $('select[name="filter_by"]').val());
            saveFilterValue(PRE_ORDER_FILTER_KEYS.status, $('select[name="status"]').val());
            saveFilterValue(PRE_ORDER_FILTER_KEYS.outlet_id, $('select[name="outlet_id"]').val());
            saveFilterValue(PRE_ORDER_FILTER_KEYS.from_date, $('input[name="from_date"]').val());
            saveFilterValue(PRE_ORDER_FILTER_KEYS.to_date, $('input[name="to_date"]').val());
        }

        function restoreSavedFilters() {
            if (sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.filter_by)) {
                $('select[name="filter_by"]').val(sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.filter_by));
            }
            if (sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.from_date)) {
                $('input[name="from_date"]').val(sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.from_date));
            }
            if (sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.to_date)) {
                $('input[name="to_date"]').val(sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.to_date));
            }
            if (sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.status)) {
                $('select[name="status"]').val(sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.status));
            }
            if (sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.outlet_id)) {
                $('select[name="outlet_id"]').val(sessionStorage.getItem(PRE_ORDER_FILTER_KEYS.outlet_id));
            }
        }

        function reloadTableKeepingPage() {
            if (!table) {
                return;
            }
            table.ajax.reload(function () {
                const info = table.page.info();
                if (info.pages > 0 && info.page >= info.pages) {
                    table.page(info.pages - 1).draw(false);
                }
            }, false);
        }

        function submitStatusUpdateAjax(options) {
            const { url, data, button, modal, onComplete } = options;
            if (button && button.length) {
                button.prop('disabled', true);
            }

            $.ajax({
                url: url,
                type: 'POST',
                data: data,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                success: function (response) {
                    if (modal && modal.length) {
                        modal.modal('hide');
                    }
                    toastr.success(response.message || 'Pre Order Status Updated Successfully!.', '', {
                        progressBar: true
                    });
                    reloadTableKeepingPage();
                },
                error: function (xhr) {
                    let message = 'Something went wrong!.';
                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    }
                    toastr.error(message, '', {
                        progressBar: true
                    });
                },
                complete: function () {
                    if (button && button.length) {
                        button.prop('disabled', false);
                    }
                    if (typeof onComplete === 'function') {
                        onComplete();
                    }
                }
            });
        }

        $(document).ready(function () {
            restoreSavedFilters();

            table = $('#dataTable').DataTable({
                stateSave: true,
                stateDuration: -1,
                stateSaveCallback: function (settings, data) {
                    sessionStorage.setItem(PRE_ORDER_DT_STATE_KEY, JSON.stringify(data));
                },
                stateLoadCallback: function () {
                    try {
                        const raw = sessionStorage.getItem(PRE_ORDER_DT_STATE_KEY);
                        return raw ? JSON.parse(raw) : null;
                    } catch (e) {
                        return null;
                    }
                },
                responsive: false,
                scrollX: true,
                autoWidth: false,
                serverSide: true,
                processing: true,
                ajax: {
                    url: "{{ route('pre-orders.index') }}",
                    data: function (d) {
                        d.filter_by = $('select[name="filter_by"]').val();
                        d.status = $('select[name="status"]').val();
                        d.outlet_id = $('select[name="outlet_id"]').val();
                        d.from_date = $('input[name="from_date"]').val();
                        d.to_date = $('input[name="to_date"]').val();
                    }
                },
                columns: [{
                    data: "DT_RowIndex",
                    title: "SL",
                    name: "DT_RowIndex",
                    searchable: false,
                    orderable: false
                },
                    {
                        data: "order_number",
                        title: "Order No",
                        searchable: true,
                        "defaultContent": '<span class="text-danger">N/A</span>'
                    },
                    {
                        data: "customer.name",
                        title: "Customer",
                        searchable: true
                    }, {
                        data: "outlet.name",
                        title: "Order From",
                        searchable: true,
                        "defaultContent": '<span class="text-danger">N/A</span>'
                    }, {
                        data: "delivery_point.name",
                        name: "delivery_point.name",
                        title: "Delivery From",
                        "defaultContent": '<span class="text-danger">N/A</span>',
                        searchable: false
                    },
                    {
                        data: "subtotal",
                        title: "Subtotal",
                        searchable: true
                    },
                    {
                        data: "status",
                        title: "Status",
                        searchable: false
                    },
                    {
                        data: "delivery_date",
                        title: "Delivery Date",
                        searchable: true
                    },
                    {
                        data: "order_date",
                        title: "Order Date",
                        searchable: true
                    },
                    {
                        data: "due_amount",
                        title: "Due Amount",
                        searchable: false
                    },
                    {
                        data: "action",
                        title: "Action",
                        orderable: false,
                        searchable: false
                    },
                ],
            });

            // Keep table sized to the content area on sidebar/window resize
            $(window).on('resize.preOrderTable', function () {
                if (table) {
                    table.columns.adjust();
                }
            });

            $('select[name="status"], select[name="outlet_id"]').on('change', function () {
                saveFilterValue(PRE_ORDER_FILTER_KEYS.status, $('select[name="status"]').val());
                saveFilterValue(PRE_ORDER_FILTER_KEYS.outlet_id, $('select[name="outlet_id"]').val());
                recallDatatable();
            });
        });

        $('#search-btn').on('click', function () {
            saveAllFilters();
            recallDatatable();
        });

        function recallDatatable() {
            table.draw(true);
        }

        let preOrderId;
        let preOrderNo;
        let submitUrl;

        $('#deliverModal').on('show.bs.modal', function (event) {
            const button = $(event.relatedTarget);
            preOrderId = button.data('id');
            preOrderNo = button.data('order-no') || preOrderId;
            submitUrl = "/pre-orders.status-update/" + preOrderId;
            $('#deliverForm select[name="factory_store"]').val('');
            $('.do-deliver').prop('disabled', false);
        });

        $('#productionModal').on('show.bs.modal', function (event) {
            const button = $(event.relatedTarget);
            preOrderId = button.data('id');
            preOrderNo = button.data('order-no') || preOrderId;
            submitUrl = "/pre-orders.status-update/" + preOrderId;
            $('#productionForm select[name="factory_store"]').val('');
            $('.do-production').prop('disabled', false);
        });

        $('#receiveModal').on('show.bs.modal', function (event) {
            const button = $(event.relatedTarget);
            preOrderId = button.data('id');
            preOrderNo = button.data('order-no') || preOrderId;
            submitUrl = "/pre-orders.status-update/" + preOrderId;
            $('#receiveForm select[name="outlet_store"]').val('');
            $('.do-receive').prop('disabled', false);
        });

        $(document).on('submit', '.pre-order-status-form', function (e) {
            e.preventDefault();
            const form = $(this);
            const actionType = form.data('action') || 'update';
            const title = form.data('confirm-title') || 'Are you sure?';
            const text = form.data('confirm-text') || 'Do you want to proceed with this action?';
            const confirmBtnText = form.data('confirm-btn') || 'Yes, Confirm';
            const isCancel = actionType === 'cancel';
            const submitButton = form.find('button[type="submit"]');

            Swal.fire({
                title: title,
                text: text,
                icon: isCancel ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonText: confirmBtnText,
                cancelButtonText: 'No',
                customClass: {
                    confirmButton: isCancel ? 'btn btn-danger' : 'btn btn-success',
                    cancelButton: 'btn btn-secondary ml-2'
                },
                buttonsStyling: false
            }).then(function (result) {
                if (!result.isConfirmed) {
                    return;
                }
                submitStatusUpdateAjax({
                    url: form.attr('action'),
                    data: form.serialize(),
                    button: submitButton
                });
            });
        });

        function handleModalActionConfirm(config) {
            const form = $(config.formSelector);
            const modal = $(config.modalSelector);
            const select = form.find('select[name="' + config.storeField + '"]');
            const storeVal = select.val();
            const storeName = select.find('option:selected').text().trim();

            if (!storeVal) {
                Swal.fire({
                    title: 'Store Required',
                    text: 'Please select a store before continuing.',
                    icon: 'warning',
                    confirmButtonText: 'OK'
                });
                return;
            }

            Swal.fire({
                title: config.title,
                text: config.textPrefix + ' ' + preOrderNo + ' (Store: ' + storeName + ')?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: config.confirmBtnText,
                cancelButtonText: 'Cancel',
                customClass: {
                    confirmButton: 'btn btn-primary',
                    cancelButton: 'btn btn-secondary ml-2'
                },
                buttonsStyling: false
            }).then(function (result) {
                if (!result.isConfirmed) {
                    return;
                }
                submitStatusUpdateAjax({
                    url: submitUrl,
                    data: form.serialize(),
                    button: $(config.buttonSelector),
                    modal: modal
                });
            });
        }

        $(document).on("click", ".do-deliver", function (e) {
            e.preventDefault();
            handleModalActionConfirm({
                formSelector: '#deliverForm',
                modalSelector: '#deliverModal',
                storeField: 'factory_store',
                buttonSelector: '.do-deliver',
                title: 'Confirm Delivery?',
                textPrefix: 'Are you sure you want to deliver order',
                confirmBtnText: 'Yes, Deliver'
            });
        });

        $(document).on("click", ".do-receive", function (e) {
            e.preventDefault();
            handleModalActionConfirm({
                formSelector: '#receiveForm',
                modalSelector: '#receiveModal',
                storeField: 'outlet_store',
                buttonSelector: '.do-receive',
                title: 'Confirm Receive?',
                textPrefix: 'Are you sure you want to receive order',
                confirmBtnText: 'Yes, Receive'
            });
        });

        $(document).on("click", ".do-production", function (e) {
            e.preventDefault();
            handleModalActionConfirm({
                formSelector: '#productionForm',
                modalSelector: '#productionModal',
                storeField: 'factory_store',
                buttonSelector: '.do-production',
                title: 'Confirm Production?',
                textPrefix: 'Are you sure you want to move to production for order',
                confirmBtnText: 'Yes, Confirm'
            });
        });

        $(document).on("click", "#excel-btn", function (e) {
            e.preventDefault();

            var form = $("#excelForm");
            form.find('input[data-export-filter="1"]').remove();

            var filters = {
                filter_by: $('select[name="filter_by"]').val() || '',
                status: $('select[name="status"]').val() || '',
                outlet_id: $('select[name="outlet_id"]').val() || '',
                from_date: $('input[name="from_date"]').val() || '',
                to_date: $('input[name="to_date"]').val() || ''
            };

            Object.keys(filters).forEach(function (key) {
                $('<input>', {
                    type: 'hidden',
                    name: key,
                    value: filters[key],
                    'data-export-filter': '1'
                }).appendTo(form);
            });

            form.trigger('submit');
        });

    </script>
@endpush
