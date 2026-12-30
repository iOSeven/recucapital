<?php

namespace App\Providers;

use App\Models\Company;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer(['layouts.sidebar', 'partials.navbar'], function ($view): void {
            $user = Auth::user();
            if (! $user) {
                return;
            }

            $companies = $user->isAdmin()
                ? Company::query()->orderBy('name')->get()
                : $user->companies()->where('companies.active', true)->orderBy('name')->get();
            $activeCompany = request()->attributes->get('activeCompany');
            $requestedCompanyId = request()->query('company_id');

            if ($requestedCompanyId && $requestedCompanyId !== 'all' && $requestedCompanyId !== 'unassigned') {
                $activeCompany = $companies->firstWhere('id', (int) $requestedCompanyId);
            } elseif (! $activeCompany && ! in_array($requestedCompanyId, ['all', 'unassigned'], true)) {
                $activeCompany = $companies->firstWhere('id', session('active_company_id'));
            }

            $moduleAccess = $activeCompany
                ? $activeCompany->modules()
                    ->wherePivot('enabled', true)
                    ->where(function ($query) {
                        $query->whereNull('company_module.valid_until')
                            ->orWhere('company_module.valid_until', '>=', today()->toDateString());
                    })
                    ->get()
                    ->keyBy('slug')
                : collect();
            $userModuleAccess = $user->modules()->get()->keyBy('slug');

            $view->with([
                'accessibleCompanies' => $companies,
                'activeCompany' => $activeCompany,
                'activeModuleAccess' => $moduleAccess,
                'activeUserModuleAccess' => $userModuleAccess,
            ]);
        });
    }
}
