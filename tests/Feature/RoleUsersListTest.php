<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RoleUsersListTest extends TestCase
{
    use RefreshDatabase;

    public function test_roles_index_includes_the_users_assigned_to_each_role(): void
    {
        $branch = Branch::firstOrCreate(['name' => 'Matriz Test'], ['is_active' => true]);

        // Usuario de soporte (ID 1): no debe aparecer en el listado de usuarios por rol.
        $support = User::factory()->create(['id' => 1, 'branch_id' => $branch->id, 'name' => 'Soporte Dev']);
        $viewer = User::factory()->create(['branch_id' => $branch->id, 'name' => 'Usuario Consulta']);

        $managerRole = Role::create(['name' => 'Gerente Comercial', 'guard_name' => 'web']);
        Role::create(['name' => 'Almacenista', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $support->assignRole($managerRole);
        $firstManager = User::factory()->create(['branch_id' => $branch->id, 'name' => 'Gerente Uno']);
        $firstManager->assignRole($managerRole);
        $secondManager = User::factory()->create(['branch_id' => $branch->id, 'name' => 'Gerente Dos']);
        $secondManager->assignRole($managerRole);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($viewer)
            ->get(route('roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Setting/Role/Index')
                ->where('roles.0.name', 'Gerente Comercial')
                ->where('roles.0.users_count', 2)
                ->where('roles.0.users.0.name', 'Gerente Dos')
                ->where('roles.0.users.1.name', 'Gerente Uno')
                ->where('roles.0.users', fn ($users) => collect($users)->pluck('id')->doesntContain(1))
                ->has('roles.0.users.0.profile_photo_url')
                ->where('roles.1.name', 'Almacenista')
                ->where('roles.1.users_count', 0)
                ->has('roles.1.users', 0)
            );
    }
}
