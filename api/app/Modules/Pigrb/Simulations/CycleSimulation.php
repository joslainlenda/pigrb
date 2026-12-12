<?php

namespace App\Modules\Pigrb\Simulations;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Notifications\Taches;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\ModeleSimulation;
use App\Modules\Pigrb\Models\Simulation;
use App\Modules\Pigrb\Models\SimulationChoc;
use App\Modules\Pigrb\Models\SimulationHistorique;
use App\Modules\Pigrb\Models\SimulationHypothese;
use App\Modules\Pigrb\Models\SimulationVersion;
use App\Modules\Pigrb\Models\VariableEconomique;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Vie d'une simulation : BROUILLON → SOUMISE → VALIDEE | REJETEE, REJETEE → BROUILLON. L'auteur
 * prépare, exécute (chaque exécution fige une version) et soumet ; une autre personne valide ou
 * rejette la dernière version. Toute modification des paramètres exige une nouvelle exécution
 * avant la soumission. Une simulation validée n'est plus modifiable.
 */
final class CycleSimulation
{
    /** action => [statut de départ, statut d'arrivée, permission, réservée à l'auteur, motif obligatoire] */
    public const ACTIONS = [
        'soumettre' => ['BROUILLON', 'SOUMISE', CatalogueSimulations::PERMISSION_EXECUTER, true, false],
        'valider' => ['SOUMISE', 'VALIDEE', CatalogueSimulations::PERMISSION_VALIDER, false, false],
        'rejeter' => ['SOUMISE', 'REJETEE', CatalogueSimulations::PERMISSION_VALIDER, false, true],
        'reprendre' => ['REJETEE', 'BROUILLON', CatalogueSimulations::PERMISSION_EXECUTER, true, false],
    ];

