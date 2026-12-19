@extends('layouts.app')

@section('title', __('menuItemLang.payment_vouchers'))
@section('css')
    <style>
        .dropend .dropdown-toggle::after {
            border-left: 0;
            border-right: 0;
        }
    </style>


@stop
@section('content')


    {{-- @if (count($transactions) == 0)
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
                        <span class="fw-bolder"> @lang('sales::lang.You do not have any Receipts')</span> <br>
                        @lang('sales::lang.create_suggestion_Receipts')
                    </h4>
                    <a href="{{ route('create-receipts') }}"
                        class="btn btn-primary fv-row flex-md-root my-3 min-w-150px mw-250px">@lang('sales::general.add_receipts')</a>
                </div>

            </div>
        </div>
    @else --}}
    <div class="card card-flush">
        <x-cards.card-header class="align-items-center py-5 gap-2 gap-md-5">
            <x-tables.table-header model="receipts" url="create-receipts" module="sales" :addButton="false">
                <x-slot:filters>
                </x-slot:filters>
                <x-slot:export>
                    @dashboardcan(\Modules\Accounting\Support\AccountingPermissions::PAYMENT_CREATE)
                    <a class="btn btn-primary fv-row flex-md-root min-w-150px mw-150px payment-voucher-new-btn" data-bs-toggle="modal"
                        data-bs-target="#payment-vouchers-Modal">
                        {{ app()->getLocale() == 'ar' ? 'إضافة سند صرف' : 'Add payment voucher' }}
                    </a>
                    @enddashboardcan
                    <x-tables.export-menu id="sell" />

                </x-slot:export>
            </x-tables.table-header>
        </x-cards.card-header>

        <x-cards.card-body class="table-responsive">
            <x-tables.table :columns=$columns model="sell" module="accounting" />
        </x-cards.card-body>
    </div>
    {{-- @endif --}}


    @include('accounting::payment-vouchers.payment-vouchers-Modal')
    @include('accounting::vouchers.show-modal')



@stop

