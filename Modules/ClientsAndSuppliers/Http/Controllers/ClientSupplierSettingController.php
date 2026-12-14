<?php

namespace Modules\ClientsAndSuppliers\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\ClientsAndSuppliers\Http\Requests\StoreLoyaltyPointSetting;

class ClientSupplierSettingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return redirect()->to(url('/general-setting').'#reward_points_tab');
    }

    public function storeLoyaltyPointsSettings(StoreLoyaltyPointSetting $request)
    {
        return redirect()->to(url('/general-setting').'#reward_points_tab');
    }
}
