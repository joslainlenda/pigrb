<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\Permission;
use App\Modules\Noyau\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma Role. */
class RoleResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly Role $role)
    {
        parent::__construct($role);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->role->code,
            'libelle' => $this->role->libelle,
            'module' => $this->role->module?->code,
            'description' => $this->role->description,
            'systeme' => $this->role->systeme,
            'permissions' => $this->role->permissions->map(fn (Permission $p) => $p->code)->sort()->values()->all(),
        ];
    }
}
