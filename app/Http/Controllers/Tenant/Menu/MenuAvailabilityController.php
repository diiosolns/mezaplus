<?php

namespace App\Http\Controllers\Tenant\Menu;

use App\Http\Controllers\Controller;
use App\Models\Tenancy\Tenant;
use Illuminate\View\View;

/** Page hosting the AvailabilityManager component (branch prices and sold-out switches). */
class MenuAvailabilityController extends Controller
{
    public function show(Tenant $tenant): View
    {
        return view('tenant.menus.availability', ['tenant' => $tenant]);
    }
}
