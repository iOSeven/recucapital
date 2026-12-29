<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleManagementEnabled
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if ($request->user()?->isAdmin()) {
            return $next($request);
        }

        $company = $request->attributes->get('activeCompany');
        abort_unless(
            $company instanceof Company && $company->usersCanManageModule($module),
            403,
            'La administración de este módulo está reservada al administrador.'
        );

        return $next($request);
    }
}
