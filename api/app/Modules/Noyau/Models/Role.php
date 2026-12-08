<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property int|null $module_id
 * @property string|null $description
 * @property bool $systeme
 * @property bool $actif
 * @property-read Module|null $module
 * @property-read Collection<int, Permission> $permissions
 */
class Role extends Model
{
    use AvecColonnesAudit;

    public const AUDITEUR = 'AUDITEUR';

    protected $table = 'noyau.role';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'systeme' => 'boolean',
        'actif' => 'boolean',
    ];

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    /** @return BelongsToMany<Permission, $this> */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'noyau.role_permission', 'role_id', 'permission_id');
    }
}
