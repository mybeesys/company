@extends('layouts.app')

@section('title', __('menuItemLang.quotations'))
@section('css')
    <style>
        .dropend .dropdown-toggle::after {
            border-left: 0;
            border-right: 0;
        }
    </style>


@stop
@section('content')

    @if (count($transaction) == 0)
        <div class="card1 h-md-100 my-5" dir="ltr">
            <div class="card-body d-flex flex-column flex-center">
                <div class="mb-2 px-20" style="place-items: center;">


                    <div class="py-10 text-center">
                        <img src="/assets/media/illustrations/empty-content.svg" class="theme-light-show w-200px"
                            alt="">
                        <img src="/assets/media/illustrations/empty-content.svg" class="theme-dark-show w-200px"
                            alt="">
                    </div>
                    <h4 class="fw-semibold text-gray-800 text-center  lh-lg">
                        <span class="fw-bolder"> @lang('sales::lang.no_quotation')</span> <br>
                        @lang('sales::lang.create_suggestion_quotation')
                    </h4>
                    @dashboardcan(\Modules\Sales\Support\SalesPermissions::QUOTATIONS_CREATE)
                    <a href="{{ route('create-quotation') }}"
                        class="btn btn-primary fv-row flex-md-root my-3 min-w-150px mw-250px">@lang('sales::general.add_quotation')</a>
                    @enddashboardcan
                </div>

            </div>
        </div>
    @else
        <div class="card card-flush">
            <x-cards.card-header class="align-items-center py-5 gap-2 gap-md-5">
                <x-tables.table-header model="quotation" url="create-quotation" module="sales"
                    :addButton="dashboard_can(\Modules\Sales\Support\SalesPermissions::QUOTATIONS_CREATE)">
                    <x-slot:filters>
                    </x-slot:filters>
                    <x-slot:export>
                        <a href="{{ route('sales-favorites') }}" class="btn btn-light-primary">
                            <i class="bi bi-star-fill fs-3 me-1"></i>@lang('menuItemLang.sales_favorites')
                        </a>
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#filterModal">
                            <i class="bi bi-funnel fs-2"></i>
                        </button>
                        <button type="button" class="btn btn-warning" id="clearFilter">@lang('sales::lang.Remove filter')</button>

                        <x-tables.export-menu id="sell" />
                    </x-slot:export>
                </x-tables.table-header>
            </x-cards.card-header>

            <x-cards.card-body class="table-responsive">
                <x-tables.table :columns=$columns model="sell" module="sales" />
            </x-cards.card-body>
        </div>
    @endif


    @include('general::filter-sales-purchases.filterModal')




@stop

@section('script')
    @parent
    <script src="{{ url('js/table.js') }}"></script>
    <script src="{{ url('/modules/Sales/js/localeSettings.js') }}"></script>
    <script src="{{ url('/modules/Sales/js/daterangepicker.js') }}"></script>
    <script src="{{ url('/modules/Sales/js/select-2.js') }}"></script>
    <script>
        "use strict";
        let dataTable;
        const table = $('#kt_sell_table');;
        const dataUrl = '{{ route('quotations') }}';
        let currentLang = "{{ app()->getLocale() }}";
        let dueDateRangeValue = '';
        let sale_date_range = '';

        $(document).ready(function() {
            if (!table.length) return;
            initDatatable();
            exportButtons([0, 1, 2, 3, 4, 5, 6], '#kt_sell_table');
            handleSearchDatatable();
            handleFormFiltersDatatable();


        });




        function initDatatable() {
            dataTable = $(table).DataTable({
                processing: true,
                serverSide: true,
                ajax: {
                    url: dataUrl,
                    data: function(d) {
                        d.favorite = $('#favorite-filter').val();
                        d.customer = $('#customer').val();
                        d.payment_status = $('#payment_status').val();
                        d.due_date_range = dueDateRangeValue;
                        d.sale_date_range = sale_date_range;
                    }
                },
                info: false,

                columns: [{
                        data: 'id',
                        name: 'id',
                    },
                    {
                        data: 'ref_no',
                        name: 'ref_no'
                    },
                    {
                        data: 'client',
                        name: 'client'
                    },
                    {
                        data: 'transaction_date',
                        name: 'transaction_date'
                    },
                    {
                        data: 'due_date',
                        name: 'due_date'
                    },
                    {
                        data: 'po_status',
                        name: 'po_status'
                    },
                    {
                        data: 'total_before_tax',
                        name: 'total_before_tax'
                    },
                    // {
                    //     data: 'tax_amount',
                    //     name: 'tax_amount'
                    // },

                    {
                        data: 'final_total',
                        name: 'final_total'
                    },

                    {
                        data: 'actions',
                        name: 'actions',
                        orderable: false,
                        searchable: false
                    }


                ],
                order: [],
                scrollX: true,
                pageLength: 10,
                drawCallback: function() {
                    KTMenu.createInstances();
                }
            });
        };

        function handleFormFiltersDatatable() {
            const filters = $('[data-kt-filter="filter"]');
            const resetButton = $('[data-kt-filter="reset"]');
            const status = $('[data-kt-filter="status"]');
            const deleted = $('[data-kt-filter="deleted_records"]');

            filters.on('click', function(e) {
                const deletedValue = deleted.val();

                dataTable.ajax.url('{{ route('quotations') }}?' + $.param({
                    deleted_records: deletedValue
                })).load();

                const statusValue = status.val();
                dataTable.column(6).search(statusValue).draw();
            });

            resetButton.on('click', function(e) {
                status.val(null).trigger('change');
                deleted.val(null).trigger('change');
                dataTable.search('').columns().search('').ajax.url(dataUrl)
                    .load();
            });
        };
    </script>
    <script>
        $(document).on('click', '.quotation-delete', function (e) {
            e.preventDefault();
            const url = $(this).data('delete-url');
            const ref = $(this).data('ref') || '';
            const message = (@json(__('sales::lang.quotation_delete_confirm'))).replace(':ref', ref);

            if (!window.confirm(message)) {
                return;
            }

            const token = $('meta[name="csrf-token"]').attr('content');
            fetch(url, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            }).then(async (response) => {
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) {
                    alert(payload.message || @json(__('messages.something_went_wrong')));
                    return;
                }
                if (typeof dataTable !== 'undefined') {
                    dataTable.ajax.reload(null, false);
                }
                if (typeof toastr !== 'undefined' && payload.message) {
                    toastr.success(payload.message);
                }
            }).catch(() => alert(@json(__('messages.something_went_wrong'))));
        });
    </script>
@endsection
