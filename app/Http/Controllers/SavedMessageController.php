<?php

namespace App\Http\Controllers;

use App\Models\CollectionMessageSetting;
use App\Models\SavedMessage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SavedMessageController extends Controller
{
    public function index()
    {
        return view('collections.messages.index', [
            'messages' => SavedMessage::query()->orderBy('channel')->orderBy('name')->get(),
            'settings' => CollectionMessageSetting::query()->firstOrFail(),
            'whatsAppTemplateName' => config('services.whatsapp.template_name'),
            'whatsAppTemplateLanguage' => config('services.whatsapp.template_language'),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'channel' => ['required', Rule::in(['sms'])],
            'body' => ['required', 'string', 'max:4096'],
            'append_financial_summary' => ['sometimes', 'boolean'],
        ]);

        SavedMessage::create([
            ...$validated,
            'append_financial_summary' => true,
        ]);

        return redirect()->route('collections.messages.index')->with('success', 'Mensaje guardado.');
    }

    public function update(Request $request, SavedMessage $savedMessage)
    {
        if ($savedMessage->channel !== 'sms') {
            throw ValidationException::withMessages([
                'message' => 'Las plantillas de WhatsApp se administran y aprueban en Meta.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:4096'],
            'append_financial_summary' => ['sometimes', 'boolean'],
        ]);

        $savedMessage->update([
            ...$validated,
            'append_financial_summary' => true,
        ]);

        return redirect()->route('collections.messages.index')->with('success', 'Mensaje actualizado.');
    }

    public function destroy(SavedMessage $savedMessage)
    {
        $savedMessage->delete();

        return redirect()->route('collections.messages.index')->with('success', 'Mensaje eliminado.');
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'balance_label' => ['required', 'string', 'max:100'],
            'discount_label' => ['required', 'string', 'max:100'],
            'settlement_label' => ['required', 'string', 'max:100'],
        ]);

        CollectionMessageSetting::query()->firstOrFail()->update($validated);

        return redirect()->route('collections.messages.index')->with('success', 'Etiquetas actualizadas.');
    }
}