    /** Champs acceptés à la création et à la modification. */
    public const CHAMPS = ['intitule', 'description', 'type', 'modele_code', 'annee_debut', 'annee_fin', 'chocs', 'hypotheses', 'risques'];

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
        private readonly ExecutionSimulation $execution,
        private readonly Taches $taches,
    ) {}

    /** @param  array<string, mixed>  $entree */
    public function creer(CompteUtilisateur $moi, array $entree): Simulation
    {
        $this->exiger($moi, CatalogueSimulations::PERMISSION_EXECUTER);
        $meta = $this->validerMeta($entree, null);
        $debut = self::entier($meta['annee_debut'] ?? null, 0);
        $fin = self::entier($meta['annee_fin'] ?? null, 0);
        $chocs = $this->validerChocs($entree['chocs'] ?? [], $debut, $fin);
        $hypotheses = $this->validerHypotheses($entree['hypotheses'] ?? [], $debut, $fin);
        $risques = $this->validerRisques($entree['risques'] ?? []);

        return DB::transaction(function () use ($meta, $chocs, $hypotheses, $risques): Simulation {
            $simulation = new Simulation($meta);
            $simulation->uuid = (string) Str::uuid();
            $simulation->reference = $this->prochaineReference();
            $simulation->statut = 'BROUILLON';
            $simulation->a_executer = true;
            $simulation->save();
            $this->remplacerChocs($simulation, $chocs);
            $this->remplacerHypotheses($simulation, $hypotheses);
            $simulation->risques()->sync($risques);
            $this->tracer($simulation, 'creer', null, null);
            $this->journal->enregistrer('pigrb.simulation.creer', 'simulation', $simulation->uuid, null,
                $meta + ['chocs' => count($chocs), 'hypotheses' => count($hypotheses), 'risques' => count($risques)]);

            return $simulation;
        });
    }

    /**
     * Modification par l'auteur d'une simulation en brouillon ; les listes fournies (chocs,
     * hypothèses, risques) remplacent les précédentes.
     *
     * @param  array<string, mixed>  $entree
     */
    public function modifier(CompteUtilisateur $moi, Simulation $simulation, array $entree): void
    {
        $this->exigerAuteurBrouillon($moi, $simulation);
        $meta = $this->validerMeta($entree, $simulation);
        $debut = self::entier($meta['annee_debut'] ?? null, $simulation->annee_debut);
        $fin = self::entier($meta['annee_fin'] ?? null, $simulation->annee_fin);
        $chocs = array_key_exists('chocs', $entree) ? $this->validerChocs($entree['chocs'], $debut, $fin) : null;
        $hypotheses = array_key_exists('hypotheses', $entree) ? $this->validerHypotheses($entree['hypotheses'], $debut, $fin) : null;
        $risques = array_key_exists('risques', $entree) ? $this->validerRisques($entree['risques']) : null;
        if ($meta === [] && $chocs === null && $hypotheses === null && $risques === null) {
            throw ValidationException::withMessages(['simulation' => 'Aucune valeur n\'a été modifiée.']);
        }
        // Des années modifiées sans nouvelle liste doivent rester compatibles avec les chocs existants.
        if ($chocs === null && (isset($meta['annee_debut']) || isset($meta['annee_fin']))) {
            $this->validerChocs($simulation->chocs()->with('variable')->get()->map(fn (SimulationChoc $c) => [
                'variable' => $c->variable->code, 'mode' => $c->mode, 'valeur' => $c->valeur, 'profil' => $c->profil,
                'annee_debut' => $c->annee_debut, 'annee_fin' => $c->annee_fin,
            ])->all(), $debut, $fin);
        }

        DB::transaction(function () use ($simulation, $meta, $chocs, $hypotheses, $risques): void {
            $avant = $simulation->only(array_keys($meta));
            $simulation->fill($meta);
            $simulation->a_executer = true;
            $simulation->modifie_le = CarbonImmutable::now();
            $simulation->save();
            if ($chocs !== null) {
                $this->remplacerChocs($simulation, $chocs);
            }
            if ($hypotheses !== null) {
                $this->remplacerHypotheses($simulation, $hypotheses);
            }
            if ($risques !== null) {
                $simulation->risques()->sync($risques);
            }
            $this->journal->enregistrer('pigrb.simulation.modifier', 'simulation', $simulation->uuid, $avant, $meta + array_filter([
                'chocs' => $chocs === null ? null : count($chocs),
                'hypotheses' => $hypotheses === null ? null : count($hypotheses),
                'risques' => $risques === null ? null : count($risques),
            ], fn ($v) => $v !== null));
        });
    }

    /** Exécution par l'auteur d'un brouillon : nouvelle version figée avec ses résultats. */
    public function executer(CompteUtilisateur $moi, Simulation $simulation): SimulationVersion
    {
        $this->exigerAuteurBrouillon($moi, $simulation);
        if ($simulation->modele->statut !== 'ACTIF') {
            throw ValidationException::withMessages(['modele_code' => 'Le modèle de la simulation est archivé : choisissez un modèle actif.']);
        }

        return DB::transaction(function () use ($moi, $simulation): SimulationVersion {
            DB::select('SELECT pg_advisory_xact_lock(?)', [$simulation->id]);
            $version = $this->execution->executer($simulation, $moi->id);
            $simulation->a_executer = false;
            $simulation->modifie_le = CarbonImmutable::now();
            $simulation->save();
            $this->tracer($simulation, 'executer', $simulation->statut,
                "Version {$version->numero}".($version->non_calculables > 0 ? " : {$version->non_calculables} valeur(s) non calculable(s)." : '.'));
            $this->journal->enregistrer('pigrb.simulation.executer', 'simulation', $simulation->uuid, null,
                ['version' => $version->numero, 'non_calculables' => $version->non_calculables]);

            return $version;
        });
    }

    public function transition(CompteUtilisateur $moi, Simulation $simulation, string $action, ?string $motif): void
    {
        if (! array_key_exists($action, self::ACTIONS)) {
            throw ValidationException::withMessages(['action' => 'Action inconnue.']);
        }
        [$depart, $arrivee, $permission, $auteurSeul, $motifObligatoire] = self::ACTIONS[$action];
        $this->exiger($moi, $permission);
        $estAuteur = $simulation->cree_par === $moi->id;
        if ($auteurSeul && ! $estAuteur) {
            throw new AuthorizationException('Seul l\'auteur de la simulation peut le faire.');
        }
        if (! $auteurSeul && $estAuteur) {
            throw new AuthorizationException('Vous ne pouvez pas valider ni rejeter votre propre simulation.');
        }
        if ($simulation->statut !== $depart) {
            throw new ConflictHttpException('Cette action n\'est pas possible au statut actuel de la simulation.');
        }
        $motif = $motif !== null && trim($motif) !== '' ? trim($motif) : null;
        if ($motifObligatoire && ($motif === null || mb_strlen($motif) < 5)) {
            throw ValidationException::withMessages(['motif' => 'Le motif est obligatoire (5 caractères au moins).']);
        }
        $derniere = $simulation->versions()->first();
        if ($action === 'soumettre' && ($derniere === null || $simulation->a_executer)) {
            throw ValidationException::withMessages(['simulation' => 'Exécutez la simulation après vos dernières modifications avant de la soumettre.']);
        }

        DB::transaction(function () use ($moi, $simulation, $action, $depart, $arrivee, $motif, $derniere): void {
            $simulation->statut = $arrivee;
            if ($action === 'soumettre') {
                $simulation->soumise_le = CarbonImmutable::now();
            } elseif ($action === 'valider' || $action === 'rejeter') {
                $simulation->decide_par = $moi->id;
                $simulation->decide_le = CarbonImmutable::now();
                $simulation->motif = $action === 'rejeter' ? $motif : null;
                $simulation->version_validee_id = $action === 'valider' ? $derniere?->id : null;
            }
            $simulation->save();
            $commentaire = $action === 'valider' && $derniere !== null ? "Version {$derniere->numero} validée." : $motif;
            $this->tracer($simulation, $action, $depart, $commentaire);
            $this->journal->enregistrer('pigrb.simulation.'.$action, 'simulation', $simulation->uuid,
                ['statut' => $depart], array_filter(['statut' => $arrivee, 'motif' => $motif, 'version' => $action === 'valider' ? $derniere?->numero : null]));
            $this->notifier($moi, $simulation, $action, $motif);
        });
    }

    /** Prévient les validateurs d'une simulation soumise, ou son auteur de la décision. */
    private function notifier(CompteUtilisateur $moi, Simulation $simulation, string $action, ?string $motif): void
    {
        $nom = "Simulation {$simulation->reference}";
        $lien = '/simulations/'.$simulation->uuid;
        switch ($action) {
            case 'soumettre':
                $this->taches->auxTitulaires(CatalogueSimulations::PERMISSION_VALIDER, [$moi->id, $simulation->cree_par], Taches::VALIDER,
                    "{$nom} à valider", "« {$simulation->intitule} » a été soumise et attend sa validation.", $lien);
                break;
            case 'valider':
                $this->taches->auCompte($simulation->cree_par, $moi->id, Taches::DECISION, "{$nom} validée", "« {$simulation->intitule} » est validée.", $lien);
                break;
            case 'rejeter':
                $this->taches->auCompte($simulation->cree_par, $moi->id, Taches::CORRIGER, "{$nom} rejetée", 'Motif : '.$motif, $lien);
                break;
        }
    }

    public function supprimer(CompteUtilisateur $moi, Simulation $simulation): void
    {
        $this->exigerAuteurBrouillon($moi, $simulation);
        DB::transaction(function () use ($simulation): void {
            $this->journal->enregistrer('pigrb.simulation.supprimer', 'simulation', $simulation->uuid,
                ['reference' => $simulation->reference, 'versions' => $simulation->versions()->count()], null);
            $simulation->delete();
        });
    }

    /** @return list<string> */
    public function actions(CompteUtilisateur $moi, Simulation $simulation): array
    {
        $estAuteur = $simulation->cree_par === $moi->id;
        $possibles = [];
        if ($estAuteur && $simulation->statut === 'BROUILLON' && $this->autorisation->possede($moi, CatalogueSimulations::PERMISSION_EXECUTER)) {
            $possibles = ['modifier', 'executer', 'supprimer'];
        }
        foreach (self::ACTIONS as $action => [$depart, , $permission, $auteurSeul]) {
            if ($action === 'soumettre' && $simulation->a_executer) {
                continue;
            }
            if ($simulation->statut === $depart && $auteurSeul === $estAuteur && $this->autorisation->possede($moi, $permission)) {
                $possibles[] = $action;
            }
        }

        return $possibles;
    }

    /** Un brouillon n'est visible que de son auteur. */
    public function visible(CompteUtilisateur $moi, Simulation $simulation): bool
    {
        return $simulation->statut !== 'BROUILLON' || $simulation->cree_par === $moi->id;
    }

    private static function entier(mixed $valeur, int $defaut): int
    {
        return is_numeric($valeur) ? (int) $valeur : $defaut;
    }

    private function exiger(CompteUtilisateur $moi, string $permission): void
    {
        if (! $this->autorisation->possede($moi, $permission)) {
            throw new AuthorizationException('Permission requise : '.$permission.'.');
        }
    }

    private function exigerAuteurBrouillon(CompteUtilisateur $moi, Simulation $simulation): void
    {
        $this->exiger($moi, CatalogueSimulations::PERMISSION_EXECUTER);
        if ($simulation->cree_par !== $moi->id) {
            throw new AuthorizationException('Seul l\'auteur de la simulation peut la modifier.');
        }
        if ($simulation->statut !== 'BROUILLON') {
            throw new ConflictHttpException('Seule une simulation en brouillon peut être modifiée ou exécutée.');
        }
    }

    /**
     * @param  array<string, mixed>  $entree
     * @return array<string, mixed>
     */
    private function validerMeta(array $entree, ?Simulation $simulation): array
    {
        $presents = array_intersect_key($entree, array_flip(['intitule', 'description', 'type', 'modele_code', 'annee_debut', 'annee_fin']));
        $requis = $simulation === null ? 'required' : 'sometimes';
        $debut = $presents['annee_debut'] ?? $simulation?->annee_debut;
        $valide = Validator::make($presents, [
            'intitule' => [$requis, 'string', 'min:5', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'type' => [$requis, Rule::in(array_keys(Simulation::TYPES))],
            'modele_code' => [$requis, 'string', Rule::exists(ModeleSimulation::class, 'code')->where('statut', 'ACTIF')],
            'annee_debut' => [$requis, 'integer', 'between:1990,2100'],
            'annee_fin' => [$requis, 'integer', 'between:1990,2100', ...(is_numeric($debut) ? ['gte:'.(int) $debut, 'lte:'.((int) $debut + CatalogueSimulations::DUREE_MAX)] : [])],
        ], [
            'modele_code.exists' => 'Modèle inconnu ou archivé.',
            'type.in' => 'Type attendu : scénario ou test de résistance.',
            'annee_fin.gte' => 'L\'année de fin ne peut pas précéder l\'année de début.',
            'annee_fin.lte' => 'Une simulation couvre '.(CatalogueSimulations::DUREE_MAX + 1).' années au plus.',
        ])->validate();

        $meta = [];
        foreach ($valide as $champ => $valeur) {
            if ($champ === 'modele_code') {
                $meta['modele_id'] = ModeleSimulation::query()->where('code', $valeur)->value('id');
            } elseif (is_string($champ)) {
                $meta[$champ] = $valeur;
            }
        }

        return $meta;
    }

    /** @return list<array<string, mixed>> */
    private function validerChocs(mixed $liste, int $debut, int $fin): array
    {
        if (! is_array($liste) || count($liste) > CatalogueSimulations::ELEMENTS_MAX) {
            throw ValidationException::withMessages(['chocs' => 'Liste de chocs attendue ('.CatalogueSimulations::ELEMENTS_MAX.' au plus).']);
        }
        $codes = VariableEconomique::query()->where('actif', true)->pluck('id', 'code')->all();
        $valides = [];
        $erreurs = [];
        foreach (array_values($liste) as $i => $ligne) {
            $ligne = is_array($ligne) ? $ligne : [];
            $donnees = [
                'variable' => strtoupper(trim(is_scalar($ligne['variable'] ?? null) ? (string) $ligne['variable'] : '')),
                'mode' => is_scalar($ligne['mode'] ?? null) ? strtoupper((string) $ligne['mode']) : '',
                'valeur' => CatalogueSimulations::nombre($ligne['valeur'] ?? null),
                'profil' => is_scalar($ligne['profil'] ?? null) ? strtoupper((string) $ligne['profil']) : '',
                'annee_debut' => $ligne['annee_debut'] ?? null,
                'annee_fin' => $ligne['annee_fin'] ?? null,
                'commentaire' => is_scalar($ligne['commentaire'] ?? null) && trim((string) $ligne['commentaire']) !== '' ? trim((string) $ligne['commentaire']) : null,
            ];
            $v = Validator::make($donnees, [
                'variable' => ['required', Rule::in(array_keys($codes))],
                'mode' => ['required', Rule::in(array_keys(MoteurSimulation::MODES))],
                'valeur' => ['required', 'numeric', 'between:-1000000000000,1000000000000', 'not_in:0'],
                'profil' => ['required', Rule::in(array_keys(MoteurSimulation::PROFILS))],
                'annee_debut' => ['required', 'integer', 'between:'.$debut.','.$fin],
                'annee_fin' => [$donnees['profil'] === 'PROGRESSIF' ? 'required' : 'nullable', 'integer', 'between:'.$debut.','.$fin,
                    ...(is_numeric($donnees['annee_debut']) ? [$donnees['profil'] === 'PROGRESSIF' ? 'gt:'.(int) $donnees['annee_debut'] : 'gte:'.(int) $donnees['annee_debut']] : [])],
                'commentaire' => ['nullable', 'string', 'max:1000'],
            ], [
                'variable.in' => 'Variable inconnue du catalogue.',
                'mode.in' => 'Mode attendu : absolu ou relatif.',
                'valeur.not_in' => 'Un choc nul n\'a pas d\'effet.',
                'valeur.numeric' => 'La valeur du choc doit être un nombre.',
                'profil.in' => 'Profil attendu : ponctuel, permanent ou progressif.',
                'annee_debut.between' => "L'année du choc doit être comprise entre {$debut} et {$fin}.",
                'annee_fin.between' => "L'année de fin du choc doit être comprise entre {$debut} et {$fin}.",
                'annee_fin.required' => 'Un choc progressif a une année de fin.',
                'annee_fin.gt' => 'Un choc progressif se termine après son année de début.',
                'annee_fin.gte' => 'L\'année de fin du choc ne peut pas précéder son année de début.',
            ]);
            if ($v->fails()) {
                foreach ($v->errors()->toArray() as $champ => $messages) {
                    $erreurs["chocs.{$i}.{$champ}"] = $messages;
                }

                continue;
            }
            $valides[] = [
                'variable_id' => $codes[$donnees['variable']],
                'mode' => $donnees['mode'],
                'valeur' => $donnees['valeur'],
                'profil' => $donnees['profil'],
                'annee_debut' => (int) (is_numeric($donnees['annee_debut']) ? $donnees['annee_debut'] : $debut),
                'annee_fin' => $donnees['profil'] === 'PONCTUEL' || ! is_numeric($donnees['annee_fin']) ? null : (int) $donnees['annee_fin'],
                'commentaire' => $donnees['commentaire'],
            ];
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        return $valides;
    }

    /** @return list<array<string, mixed>> */
    private function validerHypotheses(mixed $liste, int $debut, int $fin): array
    {
        if (! is_array($liste) || count($liste) > CatalogueSimulations::ELEMENTS_MAX) {
            throw ValidationException::withMessages(['hypotheses' => 'Liste d\'hypothèses attendue ('.CatalogueSimulations::ELEMENTS_MAX.' au plus).']);
        }
        $codes = VariableEconomique::query()->where('actif', true)->pluck('id', 'code')->all();
        $valides = [];
        $vues = [];
        $erreurs = [];
        foreach (array_values($liste) as $i => $ligne) {
            $ligne = is_array($ligne) ? $ligne : [];
            $donnees = [
                'variable' => strtoupper(trim(is_scalar($ligne['variable'] ?? null) ? (string) $ligne['variable'] : '')),
                'annee' => $ligne['annee'] ?? null,
                'valeur' => CatalogueSimulations::nombre($ligne['valeur'] ?? null),
                'justification' => is_scalar($ligne['justification'] ?? null) && trim((string) $ligne['justification']) !== '' ? trim((string) $ligne['justification']) : null,
            ];
            $v = Validator::make($donnees, [
                'variable' => ['required', Rule::in(array_keys($codes))],
                'annee' => ['required', 'integer', 'between:'.$debut.','.$fin],
                'valeur' => ['required', 'numeric', 'between:-1000000000000,1000000000000'],
                'justification' => ['nullable', 'string', 'max:1000'],
            ], [
                'variable.in' => 'Variable inconnue du catalogue.',
                'annee.between' => "L'année de l'hypothèse doit être comprise entre {$debut} et {$fin}.",
                'valeur.numeric' => 'La valeur doit être un nombre.',
            ]);
            if ($v->fails()) {
                foreach ($v->errors()->toArray() as $champ => $messages) {
                    $erreurs["hypotheses.{$i}.{$champ}"] = $messages;
                }

                continue;
            }
            $cle = serialize([$donnees['variable'], $donnees['annee']]);
            if (isset($vues[$cle])) {
                $erreurs["hypotheses.{$i}.annee"] = ['Cette variable a déjà une hypothèse pour cette année.'];

                continue;
            }
            $vues[$cle] = true;
            $valides[] = [
                'variable_id' => $codes[$donnees['variable']],
                'annee' => (int) (is_numeric($donnees['annee']) ? $donnees['annee'] : $debut),
                'valeur' => $donnees['valeur'],
                'justification' => $donnees['justification'],
            ];
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        return $valides;
    }

    /** @return list<int> */
    private function validerRisques(mixed $liste): array
    {
        if (! is_array($liste) || count($liste) > 50) {
            throw ValidationException::withMessages(['risques' => 'Liste de risques attendue (50 au plus).']);
        }
        $uuids = array_values(array_unique(array_filter($liste, 'is_string')));
        $ids = FicheRisque::query()->whereIn('uuid', $uuids)->where('statut_circuit', '!=', 'BROUILLON')->pluck('id')->all();
        if (count($ids) !== count($uuids) || count($uuids) !== count($liste)) {
            throw ValidationException::withMessages(['risques' => 'Un des risques indiqués est introuvable.']);
        }

        return array_values(array_map(fn (mixed $id) => self::entier($id, 0), $ids));
    }

    /** @param  list<array<string, mixed>>  $chocs */
    private function remplacerChocs(Simulation $simulation, array $chocs): void
    {
        $simulation->chocs()->delete();
        foreach ($chocs as $c) {
            $choc = new SimulationChoc($c);
            $choc->uuid = (string) Str::uuid();
            $choc->simulation_id = $simulation->id;
            $choc->save();
        }
    }

    /** @param  list<array<string, mixed>>  $hypotheses */
    private function remplacerHypotheses(Simulation $simulation, array $hypotheses): void
    {
        $simulation->hypotheses()->delete();
        foreach ($hypotheses as $h) {
            $hypothese = new SimulationHypothese($h);
            $hypothese->uuid = (string) Str::uuid();
            $hypothese->simulation_id = $simulation->id;
            $hypothese->save();
        }
    }

    private function tracer(Simulation $simulation, string $action, ?string $avant, ?string $commentaire): void
    {
        SimulationHistorique::query()->create([
            'simulation_id' => $simulation->id,
            'action' => $action,
            'statut_avant' => $avant,
            'statut_apres' => $simulation->statut,
            'commentaire' => $commentaire,
            'cree_par' => auth()->id(),
        ]);
    }

    private function prochaineReference(): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('pigrb.simulation.reference'))");
        $prefixe = 'SIM-'.substr(Dates::aujourdhui(), 0, 4).'-';
        $derniere = Simulation::query()->where('reference', 'like', $prefixe.'%')->orderByDesc('reference')->value('reference');
        $numero = is_string($derniere) ? ((int) substr($derniere, strlen($prefixe))) + 1 : 1;

        return $prefixe.str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    }
}
