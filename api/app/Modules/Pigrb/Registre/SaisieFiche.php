<?php

namespace App\Modules\Pigrb\Registre;

use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Models\CategorieRisque;
use App\Modules\Pigrb\Models\FamilleRisque;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\NatureRisque;
use App\Modules\Pigrb\Models\SousCategorieRisque;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Valide la saisie d'une fiche de risque (création ou modification partielle) et la traduit en
 * colonnes. Les codes de la nomenclature et les uuid sont contrôlés côté serveur, y compris la
 * règle de la référence (3.2) : une sous-catégorie doit appartenir à la catégorie choisie, et une
 * catégorie à la famille choisie.
 */
final class SaisieFiche
{
    /** Champs saisissables, dans l'ordre de l'historique. */
    public const CHAMPS = [
        'intitule', 'description', 'date_identification', 'responsable_agent_uuid', 'structure_uuid',
        'origine_identification', 'famille_code', 'categorie_code', 'sous_categorie_code',
        'nature_origine_code', 'nature_mode_code', 'nature_caractere_code', 'horizon_temporel',
        'date_debut_exposition', 'date_fin_exposition', 'periode_reference', 'tendance', 'statut_risque',
        'facteurs_declencheurs', 'canaux_transmission',
    ];

    /**
     * @param  array<string, mixed>  $entree  saisie complète (création) ou partielle (modification)
     * @return array<string, mixed> colonnes de pigrb.fiche_risque
     */
    public function valider(array $entree, ?FicheRisque $existante = null): array
    {
        $donnees = array_merge($existante !== null ? self::enSaisie($existante) : [], array_intersect_key($entree, array_flip(self::CHAMPS)));
        $texte = fn (int $max) => ['nullable', 'string', 'max:'.$max];

        $valide = Validator::make($donnees, [
            'intitule' => ['required', 'string', 'min:5', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:10000'],
            'date_identification' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Dates::aujourdhui()],
            'responsable_agent_uuid' => ['nullable', 'uuid'],
            'structure_uuid' => ['required', 'uuid'],
            'origine_identification' => $texte(255),
            'famille_code' => ['required', 'string'],
            'categorie_code' => ['required', 'string'],
            'sous_categorie_code' => ['nullable', 'string'],
            'nature_origine_code' => ['required', 'string'],
            'nature_mode_code' => ['nullable', 'string'],
            'nature_caractere_code' => ['nullable', 'string'],
            'horizon_temporel' => ['required', 'integer', Rule::in([1, 3, 5])],
            'date_debut_exposition' => ['nullable', 'date_format:Y-m-d'],
            'date_fin_exposition' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_debut_exposition'],
            'periode_reference' => ['nullable', 'string', 'max:20'],
            'tendance' => ['nullable', Rule::in(['HAUSSE', 'STABLE', 'BAISSE'])],
            'statut_risque' => ['nullable', Rule::in(['ACTIF', 'INACTIF'])],
            // Analyse initiale du modèle de la DEAMB : obligatoire, longueur libre.
            'facteurs_declencheurs' => ['required', 'string'],
            'canaux_transmission' => ['required', 'string'],
        ], [
            'facteurs_declencheurs.required' => 'Les facteurs déclencheurs sont obligatoires.',
            'canaux_transmission.required' => 'Les canaux de transmission budgétaire sont obligatoires.',
            'date_identification.before_or_equal' => 'La date d\'identification ne peut pas être dans le futur.',
            'date_fin_exposition.after_or_equal' => 'La fin de l\'exposition ne peut pas précéder son début.',
            'horizon_temporel.in' => 'L\'horizon doit être de 1, 3 ou 5 ans.',
            'statut_risque.in' => 'Un risque est actif ou inactif ; la clôture passe par le circuit de validation.',
        ])->validate();

        $erreurs = [];

        $famille = FamilleRisque::query()->where('code', $valide['famille_code'])->where('actif', true)->first();
        $famille ?? $erreurs['famille_code'] = 'Famille de risques inconnue.';

        $categorie = CategorieRisque::query()->where('code', $valide['categorie_code'])->where('actif', true)->first();
        if ($categorie === null) {
            $erreurs['categorie_code'] = 'Catégorie inconnue.';
        } elseif ($famille !== null && $categorie->famille_id !== $famille->id) {
            $erreurs['categorie_code'] = 'Cette catégorie n\'appartient pas à la famille choisie.';
        }

        $sousCategorie = null;
        if (is_string($valide['sous_categorie_code'] ?? null)) {
            $sousCategorie = SousCategorieRisque::query()->where('code', $valide['sous_categorie_code'])->where('actif', true)->first();
            if ($sousCategorie === null) {
                $erreurs['sous_categorie_code'] = 'Sous-catégorie inconnue.';
            } elseif ($categorie !== null && $sousCategorie->categorie_id !== $categorie->id) {
                $erreurs['sous_categorie_code'] = 'Cette sous-catégorie n\'appartient pas à la catégorie choisie.';
            }
        }

        $natures = [];
        foreach (['nature_origine_code' => 'ORIGINE', 'nature_mode_code' => 'MODE', 'nature_caractere_code' => 'CARACTERE'] as $champ => $axe) {
            $code = $valide[$champ] ?? null;
            if (! is_string($code)) {
                $natures[$champ] = null;

                continue;
            }
            $nature = NatureRisque::query()->where('code', $code)->where('axe', $axe)->where('actif', true)->first();
            $nature ?? $erreurs[$champ] = 'Valeur inconnue pour cet axe.';
            $natures[$champ] = $nature?->id;
        }

        $structure = Structure::query()->where('uuid', $valide['structure_uuid'])->first();
        if ($structure === null || ! $structure->estActive()) {
            $erreurs['structure_uuid'] = 'Structure inconnue ou fermée.';
        }

        $responsable = null;
        if (is_string($valide['responsable_agent_uuid'] ?? null)) {
            $responsable = Agent::query()->where('uuid', $valide['responsable_agent_uuid'])->first();
            $responsable ?? $erreurs['responsable_agent_uuid'] = 'Agent inconnu.';
        }

        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        /** @var FamilleRisque $famille */
        /** @var CategorieRisque $categorie */
        /** @var Structure $structure */
        $requis = fn (string $champ): string => is_string($valide[$champ] ?? null) ? trim($valide[$champ]) : '';
        $vide = fn (string $champ) => is_string($valide[$champ] ?? null) && trim($valide[$champ]) !== '' ? trim($valide[$champ]) : null;

        return [
            'intitule' => $requis('intitule'),
            'description' => $requis('description'),
            'date_identification' => $valide['date_identification'],
            'responsable_agent_id' => $responsable?->id,
            'structure_id' => $structure->id,
            'origine_identification' => $vide('origine_identification'),
            'famille_id' => $famille->id,
            'categorie_id' => $categorie->id,
            'sous_categorie_id' => $sousCategorie?->id,
            'nature_origine_id' => $natures['nature_origine_code'],
            'nature_mode_id' => $natures['nature_mode_code'],
            'nature_caractere_id' => $natures['nature_caractere_code'],
            'horizon_temporel' => is_numeric($valide['horizon_temporel']) ? (int) $valide['horizon_temporel'] : 0,
            'date_debut_exposition' => $valide['date_debut_exposition'] ?? null,
            'date_fin_exposition' => $valide['date_fin_exposition'] ?? null,
            'periode_reference' => $vide('periode_reference'),
            'tendance' => $valide['tendance'] ?? null,
            'statut_risque' => $valide['statut_risque'] ?? 'ACTIF',
            'facteurs_declencheurs' => $vide('facteurs_declencheurs'),
            'canaux_transmission' => $vide('canaux_transmission'),
        ];
    }

