<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $company = $request->attributes->get('activeCompany');
        if (! $company instanceof Company) {
            return redirect()->route('admin.modules.index')
                ->with('warning', 'Registra una empresa antes de abrir la cartera.');
        }

        return redirect()->route('personnel.index', [
            'company' => $company,
            'company_id' => $company->id,
        ]);
    }
}
