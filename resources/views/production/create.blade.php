@extends('layouts.app')

@section('title', 'FG Production Entry')

@section('content')
    @php
        $links = [
            'Home' => route('dashboard'),
            'FG Production' => route('productions.index'),
            'Create' => '',
        ];
    @endphp
    <x-breadcrumb title="FG Production" :links="$links"/>

    <section class="content">
        <div class="container-fluid">
            <div class="row" id="vue_app">
                <span v-if="pageLoading" class="categoryLoader">
                    <img src="{{ asset('loading.gif') }}" alt="loading">
                </span>
                <div class="col-lg-10 offset-lg-1">
                    <form action="{{ route('productions.store') }}" method="POST" class="prevent-enter-submit"
                          ref="productionForm" @submit.prevent="submitForm">
                        @csrf
                        <input type="hidden" name="as_of_production_id" :value="as_of_production_id === null ? '' : as_of_production_id">
                        <input type="hidden" name="confirm_concurrent" :value="confirm_concurrent ? 1 : 0">

                        <div class="card card-info">
                            <div class="card-header">
                                <h3 class="card-title mb-0">New FG Production</h3>
                                <div class="card-tools">
                                    <a href="{{ route('productions.index') }}" class="btn btn-sm btn-primary">
                                        <i class="fa fa-list"></i> List
                                    </a>
                                </div>
                            </div>

                            <div class="card-body">
                                <p class="text-muted small mb-3">
                                    Record finished goods against a production batch. FGP No generates on save.
                                </p>

                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="batch_id">Batch <span class="text-danger">*</span></label>
                                            <select name="batch_id" id="batch_id" class="form-control bSelect"
                                                    v-model="batch_id" required>
                                                <option value="">Select batch</option>
                                                @foreach($batches as $row)
                                                    <option value="{{ $row->id }}">{{ $row->batch_no }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="factory_id">Production Unit <span class="text-danger">*</span></label>
                                            <select name="factory_id" id="factory_id" class="form-control bSelect"
                                                    v-model="factory_id" required>
                                                <option value="">Select factory</option>
                                                @foreach($factories as $row)
                                                    <option value="{{ $row->id }}">{{ $row->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="store_id">FG Store <span class="text-danger">*</span></label>
                                            <select name="store_id" id="store_id" class="form-control bSelect"
                                                    v-model="store_id" required>
                                                <option value="">Select store</option>
                                                @foreach($stores as $row)
                                                    <option value="{{ $row->id }}">{{ $row->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="date">Date <span class="text-danger">*</span></label>
                                            <input type="date" class="form-control" id="date" name="date"
                                                   v-model="date" required>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="reference_no">Reference No</label>
                                            <input type="text" class="form-control" id="reference_no"
                                                   name="reference_no" v-model="reference_no" placeholder="Optional">
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="remark">Remark</label>
                                            <input type="text" class="form-control" id="remark" name="remark"
                                                   v-model="remark" placeholder="Optional note">
                                        </div>
                                    </div>
                                </div>

                                <hr class="mt-1 mb-3">

                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <h6 class="mb-0 font-weight-bold">Items</h6>
                                </div>

                                <div class="row align-items-end">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label for="group_id">Group</label>
                                            <select class="form-control bSelect" name="group_id" id="group_id"
                                                    v-model="group_id" @change="fetch_items">
                                                <option value="">Select group</option>
                                                @foreach ($groups as $row)
                                                    <option value="{{ $row->id }}">{{ $row->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-5">
                                        <div class="form-group">
                                            <label for="item_id">Item</label>
                                            <select name="item_id" id="item_id" class="form-control bSelect"
                                                    v-model="item_id">
                                                <option value="">Select item (or blank = all in group)</option>
                                                <option :value="row.id" v-for="row in items" :key="row.id"
                                                        v-html="row.name"></option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <button type="button" class="btn btn-info btn-block"
                                                    @click="data_input" :disabled="isDisabled || pageLoading">
                                                <i class="fa fa-plus"></i> Add Item
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-bordered table-sm mb-0">
                                        <thead class="thead-light">
                                        <tr>
                                            <th style="width:4%">#</th>
                                            <th>Group</th>
                                            <th>Item</th>
                                            <th style="width:8%">Unit</th>
                                            <th class="text-right" style="width:14%">Qty</th>
                                            <th class="text-right" style="width:14%">Rate</th>
                                            <th class="text-right" style="width:14%">Value</th>
                                            <th style="width:5%"></th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <tr v-if="selected_items.length === 0">
                                            <td colspan="8" class="text-center text-muted py-4">
                                                Select group + item, then Add Item.
                                            </td>
                                        </tr>
                                        <tr v-for="(row, index) in selected_items" :key="row.id">
                                            <td>@{{ index + 1 }}</td>
                                            <td>@{{ row.group }}</td>
                                            <td>
                                                @{{ row.name }}
                                                <input type="hidden" :name="'products['+index+'][coi_id]'"
                                                       :value="row.id">
                                            </td>
                                            <td>@{{ row.uom }}</td>
                                            <td>
                                                <input type="number" step="0.01" min="0"
                                                       class="form-control form-control-sm text-right"
                                                       v-model="row.quantity"
                                                       :name="'products['+index+'][quantity]'"
                                                       @change="itemtotal(row); valid_quantity(row)" required>
                                            </td>
                                            <td>
                                                <input type="number" step="0.01"
                                                       class="form-control form-control-sm text-right"
                                                       v-model="row.rate"
                                                       :name="'products['+index+'][rate]'" readonly required>
                                            </td>
                                            <td class="text-right">@{{ itemtotal(row) }}</td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-xs btn-danger"
                                                        @click="delete_row(row)" title="Remove">
                                                    <i class="fa fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                        </tbody>
                                        <tfoot v-if="selected_items.length > 0">
                                        <tr class="bg-light">
                                            <th colspan="4" class="text-right">Total</th>
                                            <th class="text-right">
                                                @{{ Number(total_quantity).toFixed(2) }}
                                                <input type="hidden" name="total_quantity" :value="total_quantity">
                                            </th>
                                            <th></th>
                                            <th class="text-right">
                                                @{{ Number(subtotal).toFixed(2) }}
                                                <input type="hidden" name="subtotal" :value="subtotal">
                                            </th>
                                            <th></th>
                                        </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>

                            <div class="card-body pt-0" v-if="concurrent.length > 0">
                                <div class="alert alert-warning mb-0">
                                    <strong><i class="fa fa-exclamation-triangle"></i> Produced meanwhile.</strong>
                                    After your quantities were suggested, these productions were saved for the same items.
                                    The requisition need may already be covered — reduce or remove rows if so.
                                    <ul class="mb-2 mt-2 pl-3">
                                        <li v-for="p in concurrent" :key="p.uid">
                                            <strong>@{{ p.uid }}</strong>
                                            <span v-if="p.by">by @{{ p.by }}</span> at @{{ p.at }}:
                                            <span v-for="(it, i) in p.items" :key="i">@{{ it.name }} @{{ Number(it.quantity) }}<span v-if="i < p.items.length - 1">, </span></span>
                                        </li>
                                    </ul>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="confirm_concurrent"
                                               v-model="confirm_concurrent">
                                        <label class="custom-control-label" for="confirm_concurrent">
                                            I have reviewed this — save my production anyway
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="card-footer text-right" v-show="selected_items.length > 0">
                                <button class="btn btn-primary" type="submit" :disabled="isDisabled">
                                    <i class="fa fa-check-circle"></i> Submit
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('style')
    <link rel="stylesheet" href="{{ asset('vue-js/bootstrap-select/dist/css/bootstrap-select.min.css') }}">
@endpush

@push('script')
    <script src="{{ asset('vue-js/vue/dist/vue.js') }}"></script>
    <script src="{{ asset('vue-js/axios/dist/axios.min.js') }}"></script>
    <script src="{{ asset('vue-js/bootstrap-select/dist/js/bootstrap-select.min.js') }}"></script>
    <script>
        $(document).ready(function () {
            new Vue({
                el: '#vue_app',
                data: {
                    config: {
                        get_items_info_by_group_id_url: "{{ url('fetch-items-by-group-id') }}",
                        get_item_info_url: "{{ url('fetch-item-info') }}",
                        concurrent_check_url: @json(route('productions.concurrent-check')),
                    },
                    date: @json(old('date', date('Y-m-d'))),
                    factory_id: @json((string) old('factory_id', '')),
                    store_id: @json((string) old('store_id', '')),
                    batch_id: @json((string) old('batch_id', '')),
                    group_id: '',
                    item_id: '',
                    remark: @json(old('remark', '')),
                    reference_no: @json(old('reference_no', '')),
                    items: [],
                    selected_items: @json($oldRows),
                    // Latest production id when the first suggestion was loaded (null = no suggestion used).
                    as_of_production_id: @json(is_numeric(old('as_of_production_id')) ? (int) old('as_of_production_id') : null),
                    confirm_concurrent: false,
                    concurrent: @json($concurrentProductions),
                    isDisabled: false,
                    pageLoading: false,
                },
                computed: {
                    total_quantity: function () {
                        return this.selected_items.reduce(function (total, item) {
                            return total + (parseFloat(item.quantity) || 0);
                        }, 0);
                    },
                    subtotal: function () {
                        return this.selected_items.reduce(function (total, item) {
                            return total + ((parseFloat(item.quantity) || 0) * (parseFloat(item.rate) || 0));
                        }, 0);
                    },
                },
                methods: {
                    fetch_items: function () {
                        var vm = this;
                        vm.item_id = '';
                        vm.items = [];
                        if (!vm.group_id) {
                            vm.refreshSelectpickers();
                            return;
                        }
                        vm.pageLoading = true;
                        axios.get(this.config.get_items_info_by_group_id_url + '/' + vm.group_id, {
                            params: { light: 1 },
                        })
                            .then(function (response) {
                                vm.items = response.data.products || [];
                            })
                            .catch(function () {
                                toastr.error('Something went to wrong', {
                                    closeButton: true,
                                    progressBar: true,
                                });
                            })
                            .finally(function () {
                                vm.pageLoading = false;
                                vm.refreshSelectpickers();
                            });
                    },
                    lineQuantity: function (product) {
                        var q = product.quantity;
                        if (q === null || q === undefined || q === '') {
                            return 0;
                        }
                        var n = Number(q);
                        return isNaN(n) ? 0 : n;
                    },
                    mapProductRow: function (product) {
                        return {
                            id: product.id,
                            group: product.group || (product.parent ? product.parent.name : ''),
                            name: product.name,
                            uom: product.uom || (product.unit ? product.unit.name : ''),
                            rate: product.rate != null ? product.rate : product.price,
                            quantity: this.lineQuantity(product),
                        };
                    },
                    refreshSelectpickers: function () {
                        this.$nextTick(function () {
                            $('.bSelect').selectpicker('refresh');
                        });
                    },
                    data_input: function () {
                        var vm = this;
                        if (!vm.batch_id) {
                            toastr.error('Please Select Batch', {closeButton: true, progressBar: true});
                            return;
                        }
                        if (!vm.factory_id) {
                            toastr.error('Please Select Production Unit', {closeButton: true, progressBar: true});
                            return;
                        }
                        if (!vm.store_id) {
                            toastr.error('Please Select Store', {closeButton: true, progressBar: true});
                            return;
                        }
                        if (!vm.group_id) {
                            toastr.error('Please Select Group', {closeButton: true, progressBar: true});
                            return;
                        }

                        var item_id = vm.item_id;
                        var selectedIds = {};
                        vm.selected_items.forEach(function (field) {
                            selectedIds[field.id] = true;
                        });

                        if (item_id) {
                            if (selectedIds[item_id]) {
                                toastr.info('Item Already Selected', {closeButton: true, progressBar: true});
                                return;
                            }

                            vm.isDisabled = true;
                            vm.pageLoading = true;
                            axios.get(this.config.get_item_info_url + '/' + item_id)
                                .then(function (response) {
                                    var item_info = response.data;
                                    vm.selected_items.push({
                                        id: item_info.id,
                                        group: item_info.parent ? item_info.parent.name : '',
                                        name: item_info.name,
                                        uom: item_info.unit ? item_info.unit.name : '',
                                        rate: item_info.price,
                                        quantity: vm.lineQuantity(item_info),
                                    });
                                    vm.item_id = '';
                                })
                                .catch(function () {
                                    toastr.error('Something went to wrong', {
                                        closeButton: true,
                                        progressBar: true,
                                    });
                                })
                                .finally(function () {
                                    vm.isDisabled = false;
                                    vm.pageLoading = false;
                                    vm.refreshSelectpickers();
                                });
                            return;
                        }

                        if (!vm.items.length) {
                            toastr.error('Please select group again to load items', {
                                closeButton: true,
                                progressBar: true,
                            });
                            return;
                        }

                        vm.isDisabled = true;
                        vm.pageLoading = true;

                        // Full group fetch here only (suggested qty); group dropdown stays on light load.
                        axios.get(this.config.get_items_info_by_group_id_url + '/' + vm.group_id)
                            .then(function (response) {
                                var items = response.data.products || [];
                                var asOf = parseInt(response.data.as_of_production_id, 10);
                                // Keep the earliest snapshot: the oldest suggestion on the form decides
                                // what counts as "produced meanwhile".
                                if (!isNaN(asOf) && asOf >= 0 && (vm.as_of_production_id === null || asOf < vm.as_of_production_id)) {
                                    vm.as_of_production_id = asOf;
                                }
                                var toAdd = [];
                                for (var key = 0; key < items.length; key++) {
                                    var row = items[key];
                                    if (!selectedIds[row.id]) {
                                        toAdd.push(vm.mapProductRow(row));
                                    }
                                }
                                if (toAdd.length) {
                                    vm.selected_items = vm.selected_items.concat(toAdd);
                                }
                            })
                            .catch(function () {
                                toastr.error('Something went to wrong', {
                                    closeButton: true,
                                    progressBar: true,
                                });
                            })
                            .finally(function () {
                                vm.isDisabled = false;
                                vm.pageLoading = false;
                                vm.refreshSelectpickers();
                            });
                    },
                    delete_row: function (row) {
                        this.selected_items.splice(this.selected_items.indexOf(row), 1);
                        if (this.selected_items.length === 0) {
                            this.as_of_production_id = null;
                            this.concurrent = [];
                            this.confirm_concurrent = false;
                        }
                    },
                    submitForm: function () {
                        var vm = this;
                        var form = vm.$refs.productionForm;
                        if (!form.reportValidity()) {
                            return;
                        }
                        // No suggestion used, or the user already reviewed the warning: save directly.
                        if (vm.as_of_production_id === null || vm.confirm_concurrent) {
                            vm.isDisabled = true;
                            form.submit();
                            return;
                        }
                        var coiIds = vm.selected_items
                            .filter(function (r) { return (parseFloat(r.quantity) || 0) > 0; })
                            .map(function (r) { return r.id; });

                        vm.isDisabled = true;
                        vm.pageLoading = true;
                        axios.get(vm.config.concurrent_check_url, {
                            params: {store_id: vm.store_id, since_id: vm.as_of_production_id, coi_ids: coiIds},
                        })
                            .then(function (response) {
                                var found = response.data.productions || [];
                                if (found.length === 0) {
                                    form.submit();
                                    return;
                                }
                                vm.concurrent = found;
                                vm.isDisabled = false;
                                vm.pageLoading = false;
                                toastr.warning('These items were produced by another entry meanwhile. Review the warning above the Submit button.', {
                                    closeButton: true,
                                    progressBar: true,
                                });
                            })
                            .catch(function () {
                                // The server repeats the check on save, so a failed pre-check is safe to skip.
                                form.submit();
                            });
                    },
                    itemtotal: function (row) {
                        return ((parseFloat(row.quantity) || 0) * (parseFloat(row.rate) || 0)).toFixed(2);
                    },
                    valid_quantity: function (row) {
                        var qty = parseFloat(row.quantity);
                        if (isNaN(qty) || qty < 0) {
                            toastr.error('Quantity cannot be negative', {
                                closeButton: true,
                                progressBar: true,
                            });
                            row.quantity = 0;
                        }
                    },
                },
                mounted: function () {
                    this.refreshSelectpickers();
                },
            });

            $('.bSelect').selectpicker({
                liveSearch: true,
                size: 5
            });
        });
    </script>
@endpush
