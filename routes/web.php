<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PersonnelController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SavedMessageController;
use App\Http\Controllers\SmsMessageController;
use App\Http\Controllers\TwilioWebhookController;
use App\Http\Controllers\WhatsAppContactController;
use App\Http\Controllers\WhatsAppMessageController;
use App\Http\Controllers\WhatsAppTemplateController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index']);

Route::prefix('webhooks/twilio')->name('webhooks.twilio.')->group(function () {
    Route::post('/inbound', [TwilioWebhookController::class, 'inbound'])->name('inbound');
    Route::post('/status', [TwilioWebhookController::class, 'status'])->name('status');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Dashboard route
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

});

Route::middleware('auth')->group(function () {
    // Profile routes
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Personnel routes
    Route::get('/dashboard/company/{company}', [PersonnelController::class, 'index'])
        ->name('personnel.index');
    // Route::post('/dashboard/company/{company}/sync', [PersonnelController::class, 'sync'])
    //  ->name('personnel.sync');
    Route::get('/dashboard/company/{company}/export', [PersonnelController::class, 'export'])
        ->name('personnel.export');

    // Provicional
    Route::post('/dashboard/personnel/sync', [PersonnelController::class, 'sync'])
        ->name('personnel.sync');

    Route::get('/whatsapp/contacts/template', [WhatsAppContactController::class, 'template'])
        ->name('whatsapp.contacts.template');
    Route::post('/whatsapp/contacts/import', [WhatsAppContactController::class, 'import'])
        ->middleware('throttle:10,1')
        ->name('whatsapp.contacts.import');
    Route::resource('whatsapp/contacts', WhatsAppContactController::class)
        ->except('show')
        ->names('whatsapp.contacts');
    Route::get('/whatsapp/plantillas', [WhatsAppTemplateController::class, 'index'])
        ->name('whatsapp.templates.index');
    Route::post('/whatsapp/plantillas', [WhatsAppTemplateController::class, 'store'])
        ->name('whatsapp.templates.store');
    Route::put('/whatsapp/plantillas/{whatsAppTemplate}', [WhatsAppTemplateController::class, 'update'])
        ->name('whatsapp.templates.update');
    Route::delete('/whatsapp/plantillas/{whatsAppTemplate}', [WhatsAppTemplateController::class, 'destroy'])
        ->name('whatsapp.templates.destroy');
    Route::get('/whatsapp/messages', [WhatsAppMessageController::class, 'create'])
        ->name('whatsapp.messages.create');
    Route::get('/whatsapp/contact-table', [WhatsAppMessageController::class, 'tableContacts'])
        ->name('whatsapp.contacts.table');
    Route::post('/whatsapp/messages/reset-cooldown', [WhatsAppMessageController::class, 'resetCooldown'])
        ->name('whatsapp.messages.reset-cooldown');
    Route::post('/whatsapp/messages', [WhatsAppMessageController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('whatsapp.messages.store');

    Route::prefix('cobranza-inteligente')->name('collections.')->group(function () {
        Route::get('/mensajes', [SavedMessageController::class, 'index'])->name('messages.index');
        Route::post('/mensajes', [SavedMessageController::class, 'store'])->name('messages.store');
        Route::put('/mensajes/{savedMessage}', [SavedMessageController::class, 'update'])->name('messages.update');
        Route::delete('/mensajes/{savedMessage}', [SavedMessageController::class, 'destroy'])->name('messages.destroy');
        Route::put('/configuracion', [SavedMessageController::class, 'updateSettings'])->name('messages.settings');
        Route::get('/sms', [SmsMessageController::class, 'create'])->name('sms.create');
        Route::get('/sms/contactos', [SmsMessageController::class, 'tableContacts'])->name('sms.contacts');
        Route::post('/sms/reset-cooldown', [SmsMessageController::class, 'resetCooldown'])->name('sms.reset-cooldown');
        Route::post('/sms', [SmsMessageController::class, 'store'])->middleware('throttle:10,1')->name('sms.store');
    });
});

require __DIR__.'/auth.php';
