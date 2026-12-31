<?php

namespace Tests\Feature\SmartRoute;

use App\Models\LocationImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LocationImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_reports_row_column_errors_and_imports_only_selected_valid_rows(): void
    {
        Storage::fake('local');
        $company = $this->makeCompany();
        $csv = UploadedFile::fake()->createWithContent(
            'ubicaciones.csv',
            "nombre,latitud,longitud,direccion,telefono,prioridad,observaciones\n".
            "Punto Uno,18.895,-96.935,Centro,+5215512345678,alta,Primera visita\n".
            "Punto Inválido,91,-96.940,Norte,,media,Fuera de rango\n".
            "Duplicado,18.900,-96.940,Sur,+5215512345678,baja,Teléfono repetido\n"
        );

        $previewResponse = $this->actingAs($this->makeAdmin())
            ->post(route('smart-route.locations.import.preview', ['company_id' => $company->id]), [
                'file' => $csv,
            ])
            ->assertRedirect();

        $locationImport = LocationImport::query()->firstOrFail();
        $this->assertSame('previewed', $locationImport->status);
        $this->assertSame(3, $locationImport->total_records);
        $this->assertSame(1, $locationImport->valid_records);
        $this->assertSame(1, $locationImport->invalid_records);
        $this->assertSame(1, $locationImport->duplicate_records);

        $this->get($previewResponse->headers->get('Location'))
            ->assertOk()
            ->assertSee('Errores por fila y columna')
            ->assertSee('Este registro está duplicado en el archivo.')
            ->assertSee('Punto Uno');

        $this->post(route('smart-route.locations.import.confirm', ['company_id' => $company->id]), [
            'import_id' => $locationImport->id,
            'selected_rows' => [2],
        ])->assertRedirect();

        $this->assertDatabaseHas('locations', [
            'company_id' => $company->id,
            'import_id' => $locationImport->id,
            'name' => 'Punto Uno',
            'priority' => 'alta',
        ]);
        $this->assertDatabaseMissing('locations', [
            'company_id' => $company->id,
            'name' => 'Punto Inválido',
        ]);
        $this->assertDatabaseHas('location_imports', [
            'id' => $locationImport->id,
            'status' => 'completed',
            'imported_records' => 1,
        ]);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_preview_rejects_missing_required_headers_without_creating_an_import(): void
    {
        Storage::fake('local');
        $company = $this->makeCompany();
        $csv = UploadedFile::fake()->createWithContent(
            'ubicaciones.csv',
            "nombre,latitud,lon\nPunto,18.895,-96.935\n"
        );

        $this->actingAs($this->makeAdmin())
            ->from(route('smart-route.locations.import', ['company_id' => $company->id]))
            ->post(route('smart-route.locations.import.preview', ['company_id' => $company->id]), [
                'file' => $csv,
            ])
            ->assertRedirect(route('smart-route.locations.import', ['company_id' => $company->id]))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('location_imports', 0);
    }

    public function test_import_preview_is_scoped_to_the_active_company_and_can_be_cancelled(): void
    {
        Storage::fake('local');
        $firstCompany = $this->makeCompany();
        $secondCompany = $this->makeCompany();
        $csv = UploadedFile::fake()->createWithContent(
            'ubicaciones.csv',
            "nombre,latitud,longitud\nPunto,18.895,-96.935\n"
        );
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('smart-route.locations.import.preview', ['company_id' => $firstCompany->id]), [
                'file' => $csv,
            ])
            ->assertRedirect();
        $locationImport = LocationImport::query()->firstOrFail();

        $this->get(route('smart-route.locations.import', [
            'company_id' => $secondCompany->id,
            'import_id' => $locationImport->id,
        ]))->assertNotFound();

        $path = $locationImport->storage_path;
        $this->delete(route('smart-route.locations.import.cancel', [
            'company_id' => $firstCompany->id,
            'importId' => $locationImport->id,
        ]))->assertRedirect();

        $this->assertDatabaseHas('location_imports', [
            'id' => $locationImport->id,
            'status' => 'cancelled',
            'storage_path' => null,
        ]);
        $this->assertFalse(Storage::disk('local')->exists($path));
    }
}
