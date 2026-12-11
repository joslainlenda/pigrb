<?php

namespace App\Modules\Pigrb\Mesures;

use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Evaluation\SaisieEvaluation;
use App\Modules\Pigrb\Models\MesureAttenuation;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Valide la saisie d'une mesure et d'un point de suivi. Le statut, l'avancement et le coût
 * exécuté changent par les points de suivi (datés et commentés), pas par la modification.
 */
final class SaisieMesure
{
    /** Champs modifiables de la mesure. */
    public const CHAMPS = ['intitule', 'objectif', 'description', 'responsable', 'institution', 'date_debut', 'date_fin_prevue',
        'cout_estime', 'periode_cout', 'source_cout', 'indicateur', 'resultats', 'commentaire'];

    /**
     * @param  array<string, mixed>  $entree
     * @return array<string, mixed>
     */
    public function valider(array $entree, ?MesureAttenuation $existante = null): array
    {
        $donnees = array_merge($existante !== null ? self::enSaisie($existante) : [],
            array_intersect_key($entree, array_flip($existante === null ? [...self::CHAMPS, 'statut'] : self::CHAMPS)));
        $texte = fn (int $max) => ['nullable', 'string', 'max:'.$max];

        $valide = Validator::make($donnees, [
            'intitule' => ['required', 'string', 'max:255'],
            'objectif' => $texte(500),
            'description' => ['required', 'string', 'max:5000'],
            'responsable' => $texte(255),
            'institution' => $texte(255),
            'date_debut' => ['nullable', 'date_format:Y-m-d'],
            'date_fin_prevue' => ['nullable', 'date_format:Y-m-d'],
            'cout_estime' => ['nullable', 'numeric', 'min:0'],
            'periode_cout' => ['nullable', 'string', 'regex:'.SaisieEvaluation::FORMAT_PERIODE],
            'source_cout' => $texte(255),
            'indicateur' => $texte(5000),
            'resultats' => $texte(10000),
            'commentaire' => $texte(10000),
            'statut' => $existante === null ? ['required', Rule::in(['PLANIFIEE', 'EN_COURS'])] : ['sometimes'],
        ], [
            'intitule.required' => 'L\'intitulé de la mesure est obligatoire.',
            'description.required' => 'La description de la mesure est obligatoire.',
            'statut.in' => 'Une nouvelle mesure est planifiée ou en cours ; les autres statuts passent par un point de suivi.',
            'periode_cout.regex' => 'Période attendue : 2026, 2026-T1, 2026-S1 ou 2026-M01.',
        ])->validate();

        $colonnes = [];
        foreach ([...self::CHAMPS, ...($existante === null ? ['statut'] : [])] as $champ) {
            $valeur = $valide[$champ] ?? null;
            $colonnes[$champ] = is_string($valeur) ? (trim($valeur) === '' ? null : trim($valeur)) : $valeur;
        }
        $colonnes['cout_estime'] = is_numeric($colonnes['cout_estime']) ? (float) $colonnes['cout_estime'] : null;
        if (is_string($colonnes['date_debut']) && is_string($colonnes['date_fin_prevue']) && $colonnes['date_fin_prevue'] < $colonnes['date_debut']) {
            throw ValidationException::withMessages(['date_fin_prevue' => 'La fin prévue ne peut pas précéder le début.']);
        }

        return $colonnes;
    }

    /**
     * @param  array<string, mixed>  $entree
     * @return array{date_suivi: string, avancement: ?float, cout_execute: ?float, statut: string, commentaire: string}
     */
    public function validerSuivi(array $entree, MesureAttenuation $mesure): array
    {
        $dernier = $mesure->suivis()->max('date_suivi');
        $valide = Validator::make($entree, [
            'date_suivi' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Dates::aujourdhui()],
            'avancement' => ['nullable', 'numeric', 'between:0,100'],
            'cout_execute' => ['nullable', 'numeric', 'min:0'],
            'statut' => ['required', Rule::in(MesureAttenuation::STATUTS)],
            'commentaire' => ['required', 'string', 'min:3', 'max:5000'],
        ], [
            'date_suivi.before_or_equal' => 'La date du point de suivi ne peut pas être dans le futur.',
            'commentaire.required' => 'Décrivez l\'état d\'avancement.',
        ])->validate();

        $date = is_string($valide['date_suivi']) ? $valide['date_suivi'] : '';
        if (is_string($dernier) && substr($dernier, 0, 10) > $date) {
            throw ValidationException::withMessages(['date_suivi' => 'Un point de suivi plus récent existe déjà (le '.substr($dernier, 0, 10).').']);
        }
        if ($mesure->date_debut !== null && $date < $mesure->date_debut->toDateString() && $valide['statut'] === 'REALISEE') {
            throw ValidationException::withMessages(['date_suivi' => 'Une mesure ne peut pas être réalisée avant son début.']);
        }

        return [
            'date_suivi' => $date,
            'avancement' => is_numeric($valide['avancement'] ?? null) ? (float) $valide['avancement'] : null,
            'cout_execute' => is_numeric($valide['cout_execute'] ?? null) ? (float) $valide['cout_execute'] : null,
            'statut' => is_string($valide['statut']) ? $valide['statut'] : '',
            'commentaire' => is_string($valide['commentaire']) ? trim($valide['commentaire']) : '',
        ];
    }

    /** @return array<string, mixed> */
    public static function enSaisie(MesureAttenuation $mesure): array
    {
        $saisie = [];
        foreach (self::CHAMPS as $champ) {
            $saisie[$champ] = $mesure->getAttribute($champ);
        }
        $saisie['date_debut'] = $mesure->date_debut?->toDateString();
        $saisie['date_fin_prevue'] = $mesure->date_fin_prevue?->toDateString();

        return $saisie;
    }
}
