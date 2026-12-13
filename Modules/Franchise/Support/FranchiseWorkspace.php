<?php

namespace Modules\Franchise\Support;

/**
 * Companies / branches workspace tabs (sidebar items moved into the companies page).
 */
final class FranchiseWorkspace
{
    /**
     * @return array{
     *     area: string,
     *     branchSub: string,
     *     canCompanies: bool,
     *     canBranches: bool,
     *     canVisits: bool,
     *     canOps: bool,
     *     showBranchesArea: bool,
     *     companiesUrl: string,
     *     branchesUrl: string,
     *     visitsUrl: string,
     *     opsUrl: string,
     *     branchesAreaUrl: string|null
     * }
     */
    public static function nav(string $area, string $branchSub = 'branches'): array
    {
        $fid = request()->integer('franchise_id') ?: null;
        $q = array_filter(['franchise_id' => $fid]);

        $canCompanies = FranchiseAccess::can(FranchisePermissions::for('Companies', 'show'));
        $canBranches = FranchiseAccess::can(FranchisePermissions::for('Branches', 'show'));
        $canVisits = FranchiseAccess::can(FranchisePermissions::for('Visits', 'show'));
        $canOps = FranchiseAccess::can(FranchisePermissions::for('OpsVisits', 'show'));

        $companiesUrl = route('franchise.companies.index');
        $branchesUrl = route('franchise.branches.index', $q);
        $visitsUrl = route('franchise.visits.index', $q);
        $opsUrl = route('franchise.ops-visits.index', $q);

        $branchesAreaUrl = null;
        if ($canBranches) {
            $branchesAreaUrl = $branchesUrl;
        } elseif ($canVisits) {
            $branchesAreaUrl = $visitsUrl;
        } elseif ($canOps) {
            $branchesAreaUrl = $opsUrl;
        }

        return [
            'area' => $area,
            'branchSub' => $branchSub,
            'canCompanies' => $canCompanies,
            'canBranches' => $canBranches,
            'canVisits' => $canVisits,
            'canOps' => $canOps,
            'showBranchesArea' => $canBranches || $canVisits || $canOps,
            'companiesUrl' => $companiesUrl,
            'branchesUrl' => $branchesUrl,
            'visitsUrl' => $visitsUrl,
            'opsUrl' => $opsUrl,
            'branchesAreaUrl' => $branchesAreaUrl,
        ];
    }
}
