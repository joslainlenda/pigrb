<?php

namespace App\Modules\Pigrb\Donnees;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Notifications\Taches;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Evaluation\SaisieEvaluation;
use App\Modules\Pigrb\Models\JeuDonnees;
use App\Modules\Pigrb\Models\JeuHistorique;
use App\Modules\Pigrb\Models\Observation;
use App\Modules\Pigrb\Models\SourceDonnees;
use App\Modules\Pigrb\Models\VariableEconomique;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Vie d'un jeu de données économiques : BROUILLON → SOUMIS → VALIDE | REJETE, REJETE → BROUILLON.
 * Seul l'auteur saisit, importe, soumet ou reprend son jeu ; la décision revient à un autre
 * titulaire de « pigrb.donnee.valider ». Un jeu validé n'est plus modifiable.
 */
final class CycleJeu
{
    /** action => [statut de départ, statut d'arrivée, permission, réservée à l'auteur, motif obligatoire] */
    public const ACTIONS = [
        'soumettre' => ['BROUILLON', 'SOUMIS', CatalogueDonnees::PERMISSION_SAISIR, true, false],
        'valider' => ['SOUMIS', 'VALIDE', CatalogueDonnees::PERMISSION_VALIDER, false, false],
        'rejeter' => ['SOUMIS', 'REJETE', CatalogueDonnees::PERMISSION_VALIDER, false, true],
        'reprendre' => ['REJETE', 'BROUILLON', CatalogueDonnees::PERMISSION_SAISIR, true, false],
    ];

