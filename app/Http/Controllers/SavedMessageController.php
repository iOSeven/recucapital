<?php

namespace App\Http\Controllers;

use App\Models\CollectionMessageSetting;
use App\Models\SavedMessage;
use App\Services\TemplateParameterMappingValidator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SavedMessageController extends Controller
{
    public function index()
    {
        $request = request();
        $company = $request->attributes->get('activeCompany');
        $messages = SavedMessage::query()->where(function ($query) use ($company, $request) {
            $query->where('company_id', $company?->id);
            if ($company && $request->user()->isAdmin()) {
                $query->orWhereNull('company_id');
            }
        })->orderBy('channel')->orderBy('name')->get();
        $editingMessageId = $request->session()->getOldInput('record_id');

        return view('collections.messages.index', [
            'messages' => $messages,
            'editingMessage' => $editingMessageId
                ? $messages->firstWhere('id', (int) $editingMessageId)
                : null,
            'settings' => $this->settingsFor($company?->id),
            'activeCompany' => $company,
        ]);
    }

    public function store(Request $request, TemplateParameterMappingValidator $parameterValidator)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'channel' => ['required', Rule::in(['sms'])],
            'body' => ['required', 'string', 'max:4096'],
            'parameter_format' => ['nullable', Rule::in(['none', 'named', 'positional'])],
            'parameters' => ['nullable', 'array', 'max:10'],
            'parameters.*.name' => ['nullable', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'parameters.*.source' => ['required', Rule::in(TemplateParameterMappingValidator::SOURCES)],
            'parameters.*.value' => ['nullable', 'string', 'max:1024'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'append_financial_summary' => ['sometimes', 'boolean'],
        ]);
        $parameterFormat = $validated['parameter_format'] ?? 'none';
        $parameters = array_values($validated['parameters'] ?? []);
        $parameterValidator->validate($validated['body'], $parameterFormat, $parameters);

        $company = $request->attributes->get('activeCompany');
        $submittedCompanyId = $validated['company_id'] ?? $company?->id;
        if (! $company || $company->id !== (int) $submittedCompanyId) {
            throw ValidationException::withMessages([
                'company_id' => 'Selecciona una empresa antes de guardar el mensaje.',
            ]);
        }

        SavedMessage::create([
            ...$validated,
            'company_id' => $company->id,
            'parameter_format' => $parameterFormat,
            'parameters' => $this->normalizeParameters($parameters, $parameterFormat),
            'append_financial_summary' => true,
        ]);

        return redirect()->route('collections.messages.index', ['company_id' => $company->id])->with('success', 'Mensaje guardado.');
    }

    public function update(
        Request $request,
        SavedMessage $savedMessage,
        TemplateParameterMappingValidator $parameterValidator
    ) {
        $this->ensureMessageCompany($request, $savedMessage);
        if ($savedMessage->channel !== 'sms') {
            throw ValidationException::withMessages([
                'message' => 'Las plantillas de WhatsApp se administran y aprueban en Meta.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:4096'],
            'parameter_format' => ['nullable', Rule::in(['none', 'named', 'positional'])],
            'parameters' => ['nullable', 'array', 'max:10'],
            'parameters.*.name' => ['nullable', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'parameters.*.source' => ['required', Rule::in(TemplateParameterMappingValidator::SOURCES)],
            'parameters.*.value' => ['nullable', 'string', 'max:1024'],
            'append_financial_summary' => ['sometimes', 'boolean'],
        ]);
        $parameterFormat = $validated['parameter_format'] ?? 'none';
        $parameters = array_values($validated['parameters'] ?? []);
        $parameterValidator->validate($validated['body'], $parameterFormat, $parameters);

        $savedMessage->update([
            ...$validated,
            'parameter_format' => $parameterFormat,
            'parameters' => $this->normalizeParameters($parameters, $parameterFormat),
            'append_financial_summary' => true,
        ]);

        return redirect()->route('collections.messages.index', ['company_id' => $request->attributes->get('activeCompany')?->id])->with('success', 'Mensaje actualizado.');
    }

    public function destroy(Request $request, SavedMessage $savedMessage)
    {
        $this->ensureMessageCompany($request, $savedMessage);
        $savedMessage->delete();

        return redirect()->route('collections.messages.index', ['company_id' => $request->attributes->get('activeCompany')?->id])->with('success', 'Mensaje eliminado.');
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'balance_label' => ['required', 'string', 'max:100'],
            'discount_label' => ['required', 'string', 'max:100'],
            'settlement_label' => ['required', 'string', 'max:100'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
        ]);

        $company = $request->attributes->get('activeCompany');
        $submittedCompanyId = $validated['company_id'] ?? $company?->id;
        if (! $company || $company->id !== (int) $submittedCompanyId) {
            throw ValidationException::withMessages([
                'company_id' => 'Selecciona una empresa antes de guardar las etiquetas.',
            ]);
        }

        CollectionMessageSetting::query()->updateOrCreate(
            ['company_id' => $company->id],
            [
                'balance_label' => $validated['balance_label'],
                'discount_label' => $validated['discount_label'],
                'settlement_label' => $validated['settlement_label'],
            ]
        );

        return redirect()->route('collections.messages.index', ['company_id' => $company->id])->with('success', 'Etiquetas actualizadas.');
    }

    private function settingsFor(?int $companyId): CollectionMessageSetting
    {
        return ($companyId
            ? CollectionMessageSetting::query()->where('company_id', $companyId)->first()
            : null)
            ?? CollectionMessageSetting::query()->whereNull('company_id')->firstOrFail();
    }

    private function normalizeParameters(array $parameters, string $format): array
    {
        return array_map(fn (array $parameter) => [
            'name' => $format === 'named' ? ($parameter['name'] ?? null) : null,
            'source' => $parameter['source'],
            'value' => $parameter['source'] === 'fixed' ? trim($parameter['value']) : null,
        ], $parameters);
    }

    private function ensureMessageCompany(Request $request, SavedMessage $savedMessage): void
    {
        if (! $request->user()->isAdmin()
            && $savedMessage->company_id !== $request->attributes->get('activeCompany')?->id) {
            abort(404);
        }
    }
}
