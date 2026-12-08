<?php

declare(strict_types=1);

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Accounting\Models\AccountingAccount;
use Modules\Accounting\Services\CashFlowGuideService;

final class CashFlowGuideController extends Controller
{
    public function show(CashFlowGuideService $guide): View
    {
        $status = $guide->status();
        $accounts = AccountingAccount::forDropdown('', includeParents: true);

        return view('accounting::reports.cash_flow_guide', [
            'guide' => $status,
            'accounts' => $accounts,
            'fingerprint' => $status['fingerprint'],
        ]);
    }

    public function store(Request $request, CashFlowGuideService $guide): RedirectResponse
    {
        $action = (string) $request->input('guide_action', 'save');

        if ($action === 'seed_empty' || $action === 'seed_overwrite') {
            $seeded = $guide->seedFromAutoResolve(onlyEmpty: $action === 'seed_empty');

            return redirect()
                ->route('cash-flow.guide')
                ->with('status', __('accounting::lang.cf_guide_seeded', ['count' => $seeded]));
        }

        $maps = $request->input('maps', []);
        if (! is_array($maps)) {
            $maps = [];
        }

        $result = $guide->save($maps);

        return redirect()
            ->route('cash-flow')
            ->with('status', __('accounting::lang.cf_guide_saved', [
                'saved' => $result['saved'],
                'cleared' => $result['cleared'],
            ]));
    }
}
