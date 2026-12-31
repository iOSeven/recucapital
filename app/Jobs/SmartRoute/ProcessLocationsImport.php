<?php

namespace App\Jobs\SmartRoute;

use App\Models\LocationImport;
use App\Services\SmartRoute\LocationImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessLocationsImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $locationImportId) {}

    public function handle(LocationImportService $locationImportService): void
    {
        $locationImportService->processQueuedImport($this->locationImportId);
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception !== null) {
            report($exception);
        }

        $locationImport = LocationImport::query()
            ->whereKey($this->locationImportId)
            ->whereIn('status', ['queued', 'processing'])
            ->first();

        if (! $locationImport) {
            return;
        }

        $locationImport->update([
            'status' => 'failed',
            'error_report' => [
                ...($locationImport->error_report ?? []),
                [
                    'row' => null,
                    'column' => 'archivo',
                    'message' => 'No fue posible completar la importación. Revisa el archivo o contacta al administrador.',
                ],
            ],
        ]);
    }
}