    /**
     * La fiche telle qu'on la saisit (codes et uuid) : base d'une modification partielle et
     * forme des anciennes et nouvelles valeurs de l'historique.
     *
     * @return array<string, mixed>
     */
    public static function enSaisie(FicheRisque $fiche): array
    {
        $fiche->loadMissing(['structure', 'responsable', 'famille', 'categorie', 'sousCategorie', 'natureOrigine', 'natureMode', 'natureCaractere']);

        return [
            'intitule' => $fiche->intitule,
            'description' => $fiche->description,
            'date_identification' => $fiche->date_identification->toDateString(),
            'responsable_agent_uuid' => $fiche->responsable?->uuid,
            'structure_uuid' => $fiche->structure->uuid,
            'origine_identification' => $fiche->origine_identification,
            'famille_code' => $fiche->famille->code,
            'categorie_code' => $fiche->categorie->code,
            'sous_categorie_code' => $fiche->sousCategorie?->code,
            'nature_origine_code' => $fiche->natureOrigine->code,
            'nature_mode_code' => $fiche->natureMode?->code,
            'nature_caractere_code' => $fiche->natureCaractere?->code,
            'horizon_temporel' => $fiche->horizon_temporel,
            'date_debut_exposition' => $fiche->date_debut_exposition?->toDateString(),
            'date_fin_exposition' => $fiche->date_fin_exposition?->toDateString(),
            'periode_reference' => $fiche->periode_reference,
            'tendance' => $fiche->tendance,
            'statut_risque' => $fiche->statut_risque->value,
            'facteurs_declencheurs' => $fiche->facteurs_declencheurs,
            'canaux_transmission' => $fiche->canaux_transmission,
        ];
    }

    /**
     * Champs modifiés entre deux états saisis.
     *
     * @param  array<string, mixed>  $avant
     * @param  array<string, mixed>  $apres
     * @return array<string, array{avant: mixed, apres: mixed}>
     */
    public static function ecarts(array $avant, array $apres): array
    {
        $ecarts = [];
        foreach (self::CHAMPS as $champ) {
            if (($avant[$champ] ?? null) !== ($apres[$champ] ?? null)) {
                $ecarts[$champ] = ['avant' => $avant[$champ] ?? null, 'apres' => $apres[$champ] ?? null];
            }
        }

        return $ecarts;
    }
}
