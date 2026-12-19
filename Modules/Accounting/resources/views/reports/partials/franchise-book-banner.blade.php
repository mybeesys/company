@php
    $franchiseBook = $franchiseBook ?? \Modules\Accounting\Support\AccountingFranchiseBookScope::viewState();
@endphp
@if (! empty($franchiseBook['enabled']) && ! empty($franchiseBook['label']))
    <p class="small fw-semibold text-gray-700 mb-2">@lang('accounting::lang.accounting_book'): {{ $franchiseBook['label'] }}</p>
@endif
