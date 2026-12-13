@extends('layouts.app')
@section('title', __('franchise::lang.branches_mgmt'))

@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
@endphp

@section('css')
<style>
    .franchise-branches-page {
        --fb-brand: var(--bs-primary, #e9b71f);
        --fb-brand-ink: var(--bs-primary-inverse, #1e2129);
        --fb-brand-soft: var(--bs-primary-light, #fdf6e3);
        --fb-line: #ece7d8;
        --fb-ink: #1e2129;
        --fb-muted: #7e8299;
        --fb-soft: #fbf8ef;
    }
    .franchise-branches-page .fb-hero {
        border: 1px solid var(--fb-line);
        border-radius: 1.25rem;
        padding: 1.45rem 1.65rem;
        background:
            radial-gradient(900px 220px at 100% -30%, color-mix(in srgb, var(--fb-brand) 20%, transparent), transparent 58%),
            linear-gradient(160deg, #fff 0%, var(--fb-soft) 100%);
        margin-bottom: 1.35rem;
        box-shadow: 0 12px 28px rgba(30, 33, 41, 0.045);
    }
    .franchise-branches-page .fb-panel {
        border: 1px solid var(--fb-line);
        border-radius: 1.2rem;
        background: #fff;
        box-shadow: 0 10px 26px rgba(30, 33, 41, 0.04);
        overflow: hidden;
    }
    .franchise-branches-page .fb-panel .card-header {
        border-bottom: 1px solid var(--fb-line);
        background: linear-gradient(180deg, #fff 0%, var(--fb-soft) 160%);
    }
    .franchise-branches-page .table thead th {
        background: var(--fb-soft);
        border-bottom-color: var(--fb-line) !important;
    }
</style>
@endsection

@section('content')
<div class="container-fluid py-3 franchise-branches-page" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
    @include('franchise::partials.workspace-nav', ['area' => 'branches', 'branchSub' => 'branches'])
    @if (session('success'))
        <div class="alert alert-success mb-5">{{ session('success') }}</div>
    @endif

    <div class="fb-hero">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h1 class="fs-2x fw-bolder text-gray-900 mb-2">{{ __('franchise::lang.branches_mgmt') }}</h1>
                <p class="text-muted mb-0 fs-6">{{ __('franchise::lang.branches_page_hint') }}</p>
            </div>
            @if ($canCreate ?? false)
                <a href="{{ route('franchise.branches.create', array_filter(['franchise_id' => $filterFranchiseId ?? null])) }}" class="btn btn-primary {{ ($eligibleCount ?? 0) < 1 ? 'disabled' : '' }}"
                   @if (($eligibleCount ?? 0) < 1) aria-disabled="true" tabindex="-1" @endif>
                    <i class="ki-outline ki-plus fs-2"></i> {{ __('franchise::lang.add_new_branch') }}
                </a>
            @endif
        </div>
        @if (($canCreate ?? false) && ($eligibleCount ?? 0) < 1)
            <div class="text-muted fs-7 fw-semibold mt-4">{{ __('franchise::lang.branch_no_capacity_hint') }}</div>
        @endif
        @if (! empty($filterFranchiseId))
            <div class="d-flex flex-wrap align-items-center gap-2 mt-4">
                <span class="badge badge-light-primary fs-7 fw-semibold">{{ __('franchise::lang.branches_filtered_for', ['name' => $filterFranchiseName]) }}</span>
                <a href="{{ route('franchise.branches.index') }}" class="fs-8 fw-semibold">{{ __('franchise::lang.branches_clear_filter') }}</a>
            </div>
        @endif
    </div>

    <div class="fb-panel card card-flush">
        <div class="card-header border-0 pt-6">
            <div class="card-title">
                <h3 class="fw-bold mb-0">{{ __('franchise::lang.branch_list_title') }}</h3>
            </div>
        </div>
        <div class="card-body py-4">
            <div class="table-responsive">
                <table class="table align-middle table-row-dashed fs-6 gy-5" id="branches_table">
                    <thead>
                        <tr class="text-start text-muted fw-bold fs-7 text-uppercase gs-0">
                            <th class="text-start">{{ __('franchise::lang.branch_code') }}</th>
                            <th class="text-start">{{ __('franchise::lang.branch_name') }}</th>
                            <th class="text-start">{{ __('franchise::lang.franchisee') }}</th>
                            <th class="text-start">{{ __('franchise::lang.city_region') }}</th>
                            <th class="text-start">{{ __('franchise::lang.status') }}</th>
                            <th class="text-end min-w-100px">{{ __('franchise::lang.actions') }}</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
<script>
    const branchesTable = $('#branches_table').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: "{{ route('franchise.branches.index') }}",
            data: function (d) {
                @if (! empty($filterFranchiseId))
                d.franchise_id = {{ (int) $filterFranchiseId }};
                @endif
            }
        },
        columns: [
            { data: 'code' },
            { data: 'name' },
            { data: 'franchise_name' },
            { data: 'location_info', name: 'city' },
            { data: 'status_label', name: 'is_active' },
            { data: 'actions', className: 'text-end', orderable: false, searchable: false }
        ],
        order: [[0, 'desc']]
    });

    function deleteBranch(id) {
        Swal.fire({
            text: @json(__('franchise::lang.branch_delete_confirm')),
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: @json(__('franchise::lang.delete')),
            cancelButtonText: @json(__('franchise::lang.cancel')),
            customClass: {
                confirmButton: 'btn btn-danger',
                cancelButton: 'btn btn-light'
            }
        }).then(function (result) {
            if (!result.isConfirmed) return;
            $.ajax({
                url: "{{ url('franchise/branches') }}/" + id,
                method: 'DELETE',
                data: { _token: "{{ csrf_token() }}" },
                success: function (res) {
                    branchesTable.ajax.reload(null, false);
                    Swal.fire({
                        text: res.message || @json(__('franchise::lang.deleted_successfully')),
                        icon: 'success',
                        confirmButtonText: @json(__('franchise::lang.ok'))
                    });
                },
                error: function (err) {
                    Swal.fire({
                        text: err.responseJSON?.message || @json(__('franchise::lang.error')),
                        icon: 'error',
                        confirmButtonText: @json(__('franchise::lang.ok'))
                    });
                }
            });
        });
    }
</script>
@endsection