    /** En-têtes admis dans un fichier d'import (sans casse ni accents). */
    private const ENTETES = [
        'variable' => ['variable', 'code', 'code_variable'],
        'periode' => ['periode', 'annee'],
        'valeur' => ['valeur', 'montant'],
        'nature' => ['nature'],
        'commentaire' => ['commentaire', 'observation', 'note'],
    ];

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
        private readonly LectureFichier $lecture,
        private readonly Taches $taches,
    ) {}

    /** @param  array<string, mixed>  $entree */
    public function creer(CompteUtilisateur $moi, array $entree): JeuDonnees
    {
        $this->exiger($moi, CatalogueDonnees::PERMISSION_SAISIR);
        $meta = $this->validerMeta($entree, true);
        $observations = array_key_exists('observations', $entree) ? $this->validerObservations($entree['observations']) : [];

        return DB::transaction(function () use ($meta, $observations): JeuDonnees {
            $jeu = new JeuDonnees($meta);
            $jeu->uuid = (string) Str::uuid();
            $jeu->reference = $this->prochaineReference();
            $jeu->mode = 'SAISIE';
            $jeu->statut = 'BROUILLON';
            $jeu->save();
            $this->remplacer($jeu, $observations);
            $this->tracer($jeu, 'creer', null, null);
            $this->journal->enregistrer('pigrb.donnees.creer', 'jeu_donnees', $jeu->uuid, null, $meta + ['observations' => count($observations)]);

            return $jeu;
        });
    }

    /**
     * Modification par l'auteur d'un jeu en brouillon : description et, si fournie, liste
     * complète des observations (qui remplace la précédente).
     *
     * @param  array<string, mixed>  $entree
     */
    public function modifier(CompteUtilisateur $moi, JeuDonnees $jeu, array $entree): void
    {
        $this->exigerAuteurBrouillon($moi, $jeu);
        $meta = $this->validerMeta($entree, false);
        $observations = array_key_exists('observations', $entree) ? $this->validerObservations($entree['observations']) : null;
        if ($meta === [] && $observations === null) {
            throw ValidationException::withMessages(['jeu' => 'Aucune valeur n\'a été modifiée.']);
        }

        DB::transaction(function () use ($jeu, $meta, $observations): void {
            $avant = $jeu->only(array_keys($meta));
            $jeu->fill($meta);
            if ($observations !== null) {
                $this->remplacer($jeu, $observations);
                $jeu->mode = 'SAISIE';
            }
            $jeu->save();
            $this->journal->enregistrer('pigrb.donnees.modifier', 'jeu_donnees', $jeu->uuid, $avant,
                $meta + ($observations === null ? [] : ['observations' => count($observations)]));
        });
    }

    /**
     * Import d'un fichier CSV ou Excel dans un jeu en brouillon. Les lignes valides sont
     * ajoutées (ou remplacent l'observation de même variable et période) ; les autres vont au
     * rapport d'erreurs. Le fichier n'est pas conservé.
     *
     * @return array{lues: int, acceptees: int, rejetees: int, erreurs: list<array{ligne: int, message: string}>}
     */
    public function importer(CompteUtilisateur $moi, JeuDonnees $jeu, ?UploadedFile $fichier, bool $remplacer): array
    {
        $this->exigerAuteurBrouillon($moi, $jeu);
        Validator::make(['fichier' => $fichier], [
            'fichier' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx'],
        ], ['fichier.required' => 'Choisissez un fichier CSV ou Excel (.xlsx).', 'fichier.mimes' => 'Le fichier doit être au format CSV ou Excel (.xlsx).'])->validate();
        assert($fichier instanceof UploadedFile);

        $lignes = $this->lecture->lignes((string) $fichier->getRealPath(), $fichier->getClientOriginalExtension());
        $entetes = array_shift($lignes) ?? [];
        $colonnes = $this->colonnes($entetes);

        $acceptees = [];
        $erreurs = [];
        $vues = [];
        $lues = 0;
        foreach ($lignes as $i => $ligne) {
            $numero = $i + 2;
            if (implode('', $ligne) === '') {
                continue;
            }
            $lues++;
            $brute = [];
            foreach ($colonnes as $champ => $indice) {
                $brute[$champ] = $ligne[$indice] ?? '';
            }
            try {
                $observation = $this->validerObservation($brute + ['valeur' => '']);
            } catch (ValidationException $e) {
                $erreurs[] = ['ligne' => $numero, 'message' => implode(' ', array_filter(Arr::flatten($e->errors()), 'is_string'))];

                continue;
            }
            $cle = $observation['variable_id'].'|'.$observation['periode'];
            if (isset($vues[$cle])) {
                $erreurs[] = ['ligne' => $numero, 'message' => 'Même variable et même période qu\'à la ligne '.$vues[$cle].'.'];

                continue;
            }
            $vues[$cle] = $numero;
            $acceptees[] = $observation;
        }

        $bilan = ['lues' => $lues, 'acceptees' => count($acceptees), 'rejetees' => count($erreurs), 'erreurs' => array_slice($erreurs, 0, 200)];
        DB::transaction(function () use ($jeu, $acceptees, $remplacer, $bilan, $fichier): void {
            if ($remplacer) {
                $this->remplacer($jeu, $acceptees);
            } else {
                foreach ($acceptees as $o) {
                    $existante = $jeu->observations()->where('variable_id', $o['variable_id'])->where('periode', $o['periode'])->first();
                    $existante === null ? $this->ajouter($jeu, $o) : $existante->update($o);
                }
            }
            $jeu->fill([
                'mode' => 'IMPORT',
                'nom_fichier' => mb_substr($fichier->getClientOriginalName(), 0, 255),
                'lignes_lues' => $bilan['lues'],
                'lignes_acceptees' => $bilan['acceptees'],
                'lignes_rejetees' => $bilan['rejetees'],
                'erreurs' => $bilan['erreurs'],
                'modifie_le' => now(),
            ])->save();
            $this->tracer($jeu, 'importer', $jeu->statut, sprintf('%s : %d lignes lues, %d acceptées, %d rejetées.',
                $jeu->nom_fichier, $bilan['lues'], $bilan['acceptees'], $bilan['rejetees']));
            $this->journal->enregistrer('pigrb.donnees.importer', 'jeu_donnees', $jeu->uuid, null,
                ['fichier' => $jeu->nom_fichier, 'lues' => $bilan['lues'], 'acceptees' => $bilan['acceptees'], 'rejetees' => $bilan['rejetees'], 'remplacer' => $remplacer]);
        });

        return $bilan;
    }

    public function transition(CompteUtilisateur $moi, JeuDonnees $jeu, string $action, ?string $motif): void
    {
        if (! array_key_exists($action, self::ACTIONS)) {
            throw ValidationException::withMessages(['action' => 'Action inconnue.']);
        }
        [$depart, $arrivee, $permission, $auteurSeul, $motifObligatoire] = self::ACTIONS[$action];
        $this->exiger($moi, $permission);
        $estAuteur = $jeu->cree_par === $moi->id;
        if ($auteurSeul && ! $estAuteur) {
            throw new AuthorizationException('Seul l\'auteur du jeu de données peut le faire.');
        }
        if (! $auteurSeul && $estAuteur) {
            throw new AuthorizationException('Vous ne pouvez pas valider ni rejeter votre propre jeu de données.');
        }
        if ($jeu->statut !== $depart) {
            throw new ConflictHttpException('Cette action n\'est pas possible au statut actuel du jeu de données.');
        }
        $motif = $motif !== null && trim($motif) !== '' ? trim($motif) : null;
        if ($motifObligatoire && ($motif === null || mb_strlen($motif) < 5)) {
            throw ValidationException::withMessages(['motif' => 'Le motif est obligatoire (5 caractères au moins).']);
        }
        if ($action === 'soumettre' && ! $jeu->observations()->exists()) {
            throw ValidationException::withMessages(['observations' => 'Ajoutez au moins une observation avant de soumettre le jeu.']);
        }

        DB::transaction(function () use ($moi, $jeu, $action, $depart, $arrivee, $motif): void {
            $jeu->statut = $arrivee;
            if ($action === 'soumettre') {
                $jeu->soumis_le = CarbonImmutable::now();
            } elseif ($action === 'valider' || $action === 'rejeter') {
                $jeu->decide_par = $moi->id;
                $jeu->decide_le = CarbonImmutable::now();
                $jeu->motif = $action === 'rejeter' ? $motif : null;
            }
            $jeu->save();
            $this->tracer($jeu, $action, $depart, $motif);
            $this->journal->enregistrer('pigrb.donnees.'.$action, 'jeu_donnees', $jeu->uuid,
                ['statut' => $depart], array_filter(['statut' => $arrivee, 'motif' => $motif]));
            $this->notifier($moi, $jeu, $action, $motif);
        });
    }

    /** Prévient les validateurs d'un jeu soumis, ou son auteur de la décision. */
    private function notifier(CompteUtilisateur $moi, JeuDonnees $jeu, string $action, ?string $motif): void
    {
        $nom = "Jeu de données {$jeu->reference}";
        $lien = '/donnees/jeux/'.$jeu->uuid;
        switch ($action) {
            case 'soumettre':
                $this->taches->auxTitulaires(CatalogueDonnees::PERMISSION_VALIDER, [$moi->id, $jeu->cree_par], Taches::VALIDER,
                    "{$nom} à valider", "« {$jeu->libelle} » a été soumis et attend sa validation.", $lien);
                break;
            case 'valider':
                $this->taches->auCompte($jeu->cree_par, $moi->id, Taches::DECISION, "{$nom} validé", "« {$jeu->libelle} » est validé.", $lien);
                break;
            case 'rejeter':
                $this->taches->auCompte($jeu->cree_par, $moi->id, Taches::CORRIGER, "{$nom} rejeté", 'Motif : '.$motif, $lien);
                break;
        }
    }

    public function supprimer(CompteUtilisateur $moi, JeuDonnees $jeu): void
    {
        $this->exigerAuteurBrouillon($moi, $jeu);
        DB::transaction(function () use ($jeu): void {
            $this->journal->enregistrer('pigrb.donnees.supprimer', 'jeu_donnees', $jeu->uuid,
                ['reference' => $jeu->reference, 'observations' => $jeu->observations()->count()], null);
            $jeu->delete();
        });
    }

    /** @return list<string> */
    public function actions(CompteUtilisateur $moi, JeuDonnees $jeu): array
    {
        $estAuteur = $jeu->cree_par === $moi->id;
        $possibles = [];
        if ($estAuteur && $jeu->statut === 'BROUILLON' && $this->autorisation->possede($moi, CatalogueDonnees::PERMISSION_SAISIR)) {
            $possibles = ['modifier', 'importer', 'supprimer'];
        }
        foreach (self::ACTIONS as $action => [$depart, , $permission, $auteurSeul]) {
            if ($jeu->statut === $depart && $auteurSeul === $estAuteur && $this->autorisation->possede($moi, $permission)) {
                $possibles[] = $action;
            }
        }

        return $possibles;
    }

    /** Un brouillon n'est visible que de son auteur (comme une fiche du registre). */
    public function visible(CompteUtilisateur $moi, JeuDonnees $jeu): bool
    {
        return $jeu->statut !== 'BROUILLON' || $jeu->cree_par === $moi->id;
    }

    /**
     * @param  array<string, mixed>  $entree
     * @return array<string, mixed>
     */
    private function validerMeta(array $entree, bool $creation): array
    {
        $presents = array_intersect_key($entree, array_flip(['source_code', 'libelle', 'description', 'date_publication']));
        $requis = $creation ? 'required' : 'sometimes';
        $valide = Validator::make($presents, [
            'source_code' => [$requis, 'string', Rule::exists(SourceDonnees::class, 'code')->where('actif', true)],
            'libelle' => [$requis, 'string', 'min:3', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'date_publication' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.Dates::aujourdhui()],
        ], [
            'source_code.exists' => 'Source inconnue.',
            'date_publication.before_or_equal' => 'La date de publication ne peut pas être dans le futur.',
        ])->validate();

        $meta = [];
        foreach ($valide as $champ => $valeur) {
            if ($champ === 'source_code') {
                $meta['source_id'] = SourceDonnees::query()->where('code', $valeur)->value('id');
            } elseif (is_string($champ)) {
                $meta[$champ] = $valeur;
            }
        }

        return $meta;
    }

    /** @return list<array<string, mixed>> */
    private function validerObservations(mixed $liste): array
    {
        if (! is_array($liste) || count($liste) > LectureFichier::LIGNES_MAX) {
            throw ValidationException::withMessages(['observations' => 'Liste d\'observations attendue ('.LectureFichier::LIGNES_MAX.' au plus).']);
        }
        $valides = [];
        $vues = [];
        $erreurs = [];
        foreach (array_values($liste) as $i => $ligne) {
            try {
                $o = $this->validerObservation(is_array($ligne) ? $ligne : []);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $champ => $messages) {
                    $erreurs["observations.{$i}.{$champ}"] = $messages;
                }

                continue;
            }
            $cle = $o['variable_id'].'|'.$o['periode'];
            if (isset($vues[$cle])) {
                $erreurs["observations.{$i}.periode"] = ['Cette variable a déjà une valeur pour cette période dans le jeu.'];

                continue;
            }
            $vues[$cle] = true;
            $valides[] = $o;
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        return $valides;
    }

    /**
     * Une observation saisie ou importée. La valeur accepte la virgule décimale et les espaces
     * de milliers ; la nature est une réalisation par défaut.
     *
     * @param  array<mixed>  $ligne
     * @return array{variable_id: int, periode: string, valeur: string, nature: string, commentaire: string|null}
     */
    private function validerObservation(array $ligne): array
    {
        $brute = $ligne['variable'] ?? $ligne['variable_code'] ?? null;
        $variable = strtoupper(trim(is_scalar($brute) ? (string) $brute : ''));
        $periode = strtoupper(trim(is_scalar($ligne['periode'] ?? null) ? (string) $ligne['periode'] : ''));
        $valeur = is_scalar($ligne['valeur'] ?? null) ? (string) $ligne['valeur'] : '';
        $valeur = str_replace(["\u{00A0}", "\u{202F}", ' '], '', trim($valeur));
        if (! str_contains($valeur, '.') && substr_count($valeur, ',') === 1) {
            $valeur = str_replace(',', '.', $valeur);
        }
        $nature = strtoupper(Str::ascii(trim(is_scalar($ligne['nature'] ?? null) ? (string) $ligne['nature'] : '')));
        $nature = $nature === '' ? 'REALISATION' : $nature;
        $commentaire = is_scalar($ligne['commentaire'] ?? null) ? trim((string) $ligne['commentaire']) : '';

        $donnees = ['variable' => $variable, 'periode' => $periode, 'valeur' => $valeur, 'nature' => $nature, 'commentaire' => $commentaire === '' ? null : $commentaire];
        $valide = Validator::make($donnees, [
            'variable' => ['required', Rule::exists(VariableEconomique::class, 'code')->where('actif', true)],
            'periode' => ['required', 'regex:'.SaisieEvaluation::FORMAT_PERIODE],
            'valeur' => ['required', 'numeric', 'between:-1000000000000,1000000000000'],
            'nature' => ['required', Rule::in(Observation::NATURES)],
            'commentaire' => ['nullable', 'string', 'max:1000'],
        ], [
            'variable.required' => 'La variable est obligatoire.',
            'variable.exists' => 'Variable inconnue du catalogue : « '.$variable.' ».',
            'periode.required' => 'La période est obligatoire.',
            'periode.regex' => 'Période attendue : 2026, 2026-T1, 2026-S1 ou 2026-M01.',
            'valeur.required' => 'La valeur est obligatoire.',
            'valeur.numeric' => 'La valeur doit être un nombre.',
            'nature.in' => 'Nature attendue : réalisation, estimation ou prévision.',
        ])->validate();

        return [
            'variable_id' => VariableEconomique::query()->where('code', $variable)->firstOrFail()->id,
            'periode' => $periode,
            'valeur' => $valeur,
            'nature' => $nature,
            'commentaire' => $donnees['commentaire'],
        ];
    }

    /**
     * @param  list<string>  $entetes
     * @return array<string, int>
     */
    private function colonnes(array $entetes): array
    {
        $normalises = array_map(fn (string $e) => Str::of($e)->ascii()->lower()->replace([' ', '-'], '_')->trim('_')->toString(), $entetes);
        $colonnes = [];
        foreach (self::ENTETES as $champ => $noms) {
            foreach ($normalises as $i => $nom) {
                if (in_array($nom, $noms, true)) {
                    $colonnes[$champ] = $i;
                    break;
                }
            }
        }
        $manquantes = array_diff(['variable', 'periode', 'valeur'], array_keys($colonnes));
        if ($manquantes !== []) {
            throw ValidationException::withMessages(['fichier' => 'La première ligne doit nommer les colonnes : variable, periode, valeur (nature et commentaire facultatifs). Manquent : '.implode(', ', $manquantes).'.']);
        }

        return $colonnes;
    }

    /** @param  list<array<string, mixed>>  $observations */
    private function remplacer(JeuDonnees $jeu, array $observations): void
    {
        $jeu->observations()->delete();
        foreach ($observations as $o) {
            $this->ajouter($jeu, $o);
        }
    }

    /** @param  array<string, mixed>  $o */
    private function ajouter(JeuDonnees $jeu, array $o): void
    {
        Observation::query()->create($o + ['uuid' => (string) Str::uuid(), 'jeu_id' => $jeu->id]);
    }

    private function exigerAuteurBrouillon(CompteUtilisateur $moi, JeuDonnees $jeu): void
    {
        $this->exiger($moi, CatalogueDonnees::PERMISSION_SAISIR);
        if ($jeu->cree_par !== $moi->id) {
            throw new AuthorizationException('Seul l\'auteur du jeu de données peut le modifier.');
        }
        if ($jeu->statut !== 'BROUILLON') {
            throw new ConflictHttpException('Seul un jeu de données en brouillon est modifiable.');
        }
    }

    private function exiger(CompteUtilisateur $moi, string $permission): void
    {
        if (! $this->autorisation->possede($moi, $permission)) {
            throw new AuthorizationException('Permission requise : '.$permission.'.');
        }
    }

    private function tracer(JeuDonnees $jeu, string $action, ?string $avant, ?string $commentaire): void
    {
        JeuHistorique::query()->create([
            'jeu_id' => $jeu->id,
            'action' => $action,
            'statut_avant' => $avant,
            'statut_apres' => $jeu->statut,
            'commentaire' => $commentaire,
            'cree_par' => auth()->id(),
        ]);
    }

    private function prochaineReference(): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('pigrb.jeu_donnees.reference'))");
        $prefixe = 'JD-'.substr(Dates::aujourdhui(), 0, 4).'-';
        /** @var string|null $derniere */
        $derniere = JeuDonnees::query()->where('reference', 'like', $prefixe.'%')->orderByDesc('reference')->value('reference');
        $numero = $derniere === null ? 1 : ((int) substr($derniere, strlen($prefixe))) + 1;

        return $prefixe.str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    }
}
