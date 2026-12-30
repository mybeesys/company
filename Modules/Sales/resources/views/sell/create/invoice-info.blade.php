<div class="card" data-section="contact" style="border: 0;box-shadow: none">
    <div class="container">
        @if ($isQuotationForm ?? false)
            <input type="hidden" name="invoice_type" value="">
        @else
        <div class="d-flex align-items-center mb-5" id="div-invoice_type">
            {{-- <span class=" mt-2" data-bs-toggle="tooltip" title="@lang('accounting::lang.ref_number_note')">
                <label class="fs-6 fw-semibold mb-2 me-3 " style="width: 150px;">@lang('sales::fields.invoice_no')

                </label>
            </span>
            <span class=" " style="width: 100%;min-width: 100%;" data-bs-toggle="tooltip" title="@lang('accounting::lang.ref_number_note')">

            <input class="form-control form-control-solid custom-height" name="invoice_no"
                placeholder="@lang('sales::fields.invoice_no')" id="invoice_no" type="text">
            </span> --}}
            <label class="fs-6 fw-semibold mb-2 " style="width: 160px;">@lang('sales::lang.invoice_type') </label>

            @php
                $selectedInvoiceType = old('invoice_type', $transaction?->invoice_type ?? 'cash');
            @endphp
            <select name="invoice_type" id="invoice_type" style="padding: 7px;width: 60%!important"
                class="form-select select-2 form-select-solid ">
                <option value="cash" @selected($selectedInvoiceType === 'cash')>@lang('sales::lang.cash')</option>
                <option value="due" @selected(in_array($selectedInvoiceType, ['due', 'credit'], true))>@lang('sales::lang.due')</option>
            </select>

        </div>
        @endif

        {{-- <div class="d-flex align-items-center mb-5">
            <label class="fs-6 fw-semibold mb-2 me-3 required" style="width: 150px;">@lang('sales::fields.issue_date')</label>
            <input class="form-control form-control-solid custom-height" name="issue_date" required
                value="{{ now()->format('Y-m-d') }}" placeholder="@lang('sales::fields.issue_date')" id="issue_date" type="date">
        </div> --}}
        {{-- <div class="d-flex align-items-center mb-5">
            <label class="fs-6 fw-semibold mb-2 me-3 " style="width: 150px;">@lang('sales::fields.payment_terms')</label>
            <select name="payment_terms" id="payment_terms" style="padding: 7px;width: 60%!important" class="form-select select-2 form-select-solid ">
                @foreach ($payment_terms as $key => $value)
                    <option value="{{ $key }}">{{ $value }}</option>
                @endforeach
            </select>
        </div> --}}



        <div class="d-flex align-items-center mb-5">

            @if ($quotation)
                <label class="fs-6 fw-semibold mb-2 me-3 required" style="width: 150px;">@lang('sales::fields.issue_date')</label>
            @else
                <label class="fs-6 fw-semibold mb-2 me-3 required" style="width: 150px;">@lang('sales::fields.transaction_date')</label>
            @endif
            <input class="form-control form-control-solid custom-height" name="transaction_date"
                value="{{ old('transaction_date', $transaction?->transaction_date ? \Illuminate\Support\Carbon::parse($transaction->transaction_date)->format('Y-m-d') : now()->format('Y-m-d')) }}" required placeholder="@lang('sales::fields.transaction_date')" id="transaction_date"
                type="date">
        </div>



        <div class="d-flex align-items-center mb-5">

            @if ($quotation)
                <label class="fs-6 fw-semibold mb-2 me-3 required" style="width: 150px;">@lang('sales::fields.Expiry Date')</label>
            @else
                <label class="fs-6 fw-semibold mb-2 me-3 required" style="width: 150px;">@lang('sales::fields.due_date')</label>
            @endif
            <input class="form-control form-control-solid custom-height" name="due_date" required
                value="{{ old('due_date', $transaction?->due_date ? \Illuminate\Support\Carbon::parse($transaction->due_date)->format('Y-m-d') : now()->format('Y-m-d')) }}" placeholder="@lang('sales::fields.due_date')" id="due_date" type="date">
        </div>



        <div class="d-flex align-items-center mb-5">
            <label class="fs-6 fw-semibold mb-2 me-3 " style="width: 150px;">@lang('sales::fields.notice')</label>
            <input class="form-control form-control-solid custom-height" name="notice"
                value="{{ old('notice', $transaction?->notice) }}"
                placeholder="@lang('sales::fields.notice')" id="notice" type="text">
        </div>


        {{-- Cost center & delegates were moved under client selector --}}

    </div>
</div>
