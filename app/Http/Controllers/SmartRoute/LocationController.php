<?php

namespace App\Http\Controllers\SmartRoute;

use App\Http\Controllers\Controller;
use App\Http\Requests\SmartRoute\BulkUpdateLocationPriorityRequest;
use App\Http\Requests\SmartRoute\SaveLocationRequest;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;
use App\Services\SmartRoute\LocationDeduplicationKey;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LocationController extends Controller
{
    public function index(Request $request): View
    {
        $company = $this->activeCompany($request);
        $editingLocationId = $request->session()->getOldInput('record_id');
        $editingLocation = $editingLocationId
            ? $company->locations()->find($editingLocationId)
            : null;

        return view('smart-route.locations.index', [
            'activeCompany' => $company,
            'canManage' => $this->canManage($request, $company),
            'editingLocation' => $editingLocation,
            'locationsCount' => $company->locations()->count(),
            'activeCount' => $company->locations()->where('status', 'active')->count(),
            'inactiveCount' => $company->locations()->where('status', 'inactive')->count(),
            'imports' => $company->locationImports()->latest()->get(['id', 'filename']),
            'importsCount' => $company->locationImports()->count(),
        ]);
    }

    public function table(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'draw' => ['nullable', 'integer', 'min:0'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:1', 'max:100'],
            'search' => ['nullable', 'array'],
            'search.value' => ['nullable', 'string', 'max:100'],
            'order' => ['nullable', 'array', 'max:1'],
            'order.0.column' => ['nullable', 'integer', 'min:0', 'max:9'],
            'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'priority' => ['nullable', Rule::in(['alta', 'media', 'baja'])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'import_id' => ['nullable', 'integer'],
        ]);
        $company = $this->activeCompany($request);
        $canManage = $this->canManage($request, $company);
        $query = $company->locations()->with('import');
        $recordsTotal = (clone $query)->count();

        if (filled($validated['priority'] ?? null)) {
            $query->where('priority', $validated['priority']);
        }
        if (filled($validated['status'] ?? null)) {
            $query->where('status', $validated['status']);
        }
        if (filled($validated['import_id'] ?? null)) {
            if ((int) $validated['import_id'] === 0) {
                $query->whereNull('import_id');
            } else {
                $query->where('import_id', $validated['import_id']);
            }
        }

        $term = trim($validated['search']['value'] ?? '');
        if ($term !== '') {
            $query->where(function ($locations) use ($term): void {
                $locations->where('name', 'like', "%{$term}%")
                    ->orWhere('address', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('observations', 'like', "%{$term}%")
                    ->orWhereHas('import', fn ($imports) => $imports->where('filename', 'like', "%{$term}%"));
            });
        }

        $recordsFiltered = (clone $query)->count();
        $columnOffset = $canManage ? 1 : 0;
        $orderColumns = [
            $columnOffset => 'name',
            $columnOffset + 1 => 'phone',
            $columnOffset + 2 => 'address',
            $columnOffset + 3 => 'latitude',
            $columnOffset + 4 => 'priority',
            $columnOffset + 5 => 'status',
            $columnOffset + 6 => 'import_id',
            $columnOffset + 7 => 'updated_at',
        ];
        $orderIndex = $validated['order'][0]['column'] ?? 8;
        $query->orderBy(
            $orderColumns[$orderIndex] ?? 'updated_at',
            $validated['order'][0]['dir'] ?? 'desc'
        )->orderBy('id');

        $locations = $query
            ->skip($validated['start'] ?? 0)
            ->take($validated['length'] ?? 10)
            ->get();

        return response()->json([
            'draw' => (int) ($validated['draw'] ?? 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $locations->map(fn (Location $location) => [
                'id' => $location->id,
                'name' => $location->name,
                'phone' => $location->phone ?: '—',
                'address' => $location->address ?: '—',
                'coordinates' => number_format((float) $location->latitude, 5, '.', '').', '
                    .number_format((float) $location->longitude, 5, '.', ''),
                'priority' => match ($location->priority) {
                    'alta' => 'Alta',
                    'baja' => 'Baja',
                    default => 'Media',
                },
                'status' => $location->status === 'active' ? 'Activa' : 'Inactiva',
                'import' => $location->import?->filename ?? 'Registro manual',
                'updated_at' => $location->updated_at->format('d/m/Y H:i'),
                'crm_record' => $canManage ? [
                    'values' => [
                        'id' => $location->id,
                        'record_id' => $location->id,
                        'name' => $location->name,
                        'latitude' => $location->latitude,
                        'longitude' => $location->longitude,
                        'address' => $location->address,
                        'phone' => $location->phone,
                        'priority' => $location->priority,
                        'observations' => $location->observations,
                        'status' => $location->status,
                    ],
                    'updateUrl' => route('smart-route.locations.update', $location),
                    'deleteUrl' => route('smart-route.locations.destroy', $location),
                ] : null,
            ]),
        ]);
    }

    public function store(SaveLocationRequest $request, LocationDeduplicationKey $deduplicationKey)
    {
        $company = $this->activeCompany($request);
        $attributes = $request->validated();
        $attributes['status'] = 'active';
        $attributes['company_id'] = $company->id;
        $attributes['user_id'] = $request->user()->id;
        $attributes['import_id'] = null;
        $attributes['deduplication_key'] = $deduplicationKey->make(
            $attributes['phone'] ?? null,
            $attributes['latitude'],
            $attributes['longitude']
        );
        $this->ensureUniqueKey($company, $attributes['deduplication_key']);

        $company->locations()->create($attributes);

        return redirect()
            ->route('smart-route.locations.index')
            ->with('success', 'La ubicación se agregó al directorio.');
    }

    public function update(
        SaveLocationRequest $request,
        Location $location,
        LocationDeduplicationKey $deduplicationKey
    ) {
        $company = $this->activeCompany($request);
        abort_unless((int) $location->company_id === (int) $company->id, 404);

        $attributes = $request->validated();
        $attributes['deduplication_key'] = $deduplicationKey->make(
            $attributes['phone'] ?? null,
            $attributes['latitude'],
            $attributes['longitude']
        );
        $this->ensureUniqueKey($company, $attributes['deduplication_key'], $location->id);
        $location->update($attributes);

        return redirect()
            ->route('smart-route.locations.index')
            ->with('success', 'Los cambios de la ubicación se guardaron.');
    }

    public function destroy(Request $request, Location $location)
    {
        $company = $this->activeCompany($request);
        abort_unless((int) $location->company_id === (int) $company->id, 404);

        $location->update(['status' => 'inactive']);

        return redirect()
            ->route('smart-route.locations.index')
            ->with('success', 'La ubicación se desactivó. Su historial de rutas se conservó.');
    }

    public function bulkPriority(
        BulkUpdateLocationPriorityRequest $request
    ) {
        $company = $this->activeCompany($request);
        $validated = $request->validated();

        DB::transaction(function () use ($company, $validated): void {
            $locations = $company->locations()
                ->whereIn('id', $validated['location_ids'])
                ->lockForUpdate()
                ->get();
            if ($locations->count() !== count($validated['location_ids'])) {
                throw ValidationException::withMessages([
                    'location_ids' => 'Una o más ubicaciones seleccionadas ya no están disponibles.',
                ]);
            }

            $company->locations()
                ->whereIn('id', $validated['location_ids'])
                ->update(['priority' => $validated['priority'], 'updated_at' => now()]);
        });

        return redirect()
            ->route('smart-route.locations.index')
            ->with('success', count($validated['location_ids']).' ubicaciones actualizadas.');
    }

    private function ensureUniqueKey(Company $company, string $key, ?int $exceptId = null): void
    {
        $query = $company->locations()->where('deduplication_key', $key);
        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages([
                'deduplication_key' => 'Ya existe una ubicación con ese teléfono o esas coordenadas en la empresa.',
            ]);
        }
    }

    private function canManage(Request $request, Company $company): bool
    {
        return $request->user() instanceof User
            && ($request->user()->isAdmin() || $company->usersCanManageModule('smart-route'));
    }

    private function activeCompany(Request $request): Company
    {
        $company = $request->attributes->get('activeCompany');
        abort_unless($company instanceof Company, 403, 'Selecciona una empresa para administrar ubicaciones.');

        return $company;
    }
}
