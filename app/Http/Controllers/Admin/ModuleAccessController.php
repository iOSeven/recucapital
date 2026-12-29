<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ModuleAccessController extends Controller
{
    public function index(Request $request)
    {
        $companies = Company::query()->orderBy('name')->get();
        $company = $request->filled('company_id')
            ? Company::query()->findOrFail($request->integer('company_id'))
            : $companies->first();

        return view('admin.modules.index', [
            'companies' => $companies,
            'company' => $company,
            'modules' => Module::query()->orderBy('name')->get(),
            'accesses' => $company?->modules()->get()->keyBy('id') ?? collect(),
        ]);
    }

    public function update(Request $request, Company $company)
    {
        $validated = $request->validate([
            'modules' => ['nullable', 'array'],
            'modules.*.enabled' => ['nullable', 'boolean'],
            'modules.*.normal_users_can_manage' => ['nullable', 'boolean'],
            'modules.*.valid_until' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $accesses = [];
        foreach (Module::query()->get() as $module) {
            $settings = $validated['modules'][$module->slug] ?? [];
            $enabled = (bool) ($settings['enabled'] ?? false);
            $accesses[$module->id] = [
                'enabled' => $enabled,
                'normal_users_can_manage' => $enabled && (bool) ($settings['normal_users_can_manage'] ?? false),
                'valid_until' => $settings['valid_until'] ?? null,
            ];
        }

        DB::transaction(fn () => $company->modules()->sync($accesses));

        return redirect()
            ->route('admin.modules.index', ['company_id' => $company->id])
            ->with('success', "Los módulos y permisos de {$company->name} se actualizaron.");
    }
}
