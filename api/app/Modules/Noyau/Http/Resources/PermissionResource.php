<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\Permission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma Permission. */
class PermissionResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly Permission $permission)
    {
        parent::__construct($permission);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->permission->code,
            'module' => $this->permission->module->code,
            'libelle' => $this->permission->libelle,
            'sensible' => $this->permission->sensible,
            'limitee_au_perimetre' => $this->permission->limitee_au_perimetre,
        ];
    }
}
