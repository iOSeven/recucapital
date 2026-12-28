<?php

namespace App\Http\Controllers;

use App\Models\CollectionMessageSetting;
use App\Models\SavedMessage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SavedMessageController extends Controller
{
    public function index()
    {
        return view('collections.messages.index', [
            'messages' => SavedMessage::query()->orderBy('channel')->orderBy('name')->get(),
            'settings' => CollectionMessageSetting::query()->firstOrFail(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'channel' => ['required', Rule::in(['sms', 'whatsapp'])],
            'body' => ['required', 'string', 'max:4096'],
            'append_financial_summary' => ['sometimes', 'boolean'],
        ]);

        if ($validated['channel'] === 'whatsapp' && $request->boolean('append_financial_summary')) {
            return back()->withInput()->withErrors([
                'append_financial_summary' => 'Los datos financieros de cobranza solo se pueden adjuntar a plantillas SMS.',
            ]);
        }

        SavedMessage::create([
            ...$validated,
            'append_financial_summary' => $validated['channel'] === 'sms',
        ]);

        return redirect()->route('collections.messages.index')->with('success', 'Mensaje guardado.');
    }

    public function update(Request $request, SavedMessage $savedMessage)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:4096'],
            'append_financial_summary' => ['sometimes', 'boolean'],
        ]);

        $savedMessage->update([
            ...$validated,
            'append_financial_summary' => $savedMessage->channel === 'sms',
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
