<?php

namespace App\Modules\Noyau\Acces;

use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Permission;
use App\Modules\Noyau\Models\Role;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Support\Dates;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Attribution des rôles et séparation des fonctions :
 * - personne ne s'attribue un rôle à soi-même ;
 * - on n'attribue que sur une structure couverte par son propre périmètre « noyau.role.attribuer » ;
 * - un rôle donnant une permission d'administration que l'on n'a pas soi-même ne peut pas être attribué ;
 * - le rôle Auditeur ne se cumule pas avec un rôle de gestion ;
 * - pas deux fois le même rôle sur le même périmètre pour des périodes qui se chevauchent.
 */
final class Attributions
{
    /** Permissions qu'on ne peut transmettre que si on les détient soi-même. */
    public const PERMISSIONS_ADMINISTRATION = [
        'noyau.role.attribuer',
        'noyau.role.definir',
        'noyau.compte.gerer',
        'noyau.parametre.gerer',
        'noyau.structure.gerer',
        'noyau.referentiel.gerer',
        'noyau.audit.consulter',
    ];

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
    ) {}

    /**
     * @param  array{role_code: string, perimetre_uuid: string, inclut_sous_structures?: bool, date_debut: string, date_fin?: string|null, motif?: string|null}  $saisie
     */
    public function attribuer(CompteUtilisateur $auteur, CompteUtilisateur $cible, array $saisie): AttributionRole
    {
        if ($auteur->id === $cible->id) {
            throw new AuthorizationException('Personne ne peut s\'attribuer un rôle à soi-même.');
        }

        if ($cible->statut === StatutCompte::Revoque) {
            throw ValidationException::withMessages(['compte' => 'Ce compte est révoqué.']);
        }

        $role = Role::query()->where('code', $saisie['role_code'])->where('actif', true)->with('permissions')->first();
        if ($role === null) {
            throw ValidationException::withMessages(['role_code' => 'Rôle inconnu ou inactif.']);
        }

        $structure = Structure::query()->where('uuid', $saisie['perimetre_uuid'])->first();
        if ($structure === null || ! $structure->estActive()) {
            throw ValidationException::withMessages(['perimetre_uuid' => 'Structure inconnue ou fermée.']);
        }

        if (! $this->autorisation->couvre($auteur, 'noyau.role.attribuer', $structure->id)) {
            throw new AuthorizationException('Ce périmètre est hors du vôtre.');
        }

        $manquantes = array_diff($role->permissions->map(fn (Permission $p) => $p->code)->all(), array_keys($this->autorisation->permissions($auteur)));
        if (array_intersect($manquantes, self::PERMISSIONS_ADMINISTRATION) !== []) {
            throw new AuthorizationException('Ce rôle donne des permissions d\'administration que vous ne détenez pas.');
        }

        $debut = $saisie['date_debut'];
        $fin = $saisie['date_fin'] ?? null;
        if ($debut < Dates::aujourdhui()) {
            throw ValidationException::withMessages(['date_debut' => 'La date de début ne peut pas être passée.']);
        }

        $chevauchantes = AttributionRole::query()
            ->where('compte_id', $cible->id)
            ->where(fn (Builder $q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $debut))
            ->when($fin !== null, fn (Builder $q) => $q->where('date_debut', '<=', $fin))
            ->with('role')
            ->get();

        foreach ($chevauchantes as $existante) {
            if ($existante->role_id === $role->id && $existante->structure_id === $structure->id) {
                throw ValidationException::withMessages(['role_code' => 'Ce rôle est déjà attribué sur ce périmètre pour cette période.']);
            }
            if (($existante->role->code === Role::AUDITEUR) !== ($role->code === Role::AUDITEUR)) {
                throw ValidationException::withMessages(['role_code' => 'Le rôle Auditeur ne se cumule pas avec un rôle de gestion.']);
            }
        }

        $attribution = AttributionRole::query()->create([
            'uuid' => (string) Str::uuid(),
            'compte_id' => $cible->id,
            'role_id' => $role->id,
            'structure_id' => $structure->id,
            'inclut_sous_structures' => $saisie['inclut_sous_structures'] ?? true,
            'date_debut' => $debut,
            'date_fin' => $fin,
            'motif' => $saisie['motif'] ?? null,
            'attribue_par' => $auteur->id,
        ]);

        $this->journal->enregistrer('noyau.attribution.creer', 'attribution', $attribution->uuid, null, [
            'compte' => $cible->uuid,
            'role' => $role->code,
            'perimetre' => $structure->code,
            'inclut_sous_structures' => $attribution->inclut_sous_structures,
            'date_debut' => $debut,
            'date_fin' => $fin,
            'motif' => $attribution->motif,
        ]);
        $this->autorisation->oublier();

        return $attribution;
    }

    public function terminer(AttributionRole $attribution, string $dateFin, ?string $motif): void
    {
        $avant = $attribution->date_fin?->toDateString();
        $attribution->update(['date_fin' => $dateFin, 'motif_fin' => $motif]);

        $this->journal->enregistrer('noyau.attribution.fin', 'attribution', $attribution->uuid,
            ['date_fin' => $avant], ['date_fin' => $dateFin, 'motif' => $motif]);
        $this->autorisation->oublier();
    }
}
