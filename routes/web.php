<?php

use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\ModuleAccessController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PersonnelController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SavedMessageController;
use App\Http\Controllers\SmartRoute\LocationController;
use App\Http\Controllers\SmartRoute\LocationImportController;
use App\Http\Controllers\SmsMessageController;
use App\Http\Controllers\TwilioWebhookController;
use App\Http\Controllers\WhatsAppContactController;
use App\Http\Controllers\WhatsAppMessageController;
use App\Http\Controllers\WhatsAppTemplateController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index']);

Route::prefix('webhooks/twilio')->name('webhooks.twilio.')->group(function () {
    Route::post('/inbound', [TwilioWebhookController::class, 'inbound'])->name('inbound');
    Route::post('/status', [TwilioWebhookController::class, 'status'])->name('status');
});
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'statuses'])->name('webhooks.whatsapp.statuses');

Route::middleware(['auth', 'verified'])->group(function () {});

Route::middleware('auth')->group(function () {
    // Profile routes
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
        Route::resource('companies', CompanyController::class)->except('show');
        Route::resource('users', UserController::class)->except('show');
        Route::get('/modules', [ModuleAccessController::class, 'index'])->name('modules.index');
        Route::put('/modules/{company}', [ModuleAccessController::class, 'update'])->name('modules.update');
    });

    Route::middleware('company.context')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->middleware('verified')
            ->name('dashboard');
        Route::get('/dashboard/company/{company}', [PersonnelController::class, 'index'])
            ->middleware('module:portfolio')
            ->name('personnel.index');
        Route::get('/dashboard/company/{company}/export', [PersonnelController::class, 'export'])
            ->middleware('module:portfolio')
            ->name('personnel.export');
        Route::post('/dashboard/personnel/sync', [PersonnelController::class, 'sync'])
            ->middleware(['module:portfolio', 'module.manage:portfolio'])
            ->name('personnel.sync');

        Route::middleware('module:whatsapp')->group(function () {
            Route::get('/whatsapp/contacts', [WhatsAppContactController::class, 'index'])->name('whatsapp.contacts.index');
            Route::get('/whatsapp/contact-table', [WhatsAppMessageController::class, 'tableContacts'])->name('whatsapp.contacts.table');
            Route::get('/whatsapp/contacts/manage-table', [WhatsAppContactController::class, 'tableForManagement'])->name('whatsapp.contacts.manage-table');
            Route::get('/whatsapp/contacts/create', [WhatsAppContactController::class, 'create'])->middleware('module.manage:whatsapp')->name('whatsapp.contacts.create');
            Route::post('/whatsapp/contacts', [WhatsAppContactController::class, 'store'])->middleware('module.manage:whatsapp')->name('whatsapp.contacts.store');
            Route::get('/whatsapp/contacts/template', [WhatsAppContactController::class, 'template'])->middleware('module.manage:whatsapp')->name('whatsapp.contacts.template');
            Route::post('/whatsapp/contacts/import', [WhatsAppContactController::class, 'import'])->middleware(['module.manage:whatsapp', 'throttle:10,1'])->name('whatsapp.contacts.import');
            Route::get('/whatsapp/contacts/{contact}/edit', [WhatsAppContactController::class, 'edit'])->middleware('module.manage:whatsapp')->name('whatsapp.contacts.edit');
            Route::put('/whatsapp/contacts/{contact}', [WhatsAppContactController::class, 'update'])->middleware('module.manage:whatsapp')->name('whatsapp.contacts.update');
            Route::delete('/whatsapp/contacts/{contact}', [WhatsAppContactController::class, 'destroy'])->middleware('module.manage:whatsapp')->name('whatsapp.contacts.destroy');
            Route::get('/whatsapp/plantillas', [WhatsAppTemplateController::class, 'index'])->middleware('module.manage:whatsapp')->name('whatsapp.templates.index');
            Route::post('/whatsapp/plantillas', [WhatsAppTemplateController::class, 'store'])->middleware('module.manage:whatsapp')->name('whatsapp.templates.store');
            Route::put('/whatsapp/plantillas/{whatsAppTemplate}', [WhatsAppTemplateController::class, 'update'])->middleware('module.manage:whatsapp')->name('whatsapp.templates.update');
            Route::delete('/whatsapp/plantillas/{whatsAppTemplate}', [WhatsAppTemplateController::class, 'destroy'])->middleware('module.manage:whatsapp')->name('whatsapp.templates.destroy');
            Route::get('/whatsapp/messages', [WhatsAppMessageController::class, 'create'])->name('whatsapp.messages.create');
            Route::post('/whatsapp/messages/reset-cooldown', [WhatsAppMessageController::class, 'resetCooldown'])->name('whatsapp.messages.reset-cooldown');
            Route::post('/whatsapp/messages', [WhatsAppMessageController::class, 'store'])->middleware('throttle:10,1')->name('whatsapp.messages.store');
        });

        Route::prefix('cobranza-inteligente')->name('collections.')->middleware('module:sms')->group(function () {
            Route::get('/mensajes', [SavedMessageController::class, 'index'])->middleware('module.manage:sms')->name('messages.index');
            Route::post('/mensajes', [SavedMessageController::class, 'store'])->middleware('module.manage:sms')->name('messages.store');
            Route::put('/mensajes/{savedMessage}', [SavedMessageController::class, 'update'])->middleware('module.manage:sms')->name('messages.update');
            Route::delete('/mensajes/{savedMessage}', [SavedMessageController::class, 'destroy'])->middleware('module.manage:sms')->name('messages.destroy');
            Route::put('/configuracion', [SavedMessageController::class, 'updateSettings'])->middleware('module.manage:sms')->name('messages.settings');
            Route::get('/sms', [SmsMessageController::class, 'create'])->name('sms.create');
            Route::get('/sms/contactos', [SmsMessageController::class, 'tableContacts'])->name('sms.contacts');
            Route::post('/sms/reset-cooldown', [SmsMessageController::class, 'resetCooldown'])->name('sms.reset-cooldown');
            Route::post('/sms', [SmsMessageController::class, 'store'])->middleware('throttle:10,1')->name('sms.store');
        });

        Route::prefix('smart-route')->name('smart-route.')->middleware('module:smart-route')->group(function () {
            Route::get('/locations', [LocationController::class, 'index'])->name('locations.index');
            Route::get('/locations/table', [LocationController::class, 'table'])->name('locations.table');

            Route::middleware('module.manage:smart-route')->group(function () {
                Route::post('/locations', [LocationController::class, 'store'])->name('locations.store');
                Route::put('/locations/{location}', [LocationController::class, 'update'])->name('locations.update');
                Route::delete('/locations/{location}', [LocationController::class, 'destroy'])->name('locations.destroy');
                Route::post('/locations/bulk-priority', [LocationController::class, 'bulkPriority'])
                    ->name('locations.bulk-priority');
                Route::get('/locations/import', [LocationImportController::class, 'index'])->name('locations.import');
                Route::get('/locations/template', [LocationImportController::class, 'template'])->name('locations.template');
                Route::post('/locations/import/preview', [LocationImportController::class, 'preview'])
                    ->middleware('throttle:10,1')
                    ->name('locations.import.preview');
                Route::post('/locations/import/confirm', [LocationImportController::class, 'confirm'])
                    ->middleware('throttle:10,1')
                    ->name('locations.import.confirm');
                Route::delete('/locations/import/{importId}', [LocationImportController::class, 'cancel'])
                    ->whereNumber('importId')
                    ->name('locations.import.cancel');
            });
        });
    });
});

require __DIR__.'/auth.php';
