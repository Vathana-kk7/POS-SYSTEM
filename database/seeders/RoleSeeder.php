<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissionGroups = [
            'Dashboard' => ['view'],
            'Products' => ['view', 'create', 'update', 'delete'],
            'Categories' => ['view', 'create', 'update', 'delete'],
            'Sales' => ['view', 'create'],
            'Customers' => ['view', 'create', 'update', 'delete'],
            'Users' => ['view', 'create', 'update', 'delete'],
            'Roles' => ['view', 'create', 'update', 'delete', 'assign_permissions'],
            'Purchases' => ['view', 'create', 'update', 'delete'],
            'Inventory' => ['view', 'update'],
        ];

        $permissions = collect();
        foreach ($permissionGroups as $module => $actions) {
            foreach ($actions as $action) {
                $slug = strtolower($module).'.'.$action;
                $permissions->push(Permission::updateOrCreate(
                    ['slug' => $slug],
                    [
                        'name' => ucfirst(str_replace('_', ' ', $action)).' '.$module,
                        'module' => $module,
                    ]
                ));
            }
        }

        $roleDefinitions = [
            'Admin' => ['department' => 'Administration', 'permissions' => $permissions->pluck('id')],
            'Manager' => ['department' => 'Management', 'permissions' => $permissions->reject(fn ($permission) => str_starts_with($permission->slug, 'roles.delete'))->pluck('id')],
            'Staff' => ['department' => 'Operations', 'permissions' => $permissions->whereIn('slug', ['dashboard.view', 'sales.view', 'sales.create', 'customers.view'])->pluck('id')],
            'Cashier' => ['department' => 'Sales', 'permissions' => $permissions->whereIn('slug', ['dashboard.view', 'sales.view', 'sales.create', 'customers.view'])->pluck('id')],
            'Sales Rep' => ['department' => 'Sales', 'permissions' => $permissions->whereIn('slug', ['dashboard.view', 'sales.view', 'sales.create', 'customers.view', 'customers.create', 'customers.update'])->pluck('id')],
            'Purchaser' => ['department' => 'Purchasing', 'permissions' => $permissions->filter(fn ($permission) => str_starts_with($permission->slug, 'purchases.') || $permission->slug === 'dashboard.view')->pluck('id')],
            'Inventory' => ['department' => 'Inventory', 'permissions' => $permissions->filter(fn ($permission) => str_starts_with($permission->slug, 'inventory.') || str_starts_with($permission->slug, 'products.') || in_array($permission->slug, ['dashboard.view', 'categories.view'], true))->pluck('id')],
        ];

        foreach ($roleDefinitions as $name => $definition) {
            $role = Role::updateOrCreate(
                ['name' => $name],
                [
                    'slug' => Str::slug($name),
                    'department' => $definition['department'],
                    'is_active' => true,
                ]
            );
            $role->permissions()->syncWithoutDetaching($definition['permissions']);
        }
    }
}
