<?php

namespace App\Modules\Noyau\Console;

use App\Modules\Noyau\Acces\GestionComptes;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Enums\TypeJeton;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Role;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Noyau\Support\Matricule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Amorçage : crée le premier compte (rôle ADMIN_GENERAL sur la DEAMB) et affiche son lien
 * d'activation. Refusé dès qu'un administrateur général est en fonction.
 */
class CreerCompteInitial extends Command
{
    protected $signature = 'noyau:compte-initial {matricule : Matricule de l\'agent (avec ou sans espaces)}';

    protected $description = 'Crée le premier compte administrateur général et affiche son lien d\'activation (24 h)';

    public function handle(GestionComptes $gestion, Journal $journal): int
    {
        $role = Role::query()->where('code', 'ADMIN_GENERAL')->first();
        $deamb = Structure::query()->whereNull('parent_id')->first();
        if ($role === null || $deamb === null) {
            $this->error('Rôles ou structures absents : lancez d\'abord php artisan db:seed.');

            return self::FAILURE;
        }

        if (AttributionRole::query()->where('role_id', $role->id)->nonTerminees(Dates::aujourdhui())->exists()) {
            $this->error('Un administrateur général existe déjà : passez par l\'application.');

            return self::FAILURE;
        }

        $matricule = Matricule::normaliser((string) $this->argument('matricule'));
        $agent = $matricule === null ? null : Agent::query()->where('matricule', $matricule)->first();
        if ($agent === null) {
            $this->error('Aucun agent avec ce matricule.');

            return self::FAILURE;
        }

        $compte = DB::transaction(function () use ($agent, $role, $deamb, $journal) {
            $compte = $agent->compte ?? CompteUtilisateur::query()->create([
                'uuid' => (string) Str::uuid(),
                'agent_id' => $agent->id,
                'identifiant' => Matricule::identifiant($agent->matricule, $agent->id),
                'statut' => StatutCompte::EnAttenteActivation,
            ]);

            AttributionRole::query()->create([
                'uuid' => (string) Str::uuid(),
                'compte_id' => $compte->id,
                'role_id' => $role->id,
                'structure_id' => $deamb->id,
                'inclut_sous_structures' => true,
                'date_debut' => Dates::aujourdhui(),
                'motif' => 'Compte initial créé en ligne de commande',
            ]);
            $journal->enregistrer('noyau.compte.initial', 'compte', $compte->uuid, null,
                ['identifiant' => $compte->identifiant, 'role' => 'ADMIN_GENERAL']);

            return $compte;
        });

        $lien = $gestion->envoyerLien($compte, $compte->mot_de_passe === null ? TypeJeton::Activation : TypeJeton::Reinitialisation);

        $this->info("Compte {$compte->identifiant} ({$agent->nomComplet()}) : administrateur général.");
        $this->line("Lien d'activation, valable 24 heures : {$lien}");

        return self::SUCCESS;
    }
}
