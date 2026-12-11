<?php

namespace App\Modules\Pigrb\Alertes;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Models\Alerte;
use App\Modules\Pigrb\Models\AlerteHistorique;
use App\Modules\Pigrb\Models\MethodeEvaluation;
use App\Modules\Pigrb\Models\RegleAlerte;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Traitement des alertes (prise en charge, résolution, rejet, réouverture) et réglage des règles.
 * Tout est inscrit au journal et à l'historique de l'alerte.
 */
final class GestionAlertes
{
    public const PERMISSION_TRAITER = 'pigrb.alerte.traiter';

    public const PERMISSION_PARAMETRER = 'pigrb.alerte.parametrer';

    /**
     * action => [statuts de départ, statut d'arrivée, commentaire obligatoire]
     *
     * @var array<string, array{0: list<string>, 1: string, 2: bool}>
     */
    public const ACTIONS = [
        'prendre_en_charge' => [['NOUVELLE'], 'PRISE_EN_CHARGE', false],
        'resoudre' => [['NOUVELLE', 'PRISE_EN_CHARGE'], 'RESOLUE', true],
        'ignorer' => [['NOUVELLE', 'PRISE_EN_CHARGE'], 'IGNOREE', true],
        'rouvrir' => [['RESOLUE', 'IGNOREE'], 'PRISE_EN_CHARGE', true],
    ];

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
    ) {}

    /** @return list<string> Actions possibles pour le compte sur l'alerte */
    public function actions(CompteUtilisateur $moi, Alerte $alerte): array
    {
        if (! $this->autorisation->possede($moi, self::PERMISSION_TRAITER)) {
            return [];
        }

        return array_keys(array_filter(self::ACTIONS, fn (array $a) => in_array($alerte->statut, $a[0], true)));
    }

    public function transition(CompteUtilisateur $moi, Alerte $alerte, string $action, ?string $commentaire): void
    {
        if (! $this->autorisation->possede($moi, self::PERMISSION_TRAITER)) {
            throw new AuthorizationException('Le traitement des alertes demande la permission pigrb.alerte.traiter.');
        }
        $regle = self::ACTIONS[$action] ?? null;
        if ($regle === null) {
            throw ValidationException::withMessages(['action' => 'Action inconnue.']);
        }
        [$depart, $arrivee, $commentaireExige] = $regle;
        if (! in_array($alerte->statut, $depart, true)) {
            throw new ConflictHttpException('Cette action n\'est pas possible sur une alerte dans cet état.');
        }
        $commentaire = $commentaire === null ? null : trim($commentaire);
        if ($commentaireExige && ($commentaire === null || mb_strlen($commentaire) < 5)) {
            throw ValidationException::withMessages(['commentaire' => 'Expliquez votre décision (5 caractères au moins).']);
        }
        if ($commentaire !== null && mb_strlen($commentaire) > 2000) {
            throw ValidationException::withMessages(['commentaire' => 'Le commentaire est limité à 2 000 caractères.']);
        }

        DB::transaction(function () use ($moi, $alerte, $action, $arrivee, $commentaire): void {
            $avant = $alerte->statut;
            $colonnes = ['statut' => $arrivee];
            if ($commentaire !== null && $commentaire !== '') {
                $colonnes['commentaire'] = $commentaire;
            }
            if ($arrivee === 'PRISE_EN_CHARGE') {
                $colonnes += ['prise_en_charge_par' => $moi->id, 'prise_en_charge_le' => now(), 'cloturee_par' => null, 'cloturee_le' => null];
            } else {
                $colonnes += ['cloturee_par' => $moi->id, 'cloturee_le' => now()];
            }
            $alerte->update($colonnes);
            AlerteHistorique::query()->create([
                'alerte_id' => $alerte->id, 'action' => $action, 'statut_avant' => $avant, 'statut_apres' => $arrivee,
                'commentaire' => $commentaire === '' ? null : $commentaire, 'cree_par' => $moi->id,
            ]);
            $this->journal->enregistrer('pigrb.alerte.'.$action, 'alerte', $alerte->uuid, ['statut' => $avant],
                ['statut' => $arrivee, 'commentaire' => $commentaire]);
        });
    }

    /**
     * Réglage d'une règle : libellé, description, niveau, activation et le seul paramètre de son type.
     *
     * @param  array<string, mixed>  $entree
     */
    public function modifierRegle(CompteUtilisateur $moi, RegleAlerte $regle, array $entree): void
    {
        if (! $this->autorisation->possede($moi, self::PERMISSION_PARAMETRER)) {
            throw new AuthorizationException('Le réglage des alertes demande la permission pigrb.alerte.parametrer.');
        }
        $parametre = TypesAlerte::parametre($regle->type);
        $erreurs = [];
        foreach (['classe_code', 'seuil', 'delai_jours'] as $champ) {
            if (array_key_exists($champ, $entree) && $champ !== $parametre) {
                $erreurs[$champ] = 'Ce paramètre ne s\'applique pas à ce type de règle.';
            }
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }
        $classes = array_column(MethodeEvaluation::enVigueur()?->methode()->classes() ?? [], 'code');
        $valide = Validator::make($entree, [
            'libelle' => ['sometimes', 'required', 'string', 'min:3', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'niveau' => ['sometimes', 'required', Rule::in(Alerte::NIVEAUX)],
            'actif' => ['sometimes', 'required', 'boolean'],
            'classe_code' => ['sometimes', 'required', Rule::in($classes)],
            'seuil' => ['sometimes', 'required', 'numeric', 'min:1', 'max:'.TypesAlerte::SEUIL_MAX],
            'delai_jours' => ['sometimes', 'required', 'integer', $regle->type === 'MESURE_EN_RETARD' ? 'min:0' : 'min:1', 'max:'.TypesAlerte::DELAI_MAX],
        ], [
            'classe_code.in' => 'Choisissez une classe de la méthode en vigueur.',
            'seuil.min' => 'Le seuil est d\'au moins 1 point de score.',
        ])->validate();

        $avant = [];
        $apres = [];
        foreach ($valide as $champ => $valeur) {
            if (! is_string($champ)) {
                continue;
            }
            $valeur = match ($champ) {
                'actif' => (bool) $valeur,
                'seuil' => is_numeric($valeur) ? (float) $valeur : null,
                'delai_jours' => is_numeric($valeur) ? (int) $valeur : null,
                'description' => is_string($valeur) && trim($valeur) !== '' ? trim($valeur) : null,
                default => is_string($valeur) ? trim($valeur) : $valeur,
            };
            if ($regle->getAttribute($champ) !== $valeur) {
                $avant[$champ] = $regle->getAttribute($champ);
                $apres[$champ] = $valeur;
            }
        }
        if ($apres === []) {
            throw ValidationException::withMessages(['regle' => 'Aucune valeur n\'a été modifiée.']);
        }
        DB::transaction(function () use ($regle, $avant, $apres): void {
            $regle->update($apres);
            $this->journal->enregistrer('pigrb.alerte.regler', 'regle_alerte', $regle->uuid, $avant, $apres);
        });
    }
}
