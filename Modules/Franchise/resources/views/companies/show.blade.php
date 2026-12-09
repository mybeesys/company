@extends('layouts.app')

@section('title', $company->name_ar)

@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $displayName = $isRtl ? $company->name_ar : ($company->name_en ?: $company->name_ar);
    $activeContract = $company->contracts->firstWhere('status', 'active');
    $hasActiveContract = (bool) $activeContract;
    $contractsCount = $company->contracts->count();
    $unitsCount = (int) $company->contracts->sum('unite_no');

    $formatFeeRule = function ($rule) {
        if (! $rule) {
            return null;
        }
        $method = (string) $rule->calc_method;
        if ($method === 'percentage') {
            return number_format((float) $rule->percentage, 2).'%';
        }
        if ($method === 'percentage_with_minimum') {
            return number_format((float) $rule->percentage, 2).'% · min '.number_format((float) $rule->minimum_amount, 2);
        }
        if ($method === 'fixed') {
            return number_format((float) $rule->fixed_amount, 2);
        }
        if ($method === 'tiered') {
            $tiers = is_array($rule->tiers) ? count($rule->tiers) : 0;

            return __('franchise::lang.fee_method_tiered').' ('.$tiers.')';
        }

        return $method;
    };
@endphp

@section('css')
<style>
    .franchise-company-show {
        --fc-brand: var(--bs-primary, #e9b71f);
        --fc-brand-ink: var(--bs-primary-inverse, #1e2129);
        --fc-brand-soft: var(--bs-primary-light, #fdf6e3);
        --fc-brand-active: var(--bs-primary-active, #d1a41b);
        --fc-surface: #ffffff;
        --fc-muted: #7e8299;
        --fc-line: #ece7d8;
        --fc-ink: #1e2129;
        --fc-soft: #fbf8ef;
        --fc-success: #50cd89;
    }
    .franchise-company-show .fc-hero {
        border: 1px solid var(--fc-line);
        border-radius: 1.25rem;
        background:
            radial-gradient(1100px 260px at 100% -25%, color-mix(in srgb, var(--fc-brand) 22%, transparent), transparent 58%),
            linear-gradient(145deg, #fff 0%, var(--fc-soft) 100%);
        padding: 1.6rem 1.85rem;
        box-shadow: 0 14px 34px rgba(30, 33, 41, 0.05);
    }
    .franchise-company-show .fc-stat {
        border: 1px solid var(--fc-line);
        border-radius: 1.15rem;
        background:
            linear-gradient(180deg, #fff 0%, var(--fc-soft) 140%);
        padding: 1.25rem 1.35rem;
        height: 100%;
        box-shadow: 0 10px 24px rgba(30, 33, 41, 0.04);
        position: relative;
        overflow: hidden;
    }
    .franchise-company-show .fc-stat::before {
        content: "";
        position: absolute;
        inset-inline-start: 0;
        top: 0;
        bottom: 0;
        width: 4px;
        background: var(--fc-brand);
    }
    .franchise-company-show .fc-stat .value {
        font-size: 1.9rem;
        font-weight: 800;
        color: var(--fc-ink);
        line-height: 1.1;
    }
    .franchise-company-show .fc-stat .label {
        color: var(--fc-muted);
        font-weight: 600;
        font-size: .92rem;
        margin-top: .4rem;
    }
    .franchise-company-show .fc-profile,
    .franchise-company-show .fc-contracts {
        border: 1px solid var(--fc-line);
        border-radius: 1.25rem;
        background: var(--fc-surface);
        box-shadow: 0 12px 30px rgba(30, 33, 41, 0.045);
    }
    .franchise-company-show .fc-profile-title,
    .franchise-company-show .fc-contracts-title {
        display: flex;
        align-items: center;
        gap: .65rem;
        margin-bottom: 1rem;
    }
    .franchise-company-show .fc-profile-title::before,
    .franchise-company-show .fc-contracts-title::before {
        content: "";
        width: .55rem;
        height: 1.15rem;
        border-radius: 999px;
        background: var(--fc-brand);
        flex-shrink: 0;
    }
    .franchise-company-show .fc-avatar {
        width: 5.5rem;
        height: 5.5rem;
        border-radius: 999px;
        display: grid;
        place-items: center;
        font-size: 1.85rem;
        font-weight: 800;
        color: var(--fc-brand-ink);
        background: var(--fc-brand-soft);
        border: 3px solid color-mix(in srgb, var(--fc-brand) 35%, transparent);
        box-shadow: 0 8px 18px color-mix(in srgb, var(--fc-brand) 25%, transparent);
    }
    .franchise-company-show .fc-meta-row {
        display: flex;
        gap: .85rem;
        padding: .9rem 0;
        border-bottom: 1px dashed var(--fc-line);
    }
    .franchise-company-show .fc-meta-row:last-child { border-bottom: 0; }
    .franchise-company-show .fc-meta-row .k {
        min-width: 7.75rem;
        color: var(--fc-muted);
        font-weight: 600;
        font-size: .9rem;
    }
    .franchise-company-show .fc-meta-row .v {
        color: var(--fc-ink);
        font-weight: 600;
        word-break: break-word;
    }
    .franchise-company-show .fc-fee-chip {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        border-radius: .7rem;
        padding: .4rem .7rem;
        font-size: .82rem;
        font-weight: 700;
        margin: .15rem;
        white-space: nowrap;
    }
    .franchise-company-show .fc-fee-chip.on-royalty {
        background: var(--fc-brand-soft);
        color: var(--fc-brand-ink);
        border: 1px solid color-mix(in srgb, var(--fc-brand) 28%, transparent);
    }
    .franchise-company-show .fc-fee-chip.on-marketing {
        background: #fff8e8;
        color: #8a6a10;
        border: 1px solid #f0dfa3;
    }
    .franchise-company-show .fc-fee-chip.off { background: #f5f5f8; color: #a1a5b7; border: 1px solid #ececf1; }
    .franchise-company-show .table thead th {
        background: var(--fc-soft);
        border-bottom-color: var(--fc-line) !important;
    }
    .franchise-company-show .table tbody tr:hover {
        background: color-mix(in srgb, var(--fc-brand-soft) 55%, #fff);
    }
    .franchise-company-show .fc-layout {
        display: grid;
        grid-template-columns: minmax(280px, 360px) minmax(0, 1fr);
        gap: 1.5rem;
        align-items: start;
    }
    @media (max-width: 1199.98px) {
        .franchise-company-show .fc-layout { grid-template-columns: 1fr; }
    }
    @media (max-width: 767.98px) {
        .franchise-company-show .fc-meta-row { flex-direction: column; gap: .25rem; }
        .franchise-company-show .fc-meta-row .k { min-width: 0; }
        .franchise-company-show .fc-hero { padding: 1.25rem; }
    }
</style>
@endsection

@section('content')
<div class="container-fluid py-3 franchise-company-show" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    @if (session('success'))
        <div class="alert alert-success mb-5">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger mb-5">{{ session('error') }}</div>
    @endif

    <div class="fc-hero mb-6">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-4">
            <div class="d-flex align-items-center gap-4">
                <div class="fc-avatar">{{ mb_substr($displayName, 0, 1) }}</div>
                <div>
                    <div class="text-muted fw-semibold fs-7 mb-1">{{ __('franchise::lang.franchisee') ?? __('franchise::lang.supply_company') }}</div>
                    <h1 class="fs-2hx fw-bolder text-gray-900 mb-2">{{ $displayName }}</h1>
                    <div class="d-flex flex-wrap gap-2">
                        @if ($company->account)
                            <span class="badge badge-light-success fw-bold px-3 py-2">{{ $company->account }}</span>
                        @endif
                        @if ($company->product_permission)
                            @php
                                $productPermissionLabel = match ((string) $company->product_permission) {
                                    'absolute' => __('franchise::lang.permission_absolute'),
                                    'request' => __('franchise::lang.permission_request'),
                                    'denied' => __('franchise::lang.permission_denied'),
                                    default => $company->product_permission,
                                };
                            @endphp
                            <span class="badge badge-light-primary fw-bold px-3 py-2">{{ __('franchise::lang.product_permission') }}: {{ $productPermissionLabel }}</span>
                        @endif
                        @if ($hasActiveContract)
                            <span class="badge badge-light-success fw-bold px-3 py-2">{{ __('franchise::lang.active_contracts') }}</span>
                        @else
                            <span class="badge badge-light-warning fw-bold px-3 py-2">{{ __('franchise::lang.no_active_contract') }}</span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('franchise.companies.index') }}" class="btn btn-light">
                    <i class="ki-outline ki-arrow-{{ $isRtl ? 'left' : 'right' }} fs-3 me-1"></i>
                    {{ __('franchise::lang.back') ?? __('franchise::lang.cancel') }}
                </a>
                @dashboardcan(\Modules\Franchise\Support\FranchisePermissions::for('Companies', 'update'))
                <a href="{{ route('franchise.companies.edit', $company->id) }}" class="btn btn-light-primary">
                    <i class="ki-outline ki-pencil fs-3 me-1"></i> {{ __('franchise::lang.edit') }}
                </a>
                @enddashboardcan
                @if (! $hasActiveContract)
                    @dashboardcan(\Modules\Franchise\Support\FranchisePermissions::for('Companies', 'create'))
                    <a href="{{ route('franchise.contracts.create', $company->id) }}" class="btn btn-primary">
                        <i class="ki-outline ki-plus fs-2"></i> {{ __('franchise::lang.add_new_contract') }}
                    </a>
                    @enddashboardcan
                @endif
            </div>
        </div>
    </div>

    <div class="row g-5 mb-6">
        <div class="col-md-4">
            <div class="fc-stat">
                <div class="value">{{ $contractsCount }}</div>
                <div class="label">{{ __('franchise::lang.total_contracts') }}</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="fc-stat">
                <div class="value">{{ $unitsCount }}</div>
                <div class="label">{{ __('franchise::lang.total_units') }}</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="fc-stat">
                @php
                    $activeRoyalty = $activeContract
                        ? $activeContract->feeRules->firstWhere('fee_type', 'royalty')
                        : null;
                    $activeMarketing = $activeContract
                        ? $activeContract->feeRules->firstWhere('fee_type', 'marketing')
                        : null;
                @endphp
                <div class="d-flex flex-wrap gap-2 mb-2">
                    <span class="fc-fee-chip {{ $activeRoyalty ? 'on-royalty' : 'off' }}">
                        {{ __('franchise::lang.fee_type_royalty') }} {{ $activeRoyalty ? $formatFeeRule($activeRoyalty) : '—' }}
                    </span>
                    <span class="fc-fee-chip {{ $activeMarketing ? 'on-marketing' : 'off' }}">
                        {{ __('franchise::lang.fee_type_marketing') }} {{ $activeMarketing ? $formatFeeRule($activeMarketing) : '—' }}
                    </span>
                </div>
                <div class="label">{{ __('franchise::lang.contract_active_fees') }}</div>
            </div>
        </div>
    </div>

    <div class="fc-layout">
        <div class="d-flex flex-column gap-5">
            <div class="fc-profile p-6">
                <h3 class="fw-bold fs-4 fc-profile-title mb-0">{{ __('franchise::lang.contact_info') }}</h3>
                <div class="fc-meta-row">
                    <div class="k">{{ __('franchise::lang.vat_no') }}</div>
                    <div class="v"><code>{{ $company->vat_no ?: '—' }}</code></div>
                </div>
                <div class="fc-meta-row">
                    <div class="k">{{ __('franchise::lang.city_and_address') }}</div>
                    <div class="v">
                        @if ($company->city)
                            @lang('franchise::lang.cities.' . $company->city)
                        @endif
                        @if ($company->street) — {{ $company->street }} @endif
                        @if ($company->national_address)
                            <div class="text-muted fs-8 mt-1">{{ $company->national_address }}</div>
                        @endif
                    </div>
                </div>
                <div class="fc-meta-row">
                    <div class="k">{{ __('franchise::lang.email') ?? 'Email' }}</div>
                    <div class="v">
                        @if ($company->email)
                            <a href="mailto:{{ $company->email }}" class="text-gray-800 text-hover-primary">{{ $company->email }}</a>
                        @else — @endif
                    </div>
                </div>
                <div class="fc-meta-row">
                    <div class="k">{{ __('franchise::lang.mobile') ?? 'Mobile' }}</div>
                    <div class="v">{{ $company->mobile ?: '—' }}</div>
                </div>
                @if ($company->tel)
                <div class="fc-meta-row">
                    <div class="k">{{ __('franchise::lang.tel') ?? 'Tel' }}</div>
                    <div class="v">{{ $company->tel }}</div>
                </div>
                @endif
                <div class="fc-meta-row">
                    <div class="k">{{ __('franchise::lang.created_at') }}</div>
                    <div class="v">{{ optional($company->created_at)->format('Y-m-d') }}</div>
                </div>
            </div>

            <div class="fc-profile p-6">
                <h3 class="fw-bold fs-4 fc-profile-title mb-0">{{ __('franchise::lang.supply_parties_grantor') }} / {{ __('franchise::lang.supply_parties_franchisee') }}</h3>
                <div class="fc-meta-row">
                    <div class="k">{{ __('franchise::lang.supply_parties_customer_contact') }}</div>
                    <div class="v">
                        {{ $company->customerContact->name ?? ($company->customer_contact_id ? '#'.$company->customer_contact_id : '—') }}
                    </div>
                </div>
                <div class="fc-meta-row">
                    <div class="k">{{ __('franchise::lang.supply_parties_supplier_contact') }}</div>
                    <div class="v">
                        {{ $company->supplierContact->name ?? ($company->supplier_contact_id ? '#'.$company->supplier_contact_id : '—') }}
                    </div>
                </div>
            </div>
        </div>

        <div>
            <div class="fc-contracts">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 px-6 pt-6 pb-4">
                    <div>
                        <h2 class="fw-bold fs-3 fc-contracts-title mb-1">{{ __('franchise::lang.contract_history') }}</h2>
                        <div class="text-muted fs-7">{{ __('franchise::lang.contract_history_hint') }}</div>
                    </div>
                    <div class="card-toolbar">
                        @if (! $hasActiveContract)
                            @dashboardcan(\Modules\Franchise\Support\FranchisePermissions::for('Companies', 'create'))
                            <a href="{{ route('franchise.contracts.create', $company->id) }}" class="btn btn-sm btn-primary">
                                <i class="ki-outline ki-plus fs-2"></i> {{ __('franchise::lang.add_new_contract') }}
                            </a>
                            @enddashboardcan
                        @else
                            <span class="badge badge-light-warning fw-bold px-4 py-3">
                                <i class="ki-outline ki-information fs-7 me-1 text-warning"></i>
                                {{ __('franchise::lang.active_contract_exists') }}
                            </span>
                        @endif
                    </div>
                </div>

                <div class="px-3 pb-5">
                    <div class="table-responsive">
                        <table class="table align-middle table-row-dashed fs-6 gy-4">
                            <thead>
                                <tr class="text-start text-muted fw-bold fs-7 text-uppercase gs-0">
                                    <th class="ps-6">{{ __('franchise::lang.contract_duration') }}</th>
                                    <th>{{ __('franchise::lang.start_date') }}</th>
                                    <th>{{ __('franchise::lang.end_date') }}</th>
                                    <th>{{ __('franchise::lang.contract_fees_section') }}</th>
                                    <th>{{ __('franchise::lang.status') }}</th>
                                    <th class="text-end pe-6 min-w-150px">{{ __('franchise::lang.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="text-gray-700 fw-semibold">
                                @forelse ($company->contracts as $contract)
                                    @php
                                        $royalty = $contract->feeRules->firstWhere('fee_type', 'royalty');
                                        $marketing = $contract->feeRules->firstWhere('fee_type', 'marketing');
                                    @endphp
                                    <tr>
                                        <td class="ps-6">{{ $contract->contract_duration }} {{ __('franchise::lang.months') }}</td>
                                        <td>{{ optional($contract->start_date)->format('Y-m-d') }}</td>
                                        <td>{{ optional($contract->end_date)->format('Y-m-d') }}</td>
                                        <td>
                                            <div class="d-flex flex-wrap">
                                                <span class="fc-fee-chip {{ $royalty ? 'on-royalty' : 'off' }}">
                                                    {{ __('franchise::lang.fee_type_royalty') }} {{ $royalty ? $formatFeeRule($royalty) : '—' }}
                                                </span>
                                                <span class="fc-fee-chip {{ $marketing ? 'on-marketing' : 'off' }}">
                                                    {{ __('franchise::lang.fee_type_marketing') }} {{ $marketing ? $formatFeeRule($marketing) : '—' }}
                                                </span>
                                            </div>
                                        </td>
                                        <td>{!! $contract->status_label !!}</td>
                                        <td class="text-end pe-6">
                                            @if ($contract->contract_file)
                                                <a href="{{ asset('storage/' . $contract->contract_file) }}" target="_blank"
                                                    class="btn btn-icon btn-light-primary btn-sm me-1" title="{{ __('franchise::lang.view_file') }}">
                                                    <i class="ki-outline ki-file fs-2"></i>
                                                </a>
                                            @endif
                                            @dashboardcan(\Modules\Franchise\Support\FranchisePermissions::for('Companies', 'update'))
                                            <a href="{{ route('franchise.contracts.edit', $contract->id) }}"
                                                class="btn btn-icon btn-light-warning btn-sm me-1" title="{{ __('franchise::lang.edit') }}">
                                                <i class="ki-outline ki-pencil fs-2"></i>
                                            </a>
                                            <button type="button" class="btn btn-icon btn-light-success btn-sm extend-contract-btn me-1"
                                                data-id="{{ $contract->id }}"
                                                data-end="{{ optional($contract->end_date)->format('Y-m-d') }}"
                                                title="{{ __('franchise::lang.extend_contract') }}">
                                                <i class="ki-outline ki-arrows-loop fs-2"></i>
                                            </button>
                                            @enddashboardcan
                                            <button type="button" class="btn btn-icon btn-light-info btn-sm view-history-btn"
                                                data-id="{{ $contract->id }}" title="{{ __('franchise::lang.view_history') }}">
                                                <i class="ki-outline ki-time fs-2"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-10">{{ __('franchise::lang.no_contracts') ?? '—' }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Extension history --}}
    <div class="modal fade" id="kt_modal_extension_history" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered mw-650px">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="fw-bold">{{ __('franchise::lang.extension_history') }}</h2>
                    <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                        <i class="ki-outline ki-cross fs-1"></i>
                    </div>
                </div>
                <div class="modal-body scroll-y mx-5 mx-xl-15 my-7">
                    <div class="table-responsive">
                        <table class="table table-row-dashed align-middle gs-0 gy-3">
                            <thead>
                                <tr class="fw-bold text-muted">
                                    <th>{{ __('franchise::lang.process_date') }}</th>
                                    <th>{{ __('franchise::lang.added_duration') }}</th>
                                    <th>{{ __('franchise::lang.from') }}</th>
                                    <th>{{ __('franchise::lang.to') }}</th>
                                </tr>
                            </thead>
                            <tbody id="extension_history_body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Extend --}}
    <div class="modal fade" id="kt_modal_extend_contract" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered mw-450px">
            <div class="modal-content">
                <form id="kt_modal_extend_contract_form">
                    @csrf
                    <input type="hidden" name="contract_id" id="extend_contract_id">
                    <div class="modal-header">
                        <h2 class="fw-bold">{{ __('franchise::lang.extend_contract') }}</h2>
                        <div class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal">
                            <i class="ki-outline ki-cross fs-1"></i>
                        </div>
                    </div>
                    <div class="modal-body py-10 px-lg-17">
                        <div class="fv-row mb-7">
                            <label class="required fs-6 fw-semibold mb-2">{{ __('franchise::lang.extension_duration_months') }}</label>
                            <input type="number" class="form-control form-control-solid" name="extension_duration" min="1" required />
                        </div>
                        <div class="text-muted fs-7">
                            {{ __('franchise::lang.current_end_date') }}: <span id="current_end_date_span" class="fw-bold"></span>
                        </div>
                    </div>
                    <div class="modal-footer flex-center">
                        <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">{{ __('franchise::lang.cancel') }}</button>
                        <button type="submit" id="kt_modal_extend_contract_submit" class="btn btn-success">
                            <span class="indicator-label">{{ __('franchise::lang.confirm_extension') }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

</div>
@endsection

@section('script')
<script>
    $(document).on('click', '.extend-contract-btn', function() {
        $('#extend_contract_id').val($(this).data('id'));
        $('#current_end_date_span').text($(this).data('end'));
        $('#kt_modal_extend_contract').modal('show');
    });

    $('#kt_modal_extend_contract_form').on('submit', function(e) {
        e.preventDefault();
        const id = $('#extend_contract_id').val();
        const btn = document.querySelector('#kt_modal_extend_contract_submit');
        btn.disabled = true;
        $.ajax({
            url: `/franchise/contracts/${id}/extend`,
            method: 'POST',
            data: $(this).serialize(),
            success: function() { location.reload(); },
            error: function() {
                btn.disabled = false;
                Swal.fire("{{ __('franchise::lang.error') }}", "{{ __('franchise::lang.error_occurred') }}", 'error');
            }
        });
    });

    $(document).on('click', '.view-history-btn', function() {
        const id = $(this).data('id');
        const tbody = $('#extension_history_body');
        tbody.html('<tr><td colspan="4" class="text-center">{{ __('franchise::lang.loading') }}</td></tr>');
        $('#kt_modal_extension_history').modal('show');
        $.get(`/franchise/contracts/${id}/extension-history`, function(data) {
            tbody.empty();
            if (data.length === 0) {
                tbody.append('<tr><td colspan="4" class="text-center">{{ __('franchise::lang.no_extensions_found') }}</td></tr>');
                return;
            }
            data.forEach(item => {
                tbody.append(`
                    <tr>
                        <td>${new Date(item.created_at).toLocaleDateString()}</td>
                        <td><span class="badge badge-light-success">+ ${item.added_months} {{ __('franchise::lang.months') }}</span></td>
                        <td>${item.old_end_date}</td>
                        <td><span class="text-primary fw-bold">${item.new_end_date}</span></td>
                    </tr>
                `);
            });
        });
    });
</script>
@endsection
