<?php

namespace App\Modules\Pigrb\Drb;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Evaluation\Methode;
use App\Modules\Pigrb\Models\CritereDrb;
use App\Modules\Pigrb\Models\MethodeEvaluation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Réglage des critères de sélection de la DRB (permission pigrb.methode.gerer). */
final class CriteresDrb
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
    ) {}

    public function peutRegler(CompteUtilisateur $moi): bool
    {
        return $this->autorisation->possede($moi, CatalogueDrb::PERMISSION_CRITERES);
    }

    /** @return array<string, mixed> */
    public function presenter(CritereDrb $c): array
    {
        return [
            'uuid' => $c->uuid,
            'code' => $c->code,
            'type' => $c->type,
            'type_libelle' => CatalogueDrb::TYPES[$c->type][0] ?? $c->type,
            'explication' => CatalogueDrb::TYPES[$c->type][2] ?? '',
            'parametre' => CatalogueDrb::parametre($c->type),
            'libelle' => $c->libelle,
            'description' => $c->description,
            'classe_code' => $c->classe_code,
            'seuil' => $c->seuil,
            'actif' => $c->actif,
            'version' => $c->version,
        ];
    }

    /** @param  array<string, mixed>  $entree */
    public function modifier(CompteUtilisateur $moi, CritereDrb $critere, array $entree): void
    {
        if (! $this->peutRegler($moi)) {
            throw new AuthorizationException('Permission requise : '.CatalogueDrb::PERMISSION_CRITERES.'.');
        }
        $parametre = CatalogueDrb::parametre($critere->type);
        foreach (['classe_code', 'seuil'] as $champ) {
            if (array_key_exists($champ, $entree) && $champ !== $parametre) {
                throw ValidationException::withMessages([$champ => 'Ce paramètre ne s\'applique pas à ce type de critère.']);
            }
        }
        if (isset($entree['seuil']) && is_string($entree['seuil'])) {
            $entree['seuil'] = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], $entree['seuil']);
        }
        $classes = array_column((MethodeEvaluation::enVigueur()?->methode() ?? Methode::provisoire())->classes(), 'code');
        $valide = Validator::make($entree, [
            'libelle' => ['sometimes', 'required', 'string', 'min:3', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'actif' => ['sometimes', 'required', 'boolean'],
            'classe_code' => ['sometimes', 'required', Rule::in($classes)],
            'seuil' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:1000000000'],
        ], [
            'classe_code.in' => 'Choisissez une classe de la méthode en vigueur.',
            'seuil.gt' => 'Le seuil est un montant positif, en milliards de CDF.',
        ])->validate();

        $apres = [];
        $avant = [];
        foreach ($valide as $champ => $valeur) {
            if (! is_string($champ)) {
                continue;
            }
            $valeur = match ($champ) {
                'actif' => (bool) $valeur,
                'seuil' => is_numeric($valeur) ? round((float) $valeur, 3) : null,
                'description' => is_string($valeur) && trim($valeur) !== '' ? trim($valeur) : null,
                default => is_string($valeur) ? trim($valeur) : $valeur,
            };
            if ($critere->getAttribute($champ) !== $valeur) {
                $avant[$champ] = $critere->getAttribute($champ);
                $apres[$champ] = $valeur;
            }
        }
        if ($apres === []) {
            throw ValidationException::withMessages(['critere' => 'Aucune valeur n\'a été modifiée.']);
        }
        $actif = $apres['actif'] ?? $critere->actif;
        if ($actif && $parametre !== null && ($apres[$parametre] ?? $critere->getAttribute($parametre)) === null) {
            throw ValidationException::withMessages([$parametre => 'Fixez la valeur du critère avant de l\'activer.']);
        }
        DB::transaction(function () use ($critere, $avant, $apres): void {
            $critere->update($apres);
            $this->journal->enregistrer('pigrb.drb.critere', 'critere_drb', $critere->uuid, $avant, $apres);
        });
    }
}
