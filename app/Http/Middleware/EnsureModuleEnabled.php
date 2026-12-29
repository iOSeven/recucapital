<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if ($request->user()?->isAdmin()) {
            return $next($request);
        }

        $company = $request->attributes->get('activeCompany');
        abort_unless(
            $company instanceof Company
                && $company->moduleEnabled($module)
                && $request->user()->moduleEnabled($module),
            403,
            'Este módulo no está habilitado para tu usuario o para la empresa.'
        );

        return $next($request);
    }
}
