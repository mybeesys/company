@php
    $idPrefix = $idPrefix ?? '';
    $isAdd = $idPrefix === 'add_';
    $types = [
        'royalty' => [
            'label' => __('franchise::lang.fee_type_royalty'),
            'hint' => __('franchise::lang.contract_fee_type_hint_royalty'),
            'tone' => 'primary',
            'icon' => 'ki-outline ki-chart-simple-2',
            'default_enabled' => $isAdd,
        ],
        'marketing' => [
            'label' => __('franchise::lang.fee_type_marketing'),
            'hint' => __('franchise::lang.contract_fee_type_hint_marketing'),
            'tone' => 'info',
            'icon' => 'ki-outline ki-abstract-26',
            'default_enabled' => false,
        ],
    ];
    $methods = [
        'percentage' => __('franchise::lang.fee_method_percentage'),
        'fixed' => __('franchise::lang.fee_method_fixed'),
        'percentage_with_minimum' => __('franchise::lang.fee_method_percentage_with_minimum'),
        'tiered' => __('franchise::lang.fee_method_tiered'),
    ];
@endphp

<div class="franchise-contract-fees">
    @foreach ($types as $type => $meta)
        @php
            $boxId = $idPrefix.'fee_'.$type;
            $enabled = ! empty($meta['default_enabled']);
        @endphp
        <div class="contract-fee-type-box fee-tone-{{ $meta['tone'] }}"
             data-fee-type="{{ $type }}"
             id="{{ $boxId }}_box">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <span class="fee-type-icon flex-shrink-0">
                        <i class="{{ $meta['icon'] }} fs-2"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="fw-bold fs-5 text-gray-900">{{ $meta['label'] }}</div>
                        <div class="text-muted fs-8">{{ $meta['hint'] }}</div>
                    </div>
                </div>
                <div class="form-check form-switch form-check-custom form-check-solid flex-shrink-0">
                    <input type="hidden" name="fees[{{ $type }}][enabled]" value="0">
                    <input class="form-check-input contract-fee-enabled" type="checkbox" value="1"
                           name="fees[{{ $type }}][enabled]" id="{{ $boxId }}_enabled"
                           @checked($enabled)>
                    <label class="form-check-label fw-semibold" for="{{ $boxId }}_enabled">
                        {{ __('franchise::lang.contract_fee_enabled') }}
                    </label>
                </div>
            </div>

            <div class="contract-fee-off-hint mb-0 {{ $enabled ? 'd-none' : '' }}">
                <i class="ki-outline ki-information-2 fs-4 me-2"></i>
                {{ __('franchise::lang.contract_fee_off_hint') }}
            </div>

            <div class="contract-fee-fields {{ $enabled ? '' : 'd-none' }}">
                <div class="mb-4">
                    <label class="fs-7 fw-semibold text-gray-700 mb-2 d-block">{{ __('franchise::lang.contract_fee_calc_method') }}</label>
                    <div class="fee-method-pills" role="group">
                        @foreach ($methods as $method => $methodLabel)
                            <button type="button"
                                    class="fee-method-pill {{ $method === 'percentage' ? 'is-active' : '' }}"
                                    data-method="{{ $method }}">{{ $methodLabel }}</button>
                        @endforeach
                    </div>
                    <select class="form-select form-select-solid contract-fee-method d-none"
                            name="fees[{{ $type }}][calc_method]" id="{{ $boxId }}_method">
                        @foreach ($methods as $method => $methodLabel)
                            <option value="{{ $method }}" @selected($method === 'percentage')>{{ $methodLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="row g-4 mb-3">
                    <div class="col-md-4 fee-field-percentage">
                        <label class="required fs-7 fw-semibold text-gray-700 mb-2" for="{{ $boxId }}_percentage">
                            {{ __('franchise::lang.contract_fee_percentage') }}
                        </label>
                        <div class="input-group input-group-solid">
                            <input type="number" step="0.01" min="0" max="100"
                                   class="form-control form-control-solid contract-fee-percentage-input"
                                   name="fees[{{ $type }}][percentage]" id="{{ $boxId }}_percentage"
                                   placeholder="5.00"
                                   inputmode="decimal">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-md-4 fee-field-fixed d-none">
                        <label class="fs-7 fw-semibold text-gray-700 mb-2">{{ __('franchise::lang.contract_fee_fixed_amount') }}</label>
                        <div class="input-group input-group-solid">
                            <input type="number" step="0.01" min="0"
                                   class="form-control form-control-solid"
                                   name="fees[{{ $type }}][fixed_amount]" id="{{ $boxId }}_fixed"
                                   placeholder="0.00">
                            <span class="input-group-text">{{ __('franchise::lang.amount_unit') }}</span>
                        </div>
                    </div>
                    <div class="col-md-4 fee-field-minimum d-none">
                        <label class="fs-7 fw-semibold text-gray-700 mb-2">{{ __('franchise::lang.contract_fee_minimum_amount') }}</label>
                        <div class="input-group input-group-solid">
                            <input type="number" step="0.01" min="0"
                                   class="form-control form-control-solid"
                                   name="fees[{{ $type }}][minimum_amount]" id="{{ $boxId }}_minimum"
                                   placeholder="0.00">
                            <span class="input-group-text">{{ __('franchise::lang.amount_unit') }}</span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="fs-7 fw-semibold text-gray-700 mb-2">{{ __('franchise::lang.contract_fee_scope') }}</label>
                        <select class="form-select form-select-solid js-franchise-select2" name="fees[{{ $type }}][scope]" id="{{ $boxId }}_scope">
                            <option value="per_establishment" selected>{{ __('franchise::lang.fee_scope_per_establishment') }}</option>
                            <option value="franchisee_aggregate">{{ __('franchise::lang.fee_scope_franchisee_aggregate') }}</option>
                        </select>
                    </div>
                </div>

                <div class="fee-field-tiers d-none mb-3">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <label class="fs-7 fw-semibold text-gray-700 mb-0">{{ __('franchise::lang.contract_fee_tiers_builder') }}</label>
                        <button type="button" class="btn btn-sm btn-light-warning fee-tier-add">
                            <i class="ki-outline ki-plus fs-5"></i> {{ __('franchise::lang.contract_fee_tier_add') }}
                        </button>
                    </div>
                    <div class="fee-tiers-rows mb-2"></div>
                    <textarea class="form-control form-control-solid fee-tiers-json d-none" rows="2"
                              name="fees[{{ $type }}][tiers]" id="{{ $boxId }}_tiers"></textarea>
                </div>

                <details class="mb-3">
                    <summary class="fs-7 fw-semibold text-muted mb-3" style="cursor:pointer">
                        {{ __('franchise::lang.contract_fee_advanced') }}
                    </summary>
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="fs-7 fw-semibold text-gray-700 mb-2">{{ __('franchise::lang.contract_fee_sales_basis') }}</label>
                            <select class="form-select form-select-solid js-franchise-select2" name="fees[{{ $type }}][sales_basis]" id="{{ $boxId }}_basis">
                                <option value="">{{ __('franchise::lang.contract_fee_sales_basis_default') }}</option>
                                <option value="net_before_tax_after_discounts_returns">{{ __('franchise::lang.fee_basis_net_before_tax') }}</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="fs-7 fw-semibold text-gray-700 mb-2">{{ __('franchise::lang.contract_fee_excluded_products') }}</label>
                            <input type="text" class="form-control form-control-solid"
                                   name="fees[{{ $type }}][excluded_product_ids]" id="{{ $boxId }}_excluded"
                                   placeholder="{{ __('franchise::lang.contract_fee_excluded_products_placeholder') }}">
                        </div>
                    </div>
                </details>

                <div class="fee-live-preview">
                    <span class="fee-live-preview-label">{{ __('franchise::lang.contract_fee_live_preview') }}</span>
                    <span class="fee-live-preview-text">—</span>
                </div>
            </div>
        </div>
    @endforeach
</div>
