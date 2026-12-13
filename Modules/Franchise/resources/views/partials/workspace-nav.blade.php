@php
    $ws = $ws ?? \Modules\Franchise\Support\FranchiseWorkspace::nav($area ?? 'companies', $branchSub ?? 'branches');
@endphp
<div class="franchise-workspace mb-6">
    <ul class="nav nav-stretch nav-line-tabs nav-line-tabs-2x border-transparent fw-bold fs-5 mb-0">
        @if ($ws['canCompanies'])
            <li class="nav-item">
                <a class="nav-link text-active-primary {{ $ws['area'] === 'companies' ? 'active' : '' }}"
                   href="{{ $ws['companiesUrl'] }}">
                    <i class="ki-outline ki-briefcase fs-4 me-2"></i>{{ __('franchise::lang.workspace_tab_companies') }}
                </a>
            </li>
        @endif
        @if ($ws['showBranchesArea'] && $ws['branchesAreaUrl'])
            <li class="nav-item">
                <a class="nav-link text-active-primary {{ $ws['area'] === 'branches' ? 'active' : '' }}"
                   href="{{ $ws['branchesAreaUrl'] }}">
                    <i class="ki-outline ki-geolocation fs-4 me-2"></i>{{ __('franchise::lang.workspace_tab_branches') }}
                </a>
            </li>
        @endif
    </ul>

    @if ($ws['area'] === 'branches')
        <ul class="nav nav-pills nav-pills-custom franchise-workspace-sub mt-5 gap-2">
            @if ($ws['canBranches'])
                <li class="nav-item">
                    <a class="nav-link {{ $ws['branchSub'] === 'branches' ? 'active' : '' }}" href="{{ $ws['branchesUrl'] }}">
                        {{ __('franchise::lang.workspace_sub_branches') }}
                    </a>
                </li>
            @endif
            @if ($ws['canVisits'])
                <li class="nav-item">
                    <a class="nav-link {{ $ws['branchSub'] === 'visits' ? 'active' : '' }}" href="{{ $ws['visitsUrl'] }}">
                        {{ __('franchise::lang.workspace_sub_visits') }}
                    </a>
                </li>
            @endif
            @if ($ws['canOps'])
                <li class="nav-item">
                    <a class="nav-link {{ $ws['branchSub'] === 'ops' ? 'active' : '' }}" href="{{ $ws['opsUrl'] }}">
                        {{ __('franchise::lang.workspace_sub_ops') }}
                    </a>
                </li>
            @endif
        </ul>
    @endif
</div>
<style>
    .franchise-workspace-sub .nav-link {
        border-radius: 999px;
        padding: .45rem 1rem;
        font-size: .92rem;
        font-weight: 700;
        color: #7e8299;
        background: #fbf8ef;
        border: 1px solid #ece7d8;
    }
    .franchise-workspace-sub .nav-link.active {
        color: var(--bs-primary-inverse, #1e2129);
        background: var(--bs-primary, #e9b71f);
        border-color: transparent;
    }
</style>
