<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Attributions;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Acces\GestionComptes;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Enums\TypeJeton;
use App\Modules\Noyau\Http\Resources\CompteResource;
use App\Modules\Noyau\Http\Resources\ConnexionResource;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Connexion;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Noyau\Support\Matricule;
use App\Modules\Noyau\Support\Pagination;
use App\Support\Probleme;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CompteController extends Controller
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Attributions $attributions,
        private readonly GestionComptes $gestion,
        private readonly Journal $journal,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'statut' => ['sometimes', Rule::enum(StatutCompte::class)],
            'q' => ['sometimes', 'string', 'max:100'],
            'role' => ['sometimes', 'string', 'max:30'],
            'en_ligne' => ['sometimes', 'boolean'],
        ]);

        $requete = $this->dansPerimetre($request, 'noyau.compte.consulter')
            ->with(['agent.affectationEnCours.structure', 'agent.compte'])
            ->orderBy('identifiant');

        if (isset($filtres['statut'])) {
            $requete->where('statut', $filtres['statut']);
        }
        if (isset($filtres['q'])) {
            $q = $request->string('q')->trim()->toString();
            $requete->where(fn (Builder $r) => $r
                ->where('identifiant', 'like', Matricule::normaliserIdentifiant($q).'%')
                ->orWhereHas('agent', fn (Builder $a) => $a->whereRaw("concat_ws(' ', nom, postnom, prenom) ILIKE ?", ["%{$q}%"])));
        }
        // Utilisateurs connectés : activité récente, la plus récente d'abord.
        if ($request->boolean('en_ligne')) {
            $requete->where('statut', StatutCompte::Actif->value)
                ->where('derniere_activite_le', '>', now()->subMinutes(CompteUtilisateur::minutesConnexion()))
                ->reorder()->orderByDesc('derniere_activite_le')->orderBy('identifiant');
        }
        if (isset($filtres['role'])) {
            $requete->whereHas('attributions', fn (Builder $a) => $a
                ->enVigueur(Dates::aujourdhui())
                ->whereHas('role', fn (Builder $r) => $r->where('code', $filtres['role'])));
        }

        return Pagination::reponse($request, $requete, CompteResource::class);
    }

    /** POST /comptes : crée le compte d'un agent ACTIF et envoie le lien d'activation (24 h). */
    public function store(Request $request): JsonResponse
    {
        /** @var CompteUtilisateur $moi */
        $moi = $request->user();
        $donnees = $request->validate([
            'agent_uuid' => ['required', 'uuid'],
            'attributions' => ['sometimes', 'array', 'max:10'],
            ...self::reglesAttribution('attributions.*.'),
            'motif_exception' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $agent = Agent::query()
            ->where('uuid', $donnees['agent_uuid'])
            ->dansStructures($this->autorisation->perimetre($moi, 'noyau.compte.gerer'))
            ->firstOrFail();

        if ($agent->statut !== StatutAgent::Actif) {
            return Probleme::reponse(409, 'agent-non-actif', 'Conflit avec l\'état actuel', 'L\'agent n\'est pas ACTIF.');
        }
        if ($agent->compte()->exists()) {
            return Probleme::reponse(409, 'compte-existant', 'Conflit avec l\'état actuel', 'L\'agent a déjà un compte.');
        }
        // Sans adresse électronique, le lien n'est remis qu'en code QR (12/12/2026).

        /** @var list<array{role_code: string, perimetre_uuid: string, inclut_sous_structures?: bool, date_debut: string, date_fin?: string|null, motif?: string|null}> $attributions */
        $attributions = $donnees['attributions'] ?? [];

        $compte = DB::transaction(function () use ($agent, $moi, $attributions) {
            $compte = CompteUtilisateur::query()->create([
                'uuid' => (string) Str::uuid(),
                'agent_id' => $agent->id,
                'identifiant' => Matricule::identifiant($agent->matricule, $agent->id),
                'statut' => StatutCompte::EnAttenteActivation,
            ]);
            $this->journal->enregistrer('noyau.compte.creer', 'compte', $compte->uuid, null, [
                'identifiant' => $compte->identifiant,
                'agent' => $agent->uuid,
                'statut' => $compte->statut->value,
            ]);

            foreach ($attributions as $saisie) {
                $this->attributions->attribuer($moi, $compte, $saisie);
            }

            return $compte;
        });

        $lien = $this->gestion->emettre($compte, TypeJeton::Activation);

        return response()->json([
            ...(new CompteResource($compte))->resolve($request),
            'lien_activation' => $this->remettre($compte, $lien),
        ], 201);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $compte = $this->dansPerimetre($request, 'noyau.compte.consulter')->where('uuid', $uuid)->firstOrFail();

        return response()->json((new CompteResource($compte))->resolve($request));
    }

    /** POST /comptes/{uuid}/actions : activer, desactiver, reinitialiser ou revoquer (jamais son propre compte). */
    public function action(Request $request, string $uuid): JsonResponse
    {
        /** @var CompteUtilisateur $moi */
        $moi = $request->user();
        $request->validate([
            'action' => ['required', Rule::in(['activer', 'desactiver', 'reinitialiser', 'revoquer'])],
            'motif' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $action = $request->string('action')->toString();
        $motif = $request->string('motif')->toString();

        $compte = $this->dansPerimetre($request, 'noyau.compte.gerer')->where('uuid', $uuid)->firstOrFail();
        if ($compte->id === $moi->id) {
            throw new AuthorizationException('Aucune action n\'est permise sur son propre compte.');
        }

        $avant = $compte->statut;
        $nouveau = match ($action) {
            'activer' => $avant === StatutCompte::Desactive
                ? ($compte->mot_de_passe === null ? StatutCompte::EnAttenteActivation : StatutCompte::Actif) : null,
            'desactiver' => in_array($avant, [StatutCompte::Actif, StatutCompte::EnAttenteActivation], true) ? StatutCompte::Desactive : null,
            'reinitialiser' => in_array($avant, [StatutCompte::Actif, StatutCompte::EnAttenteActivation], true) ? $avant : null,
            'revoquer' => $avant !== StatutCompte::Revoque ? StatutCompte::Revoque : null,
            default => null,
        };

        if ($nouveau === null) {
            return Probleme::reponse(409, 'transition-interdite', 'Conflit avec l\'état actuel',
                "Action « {$action} » impossible sur un compte au statut {$avant->value}.");
        }

        DB::transaction(function () use ($compte, $action, $motif, $avant, $nouveau) {
            $changements = ['statut' => $nouveau];
            if ($action === 'reinitialiser') {
                $changements += ['echecs_consecutifs' => 0, 'verrouille_jusqu_au' => null];
            }
            $compte->update($changements);

            if (in_array($nouveau, [StatutCompte::Desactive, StatutCompte::Revoque], true)) {
                $compte->jetons()->whereNull('utilise_le')->where('expire_le', '>', now())->update(['expire_le' => now()]);
            }

            if ($nouveau === StatutCompte::Revoque) {
                $hier = now(Dates::FUSEAU)->subDay()->toDateString();
                AttributionRole::query()->where('compte_id', $compte->id)->nonTerminees(Dates::aujourdhui())->get()
                    ->each(fn (AttributionRole $a) => $a->update([
                        // La veille du début annule un rôle du jour même ou à venir.
                        'date_fin' => max($hier, $a->date_debut->subDay()->toDateString()),
                        'motif_fin' => 'Révocation du compte',
                    ]));
            }

            $this->journal->enregistrer('noyau.compte.'.$action, 'compte', $compte->uuid,
                ['statut' => $avant->value], ['statut' => $nouveau->value, 'motif' => $motif]);
        });

        $corps = (new CompteResource($compte->refresh()))->resolve($request);
        if ($action === 'reinitialiser') {
            $lien = $this->gestion->emettre($compte, $compte->mot_de_passe === null ? TypeJeton::Activation : TypeJeton::Reinitialisation);
            $corps['lien_activation'] = $this->remettre($compte, $lien);
        }

        return response()->json($corps);
    }

    /**
     * Schéma LienActivation : le code QR n'est montré qu'une fois, au gestionnaire qui vient
     * d'émettre le lien ; seule son empreinte est gardée. La remise est journalisée.
     *
     * @param  array{url: string, qr: string, expire_le: string, courriel: bool}  $lien
     * @return array{url: string, qr_code: string, expire_le: string, envoye_par_courriel: bool}
     */
    private function remettre(CompteUtilisateur $compte, array $lien): array
    {
        $this->journal->enregistrer('noyau.compte.lien_qr', 'compte', $compte->uuid, null, [
            'expire_le' => $lien['expire_le'],
            'courriel' => $lien['courriel'],
        ]);

        return [
            'url' => $lien['url'],
            'qr_code' => $lien['qr'],
            'expire_le' => $lien['expire_le'],
            'envoye_par_courriel' => $lien['courriel'],
        ];
    }

    public function connexions(Request $request, string $uuid): JsonResponse
    {
        $compte = $this->dansPerimetre($request, 'noyau.compte.consulter')->where('uuid', $uuid)->firstOrFail();

        return Pagination::reponse($request,
            Connexion::query()->where('compte_id', $compte->id)->orderByDesc('horodatage')->orderByDesc('id'),
            ConnexionResource::class);
    }

    /**
     * Comptes dont l'agent est affecté dans le périmètre de la permission.
     *
     * @return Builder<CompteUtilisateur>
     */
    private function dansPerimetre(Request $request, string $permission): Builder
    {
        /** @var CompteUtilisateur $moi */
        $moi = $request->user();
        $perimetre = $this->autorisation->perimetre($moi, $permission);

        return CompteUtilisateur::query()->whereHas('agent', fn (Builder $a) => $a->dansStructures($perimetre));
    }

    /** @return array<string, list<mixed>> */
    public static function reglesAttribution(string $prefixe = ''): array
    {
        return [
            $prefixe.'role_code' => ['required', 'string', 'max:30'],
            $prefixe.'perimetre_uuid' => ['required', 'uuid'],
            $prefixe.'inclut_sous_structures' => ['sometimes', 'boolean'],
            $prefixe.'date_debut' => ['required', 'date_format:Y-m-d'],
            $prefixe.'date_fin' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$prefixe.'date_debut'],
            $prefixe.'motif' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
