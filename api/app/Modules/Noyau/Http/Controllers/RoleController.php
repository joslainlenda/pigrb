<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Http\Resources\PermissionResource;
use App\Modules\Noyau\Http\Resources\RoleResource;
use App\Modules\Noyau\Models\Permission;
use App\Modules\Noyau\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $roles = Role::query()->with(['module', 'permissions'])->orderBy('id')->get();

        return response()->json(RoleResource::collection($roles)->resolve($request));
    }

    public function permissions(Request $request): JsonResponse
    {
        $permissions = Permission::query()->with('module')->orderBy('id')->get();

        return response()->json(PermissionResource::collection($permissions)->resolve($request));
    }
}
