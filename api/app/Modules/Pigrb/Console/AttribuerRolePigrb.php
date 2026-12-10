<?php

namespace App\Modules\Pigrb\Console;

use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Role;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Noyau\Support\Matricule;
use App\Modules\Pigrb\Acces\CataloguePigrb;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Amorçage du module PIGRB : attribue un rôle PIGRB à un compte en ligne de commande, puisque
 * personne ne peut s'attribuer un rôle dans l'application. Seuls les rôles PIGRB sont acceptés,
 * la règle « Auditeur non cumulable » s'applique, et l'opération est inscrite au journal d'audit.
 * En production, la commande n'est admise que tant qu'aucun rôle PIGRB n'est attribué : ensuite,
 * les attributions passent par l'écran des comptes.
 */
class AttribuerRolePigrb extends Command
{
    protected $signature = 'pigrb:role
        {compte : Matricule ou identifiant du compte (avec ou sans espaces)}
        {role : Code du rôle PIGRB (PIGRB_LECTEUR, PIGRB_SAISIE, PIGRB_ANALYSTE, PIGRB_SUPERVISEUR, PIGRB_ADMIN)}
        {--structure=DEAMB : Code de la structure du périmètre, sous-structures comprises}';

    protected $description = 'Amorçage : attribue un rôle PIGRB à un compte (journalisé)';

    public function handle(Journal $journal): int
    {
        $code = strtoupper((string) $this->argument('role'));
        if (! array_key_exists($code, CataloguePigrb::ROLES)) {
            $this->error('Rôle inconnu. Rôles PIGRB : '.implode(', ', array_keys(CataloguePigrb::ROLES)).'.');

            return self::FAILURE;
        }
        $role = Role::query()->where('code', $code)->where('actif', true)->first();
        if ($role === null) {
            $this->error('Rôle absent de la base : lancez d\'abord php artisan db:seed.');

            return self::FAILURE;
        }

        $pigrb = Role::query()->whereIn('code', array_keys(CataloguePigrb::ROLES))->pluck('id');
        $aujourdhui = Dates::aujourdhui();
        if (app()->isProduction()
            && AttributionRole::query()->whereIn('role_id', $pigrb)->nonTerminees($aujourdhui)->exists()) {
            $this->error('Des rôles PIGRB sont déjà attribués : passez par l\'écran des comptes.');

            return self::FAILURE;
        }

        $compte = $this->compte((string) $this->argument('compte'));
        if ($compte === null) {
            $this->error('Aucun compte avec ce matricule ou cet identifiant.');

            return self::FAILURE;
        }
        if ($compte->statut === StatutCompte::Revoque) {
            $this->error('Ce compte est révoqué.');

            return self::FAILURE;
        }

        $structure = Structure::query()->where('code', strtoupper((string) $this->option('structure')))->first();
        if ($structure === null || ! $structure->estActive()) {
            $this->error('Structure inconnue ou fermée.');

            return self::FAILURE;
        }

        $existantes = AttributionRole::query()->where('compte_id', $compte->id)->nonTerminees($aujourdhui)->with('role')->get();
        foreach ($existantes as $existante) {
            if ($existante->role_id === $role->id && $existante->structure_id === $structure->id) {
                $this->error('Ce rôle est déjà attribué à ce compte sur ce périmètre.');

                return self::FAILURE;
            }
            if ($existante->role->code === Role::AUDITEUR) {
                $this->error('Le rôle Auditeur ne se cumule pas avec un rôle de gestion.');

                return self::FAILURE;
            }
        }

        DB::transaction(function () use ($compte, $role, $structure, $aujourdhui, $journal): void {
            $attribution = AttributionRole::query()->create([
                'uuid' => (string) Str::uuid(),
                'compte_id' => $compte->id,
                'role_id' => $role->id,
                'structure_id' => $structure->id,
                'inclut_sous_structures' => true,
                'date_debut' => $aujourdhui,
                'motif' => 'Amorçage du module PIGRB en ligne de commande',
            ]);
            $journal->enregistrer('pigrb.role.amorcage', 'attribution_role', $attribution->uuid, null, [
                'compte' => $compte->identifiant,
                'role' => $role->code,
                'perimetre' => $structure->code,
            ]);
        });

        $this->info("Rôle {$role->code} attribué au compte {$compte->identifiant} sur {$structure->code}.");
        $this->line('Reconnectez-vous (ou rechargez la page) pour voir le module dans le menu.');

        return self::SUCCESS;
    }

    private function compte(string $saisie): ?CompteUtilisateur
    {
        $identifiant = Matricule::normaliserIdentifiant($saisie);
        $compte = CompteUtilisateur::query()->where('identifiant', $identifiant)->first();
        if ($compte !== null) {
            return $compte;
        }
        $matricule = Matricule::normaliser($saisie);

        return $matricule === null ? null
            : CompteUtilisateur::query()->whereHas('agent', fn ($q) => $q->where('matricule', $matricule))->first();
    }
}
