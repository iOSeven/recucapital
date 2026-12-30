<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->attributes->get('activeCompany');
        $user = $request->user();
        $modules = $company instanceof Company
            ? Module::query()
                ->orderBy('name')
                ->get()
                ->filter(fn (Module $module): bool => $user->isAdmin()
                    || ($company->moduleEnabled($module->slug) && $user->moduleEnabled($module->slug)))
            : collect();

        return view('dashboard.home', [
            'company' => $company,
            'modules' => $modules,
        ]);
    }
}
