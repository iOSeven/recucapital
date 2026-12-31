<?php

namespace Tests\Feature\SmartRoute;

use App\Models\Location;
use App\Models\Module;
use App\Models\Route as SmartRoute;
use App\Models\RouteLocation;
use App\Models\User;
use App\Services\SmartRoute\LocationDeduplicationKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_location_crud_normalizes_duplicates_and_deactivation_preserves_route_history(): void
    {
        $company = $this->makeCompany();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('smart-route.locations.index', ['company_id' => $company->id]))
            ->assertOk()
            ->assertSee('Directorio de ubicaciones');

        $this->post(route('smart-route.locations.store', ['company_id' => $company->id]), [
            'name' => 'Sucursal Centro',
            'latitude' => '18.895',
            'longitude' => '-96.935',
            'phone' => '521 551 234 5678',
            'priority' => 'media',
            'status' => 'inactive',
        ])->assertRedirect();

        $location = Location::query()->where('company_id', $company->id)->firstOrFail();
        $this->assertSame('+5215512345678', $location->phone);
        $this->assertSame('active', $location->status);

        $this->from(route('smart-route.locations.index', ['company_id' => $company->id]))
            ->post(route('smart-route.locations.store', ['company_id' => $company->id]), [
                'name' => 'Sucursal duplicada',
                'latitude' => '19.000',
                'longitude' => '-96.000',
                'phone' => '+5215512345678',
                'priority' => 'baja',
            ])
            ->assertSessionHasErrors('deduplication_key');
        $this->assertDatabaseCount('locations', 1);

        $this->put(route('smart-route.locations.update', [
            'location' => $location,
            'company_id' => $company->id,
        ]), [
            'name' => 'Sucursal Centro Actualizada',
            'latitude' => '18.896',
            'longitude' => '-96.936',
            'phone' => '',
            'priority' => 'alta',
            'status' => 'active',
            'address' => 'Centro',
        ])->assertRedirect();

        $location->refresh();
        $route = SmartRoute::create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'name' => 'Ruta de prueba',
            'origin_latitude' => 18.89,
            'origin_longitude' => -96.93,
        ]);
        RouteLocation::create([
            'route_id' => $route->id,
            'location_id' => $location->id,
            'visit_order' => 1,
        ]);

        $this->delete(route('smart-route.locations.destroy', [
            'location' => $location,
            'company_id' => $company->id,
        ]))->assertRedirect();

        $this->assertDatabaseHas('locations', [
            'id' => $location->id,
            'status' => 'inactive',
            'name' => 'Sucursal Centro Actualizada',
        ]);
        $this->assertDatabaseHas('route_locations', [
            'route_id' => $route->id,
            'location_id' => $location->id,
        ]);
    }

    public function test_location_directory_filters_are_scoped_to_the_active_company(): void
    {
        $company = $this->makeCompany();
        $otherCompany = $this->makeCompany();
        $admin = $this->makeAdmin();
        $key = app(LocationDeduplicationKey::class);

        foreach ([
            [$company, 'Alta activa', 'alta', 'active', 18.8],
            [$company, 'Baja inactiva', 'baja', 'inactive', 18.9],
            [$otherCompany, 'Otra empresa', 'alta', 'active', 19.0],
        ] as [$owner, $name, $priority, $status, $latitude]) {
            Location::create([
                'company_id' => $owner->id,
                'name' => $name,
                'latitude' => $latitude,
                'longitude' => -96.9,
                'priority' => $priority,
                'status' => $status,
                'deduplication_key' => $key->make(null, $latitude, -96.9),
            ]);
        }

        $response = $this->actingAs($admin)->getJson(route('smart-route.locations.table', [
            'company_id' => $company->id,
            'priority' => 'alta',
            'status' => 'active',
        ]))->assertOk();

        $response->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.name', 'Alta activa');
    }

    public function test_manual_location_duplicates_use_rounded_coordinates_and_bulk_updates_reject_foreign_ids(): void
    {
        $company = $this->makeCompany();
        $otherCompany = $this->makeCompany();
        $admin = $this->makeAdmin();
        $deduplicationKey = app(LocationDeduplicationKey::class);
        $location = Location::create([
            'company_id' => $company->id,
            'name' => 'Punto existente',
            'latitude' => 18.896,
            'longitude' => -96.936,
            'priority' => 'media',
            'deduplication_key' => $deduplicationKey->make(null, 18.896, -96.936),
        ]);
        $foreignLocation = Location::create([
            'company_id' => $otherCompany->id,
            'name' => 'Punto ajeno',
            'latitude' => 19.1,
            'longitude' => -96.1,
            'priority' => 'media',
            'deduplication_key' => $deduplicationKey->make(null, 19.1, -96.1),
        ]);

        $this->actingAs($admin)
            ->from(route('smart-route.locations.index', ['company_id' => $company->id]))
            ->post(route('smart-route.locations.store', ['company_id' => $company->id]), [
                'name' => 'Punto con coordenadas repetidas',
                'latitude' => '18.896001',
                'longitude' => '-96.936001',
                'priority' => 'media',
            ])
            ->assertSessionHasErrors('deduplication_key');
        $this->assertDatabaseCount('locations', 2);

        $this->from(route('smart-route.locations.index', ['company_id' => $company->id]))
            ->post(route('smart-route.locations.bulk-priority', ['company_id' => $company->id]), [
                'location_ids' => [$location->id, $foreignLocation->id],
                'priority' => 'alta',
            ])
            ->assertSessionHasErrors('location_ids');
        $this->assertDatabaseHas('locations', [
            'id' => $location->id,
            'priority' => 'media',
        ]);
        $this->assertDatabaseHas('locations', [
            'id' => $foreignLocation->id,
            'priority' => 'media',
        ]);
    }

    public function test_normal_user_needs_module_access_to_view_and_manage_locations(): void
    {
        $company = $this->makeCompany();
        $module = Module::query()->where('slug', 'smart-route')->firstOrFail();
        $user = User::factory()->create();
        $user->companies()->attach($company->id);
        $user->modules()->attach($module->id, ['enabled' => true]);

        $this->actingAs($user)
            ->get(route('smart-route.locations.index', ['company_id' => $company->id]))
            ->assertForbidden();

        $company->modules()->attach($module->id, [
            'enabled' => true,
            'normal_users_can_manage' => false,
        ]);
        $location = Location::create([
            'company_id' => $company->id,
            'name' => 'Solo lectura',
            'latitude' => 18.8,
            'longitude' => -96.9,
            'priority' => 'media',
            'deduplication_key' => app(LocationDeduplicationKey::class)->make(null, 18.8, -96.9),
        ]);

        $this->get(route('smart-route.locations.index', ['company_id' => $company->id]))
            ->assertOk()
            ->assertDontSee('Nueva ubicación');
        $this->getJson(route('smart-route.locations.table', ['company_id' => $company->id]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $location->id)
            ->assertJsonPath('data.0.crm_record', null);
        $this->post(route('smart-route.locations.store', ['company_id' => $company->id]), [
            'name' => 'No autorizada',
            'latitude' => '18.7',
            'longitude' => '-96.8',
            'priority' => 'media',
        ])->assertForbidden();

        $company->modules()->updateExistingPivot($module->id, ['normal_users_can_manage' => true]);
        $this->post(route('smart-route.locations.store', ['company_id' => $company->id]), [
            'name' => 'Autorizada',
            'latitude' => '18.7',
            'longitude' => '-96.8',
            'priority' => 'media',
        ])->assertRedirect();
        $this->assertDatabaseHas('locations', [
            'company_id' => $company->id,
            'name' => 'Autorizada',
        ]);
    }
}
