<?php

namespace App\Modules\Noyau\Database\Seeders;

use App\Modules\Noyau\Acces\Catalogue;
use App\Modules\Noyau\Models\Module;
use App\Modules\Noyau\Models\Permission;
use App\Modules\Noyau\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Modules, 16 permissions et 8 rôles système du noyau, d'après Acces\Catalogue. Idempotent.
 */
class AccesSeeder extends Seeder
{
    public function run(): void
    {
        $modules = [];
        foreach (Catalogue::MODULES as $code => $libelle) {
            $modules[$code] = Module::query()->updateOrCreate(['code' => $code], ['libelle' => $libelle])->id;
        }

        $permissions = [];
        foreach (Catalogue::PERMISSIONS as $code => [$libelle, $sensible, $limitee]) {
            $permissions[$code] = Permission::query()->updateOrCreate(['code' => $code], [
                'module_id' => $modules['NOYAU'],
                'libelle' => $libelle,
                'sensible' => $sensible,
                'limitee_au_perimetre' => $limitee,
            ])->id;
        }

        foreach (Catalogue::ROLES as $code => [$libelle, $description]) {
            $role = Role::query()->updateOrCreate(['code' => $code], [
                'libelle' => $libelle,
                'description' => $description,
                'module_id' => $modules['NOYAU'],
                'systeme' => true,
            ]);
            $role->permissions()->sync(array_map(fn (string $p) => $permissions[$p], Catalogue::permissionsDuRole($code)));
        }
    }
}