@section('script')
    @parent
    <script src="{{ url('js/table.js') }}"></script>
    <script>
        "use strict";
        let dataTable;
        const table = $('#kt_sell_table');;
        const dataUrl = '{{ route('payment-vouchers') }}';
        const paymentStoreUrl = '{{ route('payment-vouchers-store') }}';
        const paymentUpdateBase = '{{ url('payment-vouchers') }}';
        const paymentFormDataUrl = '{{ route('payment-vouchers-form-data') }}';
        const paymentDeleteBase = '{{ url('payment-vouchers') }}';
        const paymentDefaultTitle = @json(__('menuItemLang.payment_vouchers'));
        const paymentEditTitle = @json(__('employee::fields.edit') . ' — ' . __('menuItemLang.payment_vouchers'));
        const paymentDupTitle = @json(__('accounting::fields.duplication') . ' — ' . __('menuItemLang.payment_vouchers'));

        function resetPaymentVoucherForm() {
            $('#payment_vouchers_method').prop('disabled', true);
            $('#payment-vouchers-form').attr('action', paymentStoreUrl);
            const form = document.getElementById('payment-vouchers-form');
            if (form) form.reset();
            $('#payment-vouchers-Modal #from_account, #payment-vouchers-Modal #cash_account, #payment-vouchers-Modal #cost_center').val(null).trigger('change');
            $('#payment_vouchers_title_text').text(paymentDefaultTitle);
        }

        function fillPaymentVoucherForm(data) {
            $('#payment-vouchers-Modal #from_account').val(String(data.from_account)).trigger('change');
            $('#payment-vouchers-Modal #cash_account').val(String(data.account_id)).trigger('change');
            $('#payment-vouchers-Modal #transaction_date').val(data.pament_on);
            $('#payment-vouchers-Modal #paid_amount').val(data.paid_amount);
            $('#payment-vouchers-Modal #cost_center').val(data.cost_center_id ? String(data.cost_center_id) : null).trigger('change');
            $('#payment-vouchers-Modal #notice').val(data.additionalNotes || '');
        }

        function prefillPaymentVoucherFromQuery() {
            const params = new URLSearchParams(window.location.search);
            const fromAccount = params.get('from_account');
            if (!fromAccount) return;
            resetPaymentVoucherForm();
            fillPaymentVoucherForm({
                from_account: fromAccount,
                account_id: params.get('account_id') || '',
                pament_on: params.get('pament_on') || new Date().toISOString().slice(0, 10),
                paid_amount: params.get('paid_amount') || '',
                cost_center_id: null,
                additionalNotes: params.get('notice') || '',
            });
            if (!params.get('account_id')) {
                $('#payment-vouchers-Modal #cash_account').val(null).trigger('change');
            }
            $('#payment-vouchers-Modal').modal('show');
        }

        $(document).ready(function() {
            $('#payment-vouchers-Modal #from_account, #payment-vouchers-Modal #cash_account').select2({
                dropdownParent: $('#payment-vouchers-Modal')
            });
            $('#payment-vouchers-Modal #cost_center').select2({
                dropdownParent: $('#payment-vouchers-Modal'),
                placeholder: @json(__('accounting::lang.cost_center')),
                allowClear: true
            });
            prefillPaymentVoucherFromQuery();

            if (!table.length) return;
            initDatatable();
            exportButtons([0, 1, 2, 3, 4, 5, 6], '#kt_sell_table');
            handleSearchDatatable();
            handleFormFiltersDatatable();

            $('.payment-voucher-new-btn').on('click', function() {
                resetPaymentVoucherForm();
            });

            $(document).on('click', '.payment-voucher-edit', function(e) {
                e.preventDefault();
                const id = $(this).data('line-id');
                $.getJSON(paymentFormDataUrl, { id: id })
                    .done(function(data) {
                        fillPaymentVoucherForm(data);
                        $('#payment_vouchers_method').prop('disabled', false);
                        $('#payment-vouchers-form').attr('action', paymentUpdateBase + '/' + id);
                        $('#payment_vouchers_title_text').text(paymentEditTitle);
                        $('#payment-vouchers-Modal').modal('show');
                    })
                    .fail(function(xhr) {
                        const j = xhr.responseJSON || {};
                        const msg = j.message || (j.errors && j.errors.id && j.errors.id[0]) || xhr.statusText;
                        alert(msg);
                    });
            });

            $(document).on('click', '.payment-voucher-delete', function(e) {
                e.preventDefault();
                const id = $(this).data('line-id');
                const SwalApi = (typeof window.Swal !== 'undefined' && window.Swal) ? window.Swal :
                    (typeof window.Sweetalert2 !== 'undefined' ? window.Sweetalert2 : null);
                const go = () => {
                    $.ajax({
                        url: paymentDeleteBase + '/' + id,
                        type: 'POST',
                        data: { _method: 'DELETE', _token: @json(csrf_token()) },
                    }).done(function() {
                        dataTable.ajax.reload(null, false);
                    }).fail(function(xhr) {
                        const j = xhr.responseJSON || {};
                        alert(j.message || xhr.statusText);
                    });
                };
                if (SwalApi && SwalApi.fire) {
                    SwalApi.fire({
                        icon: 'warning',
                        title: @json(__('messages.are_you_sure')),
                        text: @json(__('accounting::lang.voucher_delete_confirm')),
                        showCancelButton: true,
                        confirmButtonText: @json(__('messages.delete')),
                        cancelButtonText: @json(__('messages.cancel')),
                        reverseButtons: {{ app()->getLocale() === 'ar' ? 'true' : 'false' }}
                    }).then((r) => { if (r.isConfirmed) go(); });
                } else if (confirm(@json(__('accounting::lang.voucher_delete_confirm')))) {
                    go();
                }
            });

            $(document).on('click', '.payment-voucher-duplicate', function(e) {
                e.preventDefault();
                const id = $(this).data('line-id');
                $.getJSON(paymentFormDataUrl, { id: id })
                    .done(function(data) {
                        resetPaymentVoucherForm();
                        fillPaymentVoucherForm(data);
                        $('#payment_vouchers_title_text').text(paymentDupTitle);
                        $('#payment-vouchers-Modal').modal('show');
                    })
                    .fail(function(xhr) {
                        const j = xhr.responseJSON || {};
                        const msg = j.message || (j.errors && j.errors.id && j.errors.id[0]) || xhr.statusText;
                        alert(msg);
                    });
            });

            $(document).on('click', '.voucher-show-btn', function(e) {
                e.preventDefault();
                const url = $(this).data('voucher-url');
                const $modal = $('#voucher-show-modal');
                const $body = $('#voucher-show-modal-body');
                const $title = $('#voucher-show-modal-title');
                $title.text(@json(__('accounting::lang.voucher_show')));
                $body.html('<div class="text-muted">...</div>');
                $modal.modal('show');

                $.getJSON(url)
                    .done(function(resp) {
                        if (resp && resp.title) $title.text(resp.title);
                        $body.html(resp && resp.html ? resp.html : '<div class="text-muted">—</div>');
                    })
                    .fail(function(xhr) {
                        const j = xhr.responseJSON || {};
                        $body.html('<div class="text-danger">' + (j.message || xhr.statusText) + '</div>');
                    });
            });

            $('#payment-vouchers-Modal').on('hidden.bs.modal', function() {
                resetPaymentVoucherForm();
            });
        });




        function initDatatable() {
            dataTable = $(table).DataTable({
                processing: true,
                serverSide: true,
                ajax: dataUrl,

                info: false,

                columns: [{
                        data: 'id',
                        name: 'id',
                    },
                    {
                        data: 'account',
                        name: 'account'
                    },
                    {
                        data: 'type',
                        name: 'type'
                    }, {
                        data: 'operation_date',
                        name: 'operation_date'
                    },

                    {
                        data: 'amount',
                        name: 'amount'
                    },
                    {
                        data: 'created_by',
                        name: 'created_by'
                    },
                    {
                        data: 'note',
                        name: 'note'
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

                dataTable.ajax.url('{{ route('payment-vouchers') }}?' + $.param({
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
@endsection
