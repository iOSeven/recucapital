<?php

namespace Tests\Feature\SmartRoute;

use App\Models\Location;
use App\Models\LocationImport;
use App\Models\Route;
use App\Models\RouteLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmartRouteDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_smart_route_module_and_company_scoped_relationships_are_available(): void
    {
        $company = $this->makeCompany();
        $otherCompany = $this->makeCompany();
        $user = $this->makeAdmin();

        $import = LocationImport::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'filename' => 'locations.csv',
            'status' => 'previewed',
        ]);
        $location = Location::create([
            'company_id' => $company->id,
            'import_id' => $import->id,
            'user_id' => $user->id,
            'name' => 'Sucursal Centro',
            'latitude' => 18.895,
            'longitude' => -96.935,
            'priority' => 'alta',
            'deduplication_key' => hash('sha256', 'phone:+5215512345678'),
        ]);
        $route = Route::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'name' => 'Ruta Centro',
            'origin_latitude' => 18.89,
            'origin_longitude' => -96.93,
        ]);
        RouteLocation::create([
            'route_id' => $route->id,
            'location_id' => $location->id,
            'visit_order' => 1,
        ]);

        $this->assertDatabaseHas('modules', [
            'slug' => 'smart-route',
            'name' => 'Smart Route AI',
        ]);
        $this->assertTrue($import->locations->contains($location));
        $this->assertTrue($route->locations->contains($location));
        $this->assertTrue($location->routes->contains($route));
        $this->assertTrue($company->locations->contains($location));
        $this->assertFalse($otherCompany->locations->contains($location));
    }

    public function test_company_with_smart_route_import_history_cannot_be_deleted(): void
    {
        $company = $this->makeCompany();
        LocationImport::create([
            'company_id' => $company->id,
            'filename' => 'locations.csv',
            'status' => 'completed',
        ]);

        $this->actingAs($this->makeAdmin())
            ->delete(route('admin.companies.destroy', $company))
            ->assertSessionHasErrors('company');

        $this->assertDatabaseHas('companies', ['id' => $company->id]);
    }
}
