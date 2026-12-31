<?php

namespace App\Services\SmartRoute;

use App\Exports\SmartRoute\LocationsTemplateExport;
use App\Imports\SmartRoute\LocationRowsImport;
use App\Jobs\SmartRoute\ProcessLocationsImport;
use App\Models\Company;
use App\Models\Location;
use App\Models\LocationImport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class LocationImportService
{
    private const MAX_ROWS = 5000;

    private const QUEUE_THRESHOLD = 1000;

    private const REQUIRED_HEADERS = ['nombre', 'latitud', 'longitud'];

    public function __construct(private LocationDeduplicationKey $deduplicationKey) {}

    public function createPreview(UploadedFile $file, Company $company, User $user): LocationImport
    {
        $analysis = $this->analyze($this->readUploadedFile($file), $company->id);
        $filePath = $file->getRealPath();
        $fileHash = is_string($filePath) ? hash_file('sha256', $filePath) : false;
        if (! is_string($fileHash)) {
            throw ValidationException::withMessages(['file' => 'No fue posible leer el archivo seleccionado.']);
        }

        $storagePath = $file->store("smart-route/imports/{$company->id}", 'local');
        if (! is_string($storagePath)) {
            throw new \RuntimeException('No fue posible almacenar temporalmente el archivo de importación.');
        }

        try {
            return DB::transaction(fn () => LocationImport::create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'filename' => Str::limit(basename($file->getClientOriginalName()), 255, ''),
                'storage_path' => $storagePath,
                'file_hash' => $fileHash,
                'total_records' => $analysis['total_records'],
                'valid_records' => $analysis['valid_records'],
                'invalid_records' => $analysis['invalid_records'],
                'duplicate_records' => $analysis['duplicate_records'],
                'error_report' => $analysis['errors'],
                'status' => 'previewed',
            ]));
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storagePath);

            throw $exception;
        }
    }

    public function previewStored(LocationImport $locationImport): array
    {
        if (blank($locationImport->storage_path)
            || ! Storage::disk('local')->exists($locationImport->storage_path)) {
            throw ValidationException::withMessages([
                'file' => 'El archivo temporal ya no está disponible. Vuelve a cargarlo para crear una nueva vista previa.',
            ]);
        }

        $absolutePath = Storage::disk('local')->path($locationImport->storage_path);
        $currentHash = hash_file('sha256', $absolutePath);
        if (! is_string($currentHash)
            || ! is_string($locationImport->file_hash)
            || ! hash_equals($locationImport->file_hash, $currentHash)) {
            throw ValidationException::withMessages([
                'file' => 'El archivo temporal cambió o no pudo verificarse. Crea una nueva vista previa.',
            ]);
        }

        return $this->analyze($this->readStoredFile($locationImport), $locationImport->company_id);
    }

    public function confirm(LocationImport $locationImport, array $selectedRows): LocationImport
    {
        if ($locationImport->status !== 'previewed') {
            throw ValidationException::withMessages([
                'import_id' => 'Esta importación ya no está disponible para confirmar.',
            ]);
        }

        $analysis = $this->previewStored($locationImport);
        $selectedRows = array_values(array_unique(array_map('intval', $selectedRows)));
        $eligibleRows = array_fill_keys(array_keys($analysis['records']), true);
        foreach ($selectedRows as $rowNumber) {
            if (! isset($eligibleRows[$rowNumber])) {
                throw ValidationException::withMessages([
                    'selected_rows' => 'La selección contiene filas inválidas o duplicadas. Actualiza la vista previa.',
                ]);
            }
        }

        if (count($selectedRows) >= self::QUEUE_THRESHOLD) {
            DB::transaction(function () use ($locationImport, $selectedRows): void {
                $lockedImport = LocationImport::query()->lockForUpdate()->findOrFail($locationImport->id);
                if ($lockedImport->status !== 'previewed') {
                    throw ValidationException::withMessages([
                        'import_id' => 'Esta importación ya no está disponible para confirmar.',
                    ]);
                }

                $lockedImport->update([
                    'status' => 'queued',
                    'selected_rows' => $selectedRows,
                ]);
                ProcessLocationsImport::dispatch($lockedImport->id)->afterCommit();
            });

            return $locationImport->fresh();
        }

        $this->persistSelectedRows($locationImport, $analysis['candidates'], $selectedRows, 'previewed');
        $this->deleteSourceFile($locationImport->fresh());

        return $locationImport->fresh();
    }

    public function processQueuedImport(int $importId): void
    {
        $locationImport = LocationImport::query()->findOrFail($importId);
        if ($locationImport->status !== 'queued') {
            return;
        }

        $locationImport->update(['status' => 'processing']);
        $analysis = $this->previewStored($locationImport);
        $selectedRows = $locationImport->selected_rows ?? [];

        $this->persistSelectedRows($locationImport, $analysis['candidates'], $selectedRows, 'processing');
        $this->deleteSourceFile($locationImport->fresh());
    }

    public function cancel(LocationImport $locationImport): void
    {
        if ($locationImport->status !== 'previewed') {
            throw ValidationException::withMessages([
                'import_id' => 'Solo puedes cancelar una importación antes de confirmarla.',
            ]);
        }

        $locationImport->update(['status' => 'cancelled']);
        $this->deleteSourceFile($locationImport->fresh());
    }

    public function downloadTemplate()
    {
        return Excel::download(new LocationsTemplateExport, 'plantilla-ubicaciones-smart-route.xlsx', ExcelWriter::XLSX);
    }

    private function readUploadedFile(UploadedFile $file): array
    {
        $import = new LocationRowsImport;
        Excel::import($import, $file);

        return $import->rows;
    }

    private function readStoredFile(LocationImport $locationImport): array
    {
        $import = new LocationRowsImport;
        Excel::import($import, $locationImport->storage_path, 'local');

        return $import->rows;
    }

    private function analyze(array $rows, int $companyId): array
    {
        if ($rows === []) {
            throw ValidationException::withMessages([
                'file' => 'El archivo debe incluir encabezados y al menos una fila de datos.',
            ]);
        }

        $firstRow = reset($rows);
        $missingHeaders = array_diff(self::REQUIRED_HEADERS, array_keys($firstRow));
        if ($missingHeaders !== []) {
            throw ValidationException::withMessages([
                'file' => 'Faltan encabezados obligatorios: '.implode(', ', $missingHeaders).'.',
            ]);
        }

        $rows = array_filter($rows, fn (array $row) => collect($row)->contains(fn ($value) => ! blank($value)));
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([
                'file' => 'El archivo no puede contener más de '.self::MAX_ROWS.' registros.',
            ]);
        }

        $previewRows = [];
        $candidates = [];
        $seenInFile = [];
        $errors = [];
        $invalidRecords = 0;

        foreach ($rows as $rowNumber => $row) {
            $attributes = $this->normalizeRow($row);
            $validator = validator($attributes, [
                'name' => ['required', 'string', 'max:255'],
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                'address' => ['nullable', 'string', 'max:2000'],
                'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+[1-9]\d{7,14}$/'],
                'priority' => ['required', 'string', 'in:alta,media,baja'],
                'observations' => ['nullable', 'string', 'max:5000'],
            ], [
                'name.required' => 'El nombre es obligatorio.',
                'latitude.numeric' => 'La latitud debe ser numérica.',
                'latitude.between' => 'La latitud debe estar entre -90 y 90.',
                'longitude.numeric' => 'La longitud debe ser numérica.',
                'longitude.between' => 'La longitud debe estar entre -180 y 180.',
                'phone.regex' => 'El teléfono debe usar formato internacional, por ejemplo +5215512345678.',
                'priority.in' => 'La prioridad debe ser alta, media o baja.',
            ]);

            $rowErrors = [];
            foreach ($validator->errors()->messages() as $column => $messages) {
                foreach ($messages as $message) {
                    $rowErrors[] = ['row' => $rowNumber, 'column' => $column, 'message' => $message];
                }
            }

            if ($validator->fails()) {
                $invalidRecords++;
                $errors = [...$errors, ...$rowErrors];
                $previewRows[$rowNumber] = [
                    ...$attributes,
                    'row_number' => $rowNumber,
                    'errors' => $rowErrors,
                    'duplicate' => false,
                ];

                continue;
            }

            $attributes['latitude'] = number_format((float) $attributes['latitude'], 7, '.', '');
            $attributes['longitude'] = number_format((float) $attributes['longitude'], 7, '.', '');
            $attributes['deduplication_key'] = $this->deduplicationKey->make(
                $attributes['phone'],
                $attributes['latitude'],
                $attributes['longitude']
            );

            if (isset($seenInFile[$attributes['deduplication_key']])) {
                $duplicateError = [
                    'row' => $rowNumber,
                    'column' => 'registro',
                    'message' => 'Este registro está duplicado en el archivo.',
                ];
                $errors[] = $duplicateError;
                $previewRows[$rowNumber] = [
                    ...$attributes,
                    'row_number' => $rowNumber,
                    'errors' => [$duplicateError],
                    'duplicate' => true,
                    'duplicate_reason' => 'Duplicado dentro del archivo',
                ];

                continue;
            }

            $seenInFile[$attributes['deduplication_key']] = true;
            $candidates[$rowNumber] = $attributes;
            $previewRows[$rowNumber] = [
                ...$attributes,
                'row_number' => $rowNumber,
                'errors' => [],
                'duplicate' => false,
                'duplicate_reason' => null,
            ];
        }

        $existingKeys = Location::query()
            ->where('company_id', $companyId)
            ->whereIn('deduplication_key', array_column($candidates, 'deduplication_key'))
            ->pluck('deduplication_key')
            ->all();
        $existingKeys = array_fill_keys($existingKeys, true);
        $records = [];

        foreach ($candidates as $rowNumber => $attributes) {
            if (isset($existingKeys[$attributes['deduplication_key']])) {
                $duplicateError = [
                    'row' => $rowNumber,
                    'column' => 'registro',
                    'message' => 'Ya existe una ubicación con ese teléfono o coordenadas en esta empresa.',
                ];
                $errors[] = $duplicateError;
                $previewRows[$rowNumber]['duplicate'] = true;
                $previewRows[$rowNumber]['duplicate_reason'] = 'Ya existe en esta empresa';
                $previewRows[$rowNumber]['errors'] = [$duplicateError];

                continue;
            }

            $records[$rowNumber] = $attributes;
        }

        $duplicateRecords = count(array_filter($previewRows, fn (array $row) => $row['duplicate']));

        return [
            'rows' => $previewRows,
            'candidates' => $candidates,
            'records' => $records,
            'errors' => $errors,
            'total_records' => count($rows),
            'valid_records' => count($records),
            'invalid_records' => $invalidRecords,
            'duplicate_records' => $duplicateRecords,
        ];
    }

    private function normalizeRow(array $row): array
    {
        $phone = $this->nullableScalar($row['telefono'] ?? null);
        $phone = $this->deduplicationKey->normalizePhone($phone);

        $priority = Str::lower($this->nullableScalar($row['prioridad'] ?? null) ?? 'media');

        return [
            'name' => $this->nullableScalar($row['nombre'] ?? null),
            'latitude' => $this->nullableScalar($row['latitud'] ?? null),
            'longitude' => $this->nullableScalar($row['longitud'] ?? null),
            'address' => $this->nullableScalar($row['direccion'] ?? null),
            'phone' => $phone,
            'priority' => $priority,
            'observations' => $this->nullableScalar($row['observaciones'] ?? null),
        ];
    }

    private function nullableScalar(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== ''
            ? trim((string) $value)
            : null;
    }

    private function persistSelectedRows(
        LocationImport $locationImport,
        array $candidates,
        array $selectedRows,
        string $expectedStatus
    ): void {
        $selected = [];
        foreach ($selectedRows as $rowNumber) {
            if (! isset($candidates[$rowNumber])) {
                throw ValidationException::withMessages([
                    'selected_rows' => 'Una fila seleccionada ya no es válida. Crea una nueva vista previa.',
                ]);
            }
            $selected[$rowNumber] = $candidates[$rowNumber];
        }

        DB::transaction(function () use ($locationImport, $selected, $selectedRows, $expectedStatus): void {
            $lockedImport = LocationImport::query()->lockForUpdate()->findOrFail($locationImport->id);
            if ($lockedImport->status !== $expectedStatus) {
                throw ValidationException::withMessages([
                    'import_id' => 'La importación ya fue procesada o cambió de estado.',
                ]);
            }

            $keys = array_column($selected, 'deduplication_key');
            $existingKeys = Location::query()
                ->where('company_id', $lockedImport->company_id)
                ->whereIn('deduplication_key', $keys)
                ->pluck('deduplication_key')
                ->all();
            $existingKeys = array_fill_keys($existingKeys, true);
            $seen = [];
            $insertRows = [];
            $newDuplicates = [];
            $now = now();

            foreach ($selected as $rowNumber => $attributes) {
                $key = $attributes['deduplication_key'];
                if (isset($existingKeys[$key]) || isset($seen[$key])) {
                    $newDuplicates[] = [
                        'row' => $rowNumber,
                        'column' => 'registro',
                        'message' => 'El registro se duplicó antes de confirmar la importación.',
                    ];

                    continue;
                }

                $seen[$key] = true;
                $insertRows[] = [
                    ...$attributes,
                    'company_id' => $lockedImport->company_id,
                    'import_id' => $lockedImport->id,
                    'user_id' => $lockedImport->user_id,
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($insertRows, 500) as $chunk) {
                DB::table('locations')->insert($chunk);
            }

            $lockedImport->update([
                'status' => 'completed',
                'imported_records' => count($insertRows),
                'duplicate_records' => $lockedImport->duplicate_records + count($newDuplicates),
                'error_report' => [...($lockedImport->error_report ?? []), ...$newDuplicates],
                'selected_rows' => $selectedRows,
            ]);
        });
    }

    private function deleteSourceFile(LocationImport $locationImport): void
    {
        if (blank($locationImport->storage_path)) {
            return;
        }

        if (Storage::disk('local')->delete($locationImport->storage_path)) {
            $locationImport->update(['storage_path' => null]);

            return;
        }

        Log::warning('No se pudo eliminar el archivo temporal de una importación Smart Route.', [
            'location_import_id' => $locationImport->id,
        ]);
    }
}
