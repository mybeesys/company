@php
    $franchiseBook = $franchiseBook ?? \Modules\Accounting\Support\AccountingFranchiseBookScope::viewState();
@endphp
@if (! empty($franchiseBook['enabled']))
    @if (! empty($franchiseBook['chooser']))
        <div class="col-md-6 col-lg-3">
            <label class="form-label small mb-1" for="franchise_book">@lang('accounting::lang.accounting_book')</label>
            <select name="franchise_book" id="franchise_book" class="form-select form-select-sm">
                @foreach ($franchiseBook['options'] as $opt)
                    <option value="{{ $opt['value'] }}" @selected(($franchiseBook['current'] ?? '') === $opt['value'])>
                        {{ $opt['label'] }}
                    </option>
                @endforeach
            </select>
            <div class="form-text">@lang('accounting::lang.accounting_book_hint')</div>
        </div>
    @else
        <input type="hidden" name="franchise_book" id="franchise_book" value="{{ $franchiseBook['current'] }}">
        <div class="col-auto">
            <span class="badge badge-light-primary fs-7 py-2 px-3">{{ $franchiseBook['label'] }}</span>
        </div>
    @endif
@endif
