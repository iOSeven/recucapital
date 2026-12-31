<?php

namespace App\Http\Controllers\SmartRoute;

use App\Http\Controllers\Controller;
use App\Http\Requests\SmartRoute\ConfirmLocationsImportRequest;
use App\Http\Requests\SmartRoute\PreviewLocationsImportRequest;
use App\Models\Company;
use App\Models\LocationImport;
use App\Models\User;
use App\Services\SmartRoute\LocationImportService;
use Illuminate\Http\Request;

class LocationImportController extends Controller
{
    public function index(Request $request, LocationImportService $locationImportService)
    {
        $company = $this->activeCompany($request);
        $locationImport = null;
        $preview = null;

        if ($request->filled('import_id')) {
            $locationImport = LocationImport::query()
                ->where('company_id', $company->id)
                ->findOrFail($request->integer('import_id'));
            if ($locationImport->status === 'previewed') {
                $preview = $locationImportService->previewStored($locationImport);
            }
        }

        return view('smart-route.locations.import', [
            'activeCompany' => $company,
            'locationImport' => $locationImport,
            'preview' => $preview,
            'imports' => LocationImport::query()
                ->where('company_id', $company->id)
                ->latest()
                ->paginate(10),
        ]);
    }

    public function preview(
        PreviewLocationsImportRequest $request,
        LocationImportService $locationImportService
    ) {
        $company = $this->activeCompany($request);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $locationImport = $locationImportService->createPreview(
            $request->file('file'),
            $company,
            $user
        );

        return redirect()
            ->route('smart-route.locations.import', [
                'company_id' => $company->id,
                'import_id' => $locationImport->id,
            ])
            ->with('success', 'Vista previa creada. Revisa filas, errores y duplicados antes de confirmar.');
    }

    public function confirm(
        ConfirmLocationsImportRequest $request,
        LocationImportService $locationImportService
    ) {
        $company = $this->activeCompany($request);
        $locationImport = LocationImport::query()
            ->where('company_id', $company->id)
            ->findOrFail($request->integer('import_id'));

        $locationImport = $locationImportService->confirm(
            $locationImport,
            $request->validated('selected_rows')
        );

        $message = $locationImport->status === 'queued'
            ? 'La importación quedó en cola y se procesará en segundo plano.'
            : "{$locationImport->imported_records} ubicaciones importadas correctamente.";

        return redirect()
            ->route('smart-route.locations.import', [
                'company_id' => $company->id,
                'import_id' => $locationImport->id,
            ])
            ->with('success', $message);
    }

    public function cancel(Request $request, LocationImportService $locationImportService, int $importId)
    {
        $company = $this->activeCompany($request);
        $locationImport = LocationImport::query()
            ->where('company_id', $company->id)
            ->findOrFail($importId);

        $locationImportService->cancel($locationImport);

        return redirect()
            ->route('smart-route.locations.import', ['company_id' => $company->id])
            ->with('success', 'La vista previa se canceló y su archivo temporal fue eliminado.');
    }

    public function template(Request $request, LocationImportService $locationImportService)
    {
        $this->activeCompany($request);

        return $locationImportService->downloadTemplate();
    }

    private function activeCompany(Request $request): Company
    {
        $company = $request->attributes->get('activeCompany');
        abort_unless($company instanceof Company, 403, 'Selecciona una empresa para administrar ubicaciones.');

        return $company;
    }
}
