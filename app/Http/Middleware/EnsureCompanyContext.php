<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $routeCompany = $request->route('company');
        $requestedId = $routeCompany instanceof Company
            ? $routeCompany->id
            : ($routeCompany ?? $request->input('company_id', $request->query('company_id')));
        $requestedId = blank($requestedId) ? null : $requestedId;
        $companyFilter = null;

        if ($user->isAdmin() && in_array($requestedId, ['all', 'unassigned'], true)
            && $request->routeIs('whatsapp.contacts.index', 'whatsapp.contacts.table', 'whatsapp.contacts.manage-table')) {
            $companyFilter = $requestedId;
            $request->session()->forget('active_company_id');
            $request->attributes->set('activeCompany', null);
            $request->attributes->set('companyFilter', $companyFilter);

            return $next($request);
        }

        $companies = $user->isAdmin()
            ? Company::query()
            : $user->companies()->where('companies.active', true);
        $requestedId ??= $request->session()->get('active_company_id');
        $company = $requestedId === null
            ? null
            : (clone $companies)->whereKey($requestedId)->first();

        if ($requestedId !== null && ! $company) {
            if ($request->input('company_id') !== null || $request->query('company_id') !== null || $routeCompany !== null) {
                abort(403, 'No tienes acceso a la empresa seleccionada.');
            }
        }

        $company ??= (clone $companies)->orderBy('name')->first();

        if (! $company && ! $user->isAdmin() && ! $request->routeIs('dashboard')) {
            abort(403, 'Tu usuario aún no tiene empresas asignadas. Contacta al administrador.');
        }

        if ($company) {
            $request->session()->put('active_company_id', $company->id);
        } else {
            $request->session()->forget('active_company_id');
        }

        $request->attributes->set('activeCompany', $company);
        $request->attributes->set('companyFilter', $company?->id);

        return $next($request);
    }
}
