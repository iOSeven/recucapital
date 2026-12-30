<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppTemplate;
use App\Services\TemplateParameterMappingValidator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WhatsAppTemplateController extends Controller
{
    public function index(Request $request)
    {
        $company = $request->attributes->get('activeCompany');
        $templates = WhatsAppTemplate::query()->where(function ($query) use ($company, $request) {
            $query->where('company_id', $company?->id);
            if ($company && $request->user()->isAdmin()) {
                $query->orWhereNull('company_id');
            }
        })->orderBy('name')->orderBy('language')->get();
        $editingTemplateId = $request->session()->getOldInput('record_id');

        return view('whatsapp.templates.index', [
            'templates' => $templates,
            'editingTemplate' => $editingTemplateId
                ? $templates->firstWhere('id', (int) $editingTemplateId)
                : null,
            'activeCompany' => $company,
        ]);
    }

    public function store(Request $request, TemplateParameterMappingValidator $parameterValidator)
    {
        WhatsAppTemplate::create([
            ...$this->validatedTemplate($request, $parameterValidator),
            'company_id' => $request->attributes->get('activeCompany')?->id,
        ]);

        return redirect()->route('whatsapp.templates.index', ['company_id' => $request->attributes->get('activeCompany')?->id])->with('success', 'Plantilla Meta guardada.');
    }

    public function update(
        Request $request,
        WhatsAppTemplate $whatsAppTemplate,
        TemplateParameterMappingValidator $parameterValidator
    ) {
        $this->ensureTemplateCompany($request, $whatsAppTemplate);
        $whatsAppTemplate->update([
            ...$this->validatedTemplate($request, $parameterValidator, $whatsAppTemplate),
            'company_id' => $whatsAppTemplate->company_id,
        ]);

        return redirect()->route('whatsapp.templates.index', ['company_id' => $request->attributes->get('activeCompany')?->id])->with('success', 'Plantilla Meta actualizada.');
    }

    public function destroy(Request $request, WhatsAppTemplate $whatsAppTemplate)
    {
        $this->ensureTemplateCompany($request, $whatsAppTemplate);
        $whatsAppTemplate->delete();

        return redirect()->route('whatsapp.templates.index', ['company_id' => $request->attributes->get('activeCompany')?->id])->with('success', 'Plantilla Meta eliminada.');
    }

    private function validatedTemplate(
        Request $request,
        TemplateParameterMappingValidator $parameterValidator,
        ?WhatsAppTemplate $whatsAppTemplate = null
    ): array {
        $companyId = $whatsAppTemplate
            ? $whatsAppTemplate->company_id
            : $request->attributes->get('activeCompany')?->id;
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:512',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('whatsapp_templates')
                    ->where(fn ($query) => $query->where('language', $request->input('language')))
                    ->where(fn ($query) => $query->where('company_id', $companyId))
                    ->ignore($whatsAppTemplate?->id),
            ],
            'language' => ['required', 'string', 'max:16', 'regex:/^[a-z]{2,3}(?:_[A-Z]{2})?$/'],
            'status' => ['required', Rule::in(['APPROVED', 'PENDING', 'PAUSED', 'REJECTED'])],
            'body_preview' => ['required', 'string', 'max:1024'],
            'parameter_format' => ['required', Rule::in(['none', 'named', 'positional'])],
            'parameters' => ['nullable', 'array', 'max:10'],
            'parameters.*.name' => ['nullable', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'parameters.*.source' => ['required', Rule::in([
                ...TemplateParameterMappingValidator::SOURCES,
            ])],
            'parameters.*.value' => ['nullable', 'string', 'max:1024'],
            'has_url_button' => ['sometimes', 'boolean'],
            'button_label' => ['nullable', 'required_if:has_url_button,1', 'string', 'max:40'],
            'button_url' => ['nullable', 'required_if:has_url_button,1', 'url', 'max:2048'],
        ]);

        $parameters = array_values($validated['parameters'] ?? []);
        $parameterValidator->validate($validated['body_preview'], $validated['parameter_format'], $parameters);

        $hasUrlButton = $request->boolean('has_url_button');
        if ($hasUrlButton && strtolower((string) parse_url($validated['button_url'], PHP_URL_SCHEME)) !== 'https') {
            throw ValidationException::withMessages([
                'button_url' => 'La URL del botón debe usar HTTPS.',
            ]);
        }

        return [
            'name' => $validated['name'],
            'language' => $validated['language'],
            'category' => 'UTILITY',
            'status' => $validated['status'],
            'body_preview' => $validated['body_preview'],
            'parameter_format' => $validated['parameter_format'],
            'parameters' => array_map(fn (array $parameter) => [
                'name' => $validated['parameter_format'] === 'named' ? ($parameter['name'] ?? null) : null,
                'source' => $parameter['source'],
                'value' => $parameter['source'] === 'fixed' ? trim($parameter['value']) : null,
            ], $parameters),
            'url_button_label' => $hasUrlButton ? $validated['button_label'] : null,
            'url_button_url' => $hasUrlButton ? $validated['button_url'] : null,
        ];
    }

    private function ensureTemplateCompany(Request $request, WhatsAppTemplate $template): void
    {
        if (! $request->user()->isAdmin()
            && $template->company_id !== $request->attributes->get('activeCompany')?->id) {
            abort(404);
        }
    }
}
