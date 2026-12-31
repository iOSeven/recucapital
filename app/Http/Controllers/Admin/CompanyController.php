<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CollectionMessageSetting;
use App\Models\Company;
use App\Models\Location;
use App\Models\LocationImport;
use App\Models\OutboundMessage;
use App\Models\Person;
use App\Models\PersonnelSync;
use App\Models\Route as SmartRoute;
use App\Models\SavedMessage;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompanyController extends Controller
{
    public function index()
    {
        $companies = Company::query()
            ->with(['users', 'modules'])
            ->orderBy('name')
            ->get();
        $editingCompanyId = request()->session()->getOldInput('record_id');

        return view('admin.companies.index', [
            'companies' => $companies,
            'editingCompany' => $editingCompanyId
                ? $companies->firstWhere('id', (int) $editingCompanyId)
                : null,
        ]);
    }

    public function create()
    {
        return view('admin.companies.form', [
            'company' => new Company(['active' => true]),
            'formAction' => route('admin.companies.store'),
            'formMethod' => 'POST',
            'title' => 'Crear empresa',
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateCompany($request);
        $validated['active'] = $request->boolean('active');
        Company::create($validated);

        return redirect()->route('admin.companies.index')->with('success', 'Empresa creada correctamente.');
    }

    public function edit(Company $company)
    {
        return view('admin.companies.form', [
            'company' => $company,
            'formAction' => route('admin.companies.update', $company),
            'formMethod' => 'PUT',
            'title' => 'Editar empresa',
        ]);
    }

    public function update(Request $request, Company $company)
    {
        $validated = $this->validateCompany($request, $company);
        $validated['active'] = $request->boolean('active');

        $credentialsChanged = collect(['api_user', 'api_password', 'auth_url'])
            ->contains(fn (string $field) => array_key_exists($field, $validated)
                && $validated[$field] !== null
                && $validated[$field] !== $company->{$field});
        if (($validated['api_password'] ?? null) === null) {
            unset($validated['api_password']);
        }
        if ($credentialsChanged) {
            $validated['token'] = null;
            $validated['token_expires_at'] = null;
        }

        $company->update($validated);

        return redirect()->route('admin.companies.index')->with('success', 'Empresa actualizada correctamente.');
    }

    public function destroy(Company $company)
    {
        if ($this->hasOperationalData($company)) {
            throw ValidationException::withMessages([
                'company' => 'La empresa contiene datos asociados. Desactívala para conservar el historial y revocar el acceso normal.',
            ]);
        }

        DB::transaction(fn () => $company->delete());

        return redirect()->route('admin.companies.index')->with('success', 'Empresa eliminada correctamente.');
    }

    private function validateCompany(Request $request, ?Company $company = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'api_user' => ['required', 'string', 'max:255'],
            'api_password' => [$company ? 'nullable' : 'required', 'string', 'max:255'],
            'office_id' => ['required', 'string', 'max:255'],
            'auth_url' => ['required', 'url', 'max:255'],
            'personnel_url' => ['required', 'url', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }

    private function hasOperationalData(Company $company): bool
    {
        return Person::query()->where('company_id', $company->id)->exists()
            || PersonnelSync::query()->where('company_id', $company->id)->exists()
            || Location::query()->where('company_id', $company->id)->exists()
            || LocationImport::query()->where('company_id', $company->id)->exists()
            || SmartRoute::query()->where('company_id', $company->id)->exists()
            || WhatsAppContact::query()->where('company_id', $company->id)->exists()
            || OutboundMessage::query()->where('company_id', $company->id)->exists()
            || WhatsAppTemplate::query()->where('company_id', $company->id)->exists()
            || SavedMessage::query()->where('company_id', $company->id)->exists()
            || CollectionMessageSetting::query()->where('company_id', $company->id)->exists();
    }
}
