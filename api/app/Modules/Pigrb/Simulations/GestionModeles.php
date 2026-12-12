<?php

namespace App\Modules\Pigrb\Simulations;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Models\Coefficient;
use App\Modules\Pigrb\Models\ModeleSimulation;
use App\Modules\Pigrb\Models\VariableEconomique;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modèles de transmission et coefficients (étape 5f). La liste des coefficients est envoyée en
 * entier et remplace la précédente ; elle doit former un graphe sans boucle. Les simulations déjà
 * exécutées gardent la copie figée des coefficients de leur version.
 */
final class GestionModeles
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
    ) {}

    /** @param  array<string, mixed>  $entree */
    public function creer(CompteUtilisateur $moi, array $entree): ModeleSimulation
    {
        $this->exiger($moi);
        $meta = $this->validerMeta($entree, true);
        $coefficients = array_key_exists('coefficients', $entree) ? $this->validerCoefficients($entree['coefficients']) : [];

        return DB::transaction(function () use ($meta, $coefficients): ModeleSimulation {
            $modele = new ModeleSimulation($meta);
            $modele->uuid = (string) Str::uuid();
            $modele->statut = 'ACTIF';
            $modele->save();
            $this->remplacer($modele, $coefficients);
            $this->journal->enregistrer('pigrb.modele.creer', 'modele_simulation', $modele->uuid, null, $meta + ['coefficients' => count($coefficients)]);

            return $modele;
        });
    }

    /** @param  array<string, mixed>  $entree */
    public function modifier(CompteUtilisateur $moi, ModeleSimulation $modele, array $entree): void
    {
        $this->exiger($moi);
        $meta = $this->validerMeta($entree, false);
        $coefficients = array_key_exists('coefficients', $entree) ? $this->validerCoefficients($entree['coefficients']) : null;
        if ($meta === [] && $coefficients === null) {
            throw ValidationException::withMessages(['modele' => 'Aucune valeur n\'a été modifiée.']);
        }

        DB::transaction(function () use ($modele, $meta, $coefficients): void {
            $avant = $modele->only(array_keys($meta));
            if ($coefficients !== null) {
                $avant['coefficients'] = $this->resume($modele);
            }
            $modele->fill($meta);
            if ($coefficients !== null) {
                $this->remplacer($modele, $coefficients);
                // Les coefficients changent la version du modèle (ETag) même sans autre modification.
                $modele->modifie_le = CarbonImmutable::now();
            }
            $modele->save();
            $this->journal->enregistrer('pigrb.modele.modifier', 'modele_simulation', $modele->uuid, $avant,
                $meta + ($coefficients === null ? [] : ['coefficients' => $this->resume($modele->refresh())]));
        });
    }

    public function peutGerer(CompteUtilisateur $moi): bool
    {
        return $this->autorisation->possede($moi, CatalogueSimulations::PERMISSION_MODELES);
    }

    /**
     * Coefficients au format du moteur.
     *
     * @return list<array{source: string, cible: string, type: string, valeur: float, retard: int}>
     */
    public static function pourMoteur(ModeleSimulation $modele): array
    {
        return array_values($modele->coefficients->map(fn (Coefficient $c) => [
            'source' => $c->variableSource->code,
            'cible' => $c->variableCible->code,
            'type' => $c->type,
            'valeur' => (float) $c->valeur,
            'retard' => $c->retard,
        ])->all());
    }

    /** @return list<string> */
    private function resume(ModeleSimulation $modele): array
    {
        return array_values($modele->coefficients()->with(['variableSource', 'variableCible'])->get()
            ->map(fn (Coefficient $c) => "{$c->variableSource->code} → {$c->variableCible->code} : {$c->type} {$c->valeur} (retard {$c->retard})")
            ->all());
    }

    private function exiger(CompteUtilisateur $moi): void
    {
        if (! $this->peutGerer($moi)) {
            throw new AuthorizationException('Permission requise : '.CatalogueSimulations::PERMISSION_MODELES.'.');
        }
    }

    /**
     * @param  array<string, mixed>  $entree
     * @return array<string, mixed>
     */
    private function validerMeta(array $entree, bool $creation): array
    {
        $champs = $creation ? ['code', 'libelle', 'description', 'agregation'] : ['libelle', 'description', 'agregation', 'statut'];
        $presents = array_intersect_key($entree, array_flip($champs));
        if (isset($presents['code']) && is_string($presents['code'])) {
            $presents['code'] = strtoupper(trim($presents['code']));
        }
        $requis = $creation ? 'required' : 'sometimes';

        $valide = Validator::make($presents, [
            'code' => [$requis, 'string', 'regex:/^[A-Z0-9_]{1,30}$/', Rule::unique(ModeleSimulation::class, 'code')],
            'libelle' => [$requis, 'string', 'min:3', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'agregation' => [$requis, Rule::in(array_keys(MoteurSimulation::AGREGATIONS))],
            'statut' => ['sometimes', Rule::in(ModeleSimulation::STATUTS)],
        ], [
            'code.regex' => 'Code attendu : lettres majuscules, chiffres et « _ », 30 caractères au plus.',
            'code.unique' => 'Ce code de modèle existe déjà.',
            'agregation.in' => 'Agrégation attendue : ADDITIF ou MULTIPLICATIF.',
        ])->validate();

        return array_filter($valide, fn ($cle) => is_string($cle), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<array<string, mixed>> */
    private function validerCoefficients(mixed $liste): array
    {
        if (! is_array($liste) || count($liste) > CatalogueSimulations::ELEMENTS_MAX) {
            throw ValidationException::withMessages(['coefficients' => 'Liste de coefficients attendue ('.CatalogueSimulations::ELEMENTS_MAX.' au plus).']);
        }
        $variables = VariableEconomique::query()->where('actif', true)->get()->keyBy('code');
        $valides = [];
        $erreurs = [];
        $paires = [];
        foreach (array_values($liste) as $i => $ligne) {
            $ligne = is_array($ligne) ? $ligne : [];
            $donnees = [
                'variable_source' => strtoupper(trim(is_scalar($ligne['variable_source'] ?? null) ? (string) $ligne['variable_source'] : '')),
                'variable_cible' => strtoupper(trim(is_scalar($ligne['variable_cible'] ?? null) ? (string) $ligne['variable_cible'] : '')),
                'type' => is_scalar($ligne['type'] ?? null) ? strtoupper((string) $ligne['type']) : '',
                'valeur' => CatalogueSimulations::nombre($ligne['valeur'] ?? null),
                'retard' => $ligne['retard'] ?? 0,
                'justification' => is_scalar($ligne['justification'] ?? null) && trim((string) $ligne['justification']) !== '' ? trim((string) $ligne['justification']) : null,
                'origine' => is_scalar($ligne['origine'] ?? null) && trim((string) $ligne['origine']) !== '' ? trim((string) $ligne['origine']) : null,
                'statut' => is_scalar($ligne['statut'] ?? null) ? strtoupper((string) $ligne['statut']) : 'PROVISOIRE',
            ];
            $v = Validator::make($donnees, [
                'variable_source' => ['required', Rule::in($variables->keys()->all())],
                'variable_cible' => ['required', Rule::in($variables->keys()->all()), 'different:variable_source'],
                'type' => ['required', Rule::in(array_keys(MoteurSimulation::TYPES))],
                'valeur' => ['required', 'numeric', 'between:-1000000,1000000'],
                'retard' => ['integer', 'between:0,10'],
                'justification' => ['nullable', 'string', 'max:2000'],
                'origine' => ['nullable', 'string', 'max:500'],
                'statut' => [Rule::in(Coefficient::STATUTS)],
            ], [
                'variable_source.in' => 'Variable source inconnue du catalogue.',
                'variable_cible.in' => 'Variable cible inconnue du catalogue.',
                'variable_cible.different' => 'Une variable ne peut pas agir sur elle-même.',
                'type.in' => 'Type attendu : élasticité, sensibilité, multiplicateur ou coefficient direct.',
                'valeur.numeric' => 'La valeur du coefficient doit être un nombre.',
                'retard.between' => 'Le retard va de 0 à 10 ans.',
            ]);
            if ($v->fails()) {
                foreach ($v->errors()->toArray() as $champ => $messages) {
                    $erreurs["coefficients.{$i}.{$champ}"] = $messages;
                }

                continue;
            }
            $source = $variables->get($donnees['variable_source']);
            $cible = $variables->get($donnees['variable_cible']);
            if (! $source instanceof VariableEconomique || ! $cible instanceof VariableEconomique) {
                continue;
            }
            $paire = $source->code.'>'.$cible->code;
            if (isset($paires[$paire])) {
                $erreurs["coefficients.{$i}.variable_cible"] = ['Ce couple de variables a déjà un coefficient dans le modèle.'];

                continue;
            }
            $paires[$paire] = true;
            if ($donnees['type'] === 'MULTIPLICATEUR' && $source->unite !== $cible->unite) {
                $erreurs["coefficients.{$i}.type"] = ['Un multiplicateur relie deux variables de même unité ; utilisez un coefficient direct.'];

                continue;
            }
            $valides[] = [
                'variable_source_id' => $source->id,
                'variable_cible_id' => $cible->id,
                'type' => $donnees['type'],
                'valeur' => $donnees['valeur'],
                'retard' => (int) (is_numeric($donnees['retard']) ? $donnees['retard'] : 0),
                'justification' => $donnees['justification'],
                'source' => $donnees['origine'],
                'statut' => $donnees['statut'],
                '_source' => $source->code,
                '_cible' => $cible->code,
            ];
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }
        try {
            MoteurSimulation::ordre(array_map(fn (array $c) => [
                'source' => $c['_source'], 'cible' => $c['_cible'], 'type' => $c['type'], 'valeur' => (float) $c['valeur'], 'retard' => $c['retard'],
            ], $valides));
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['coefficients' => $e->getMessage()]);
        }

        return array_map(fn (array $c) => array_diff_key($c, ['_source' => 0, '_cible' => 0]), $valides);
    }

    /** @param  list<array<string, mixed>>  $coefficients */
    private function remplacer(ModeleSimulation $modele, array $coefficients): void
    {
        $modele->coefficients()->delete();
        foreach ($coefficients as $c) {
            $coefficient = new Coefficient($c);
            $coefficient->uuid = (string) Str::uuid();
            $coefficient->modele_id = $modele->id;
            $coefficient->save();
        }
    }
}
