<?php

namespace App\Modules\Noyau\Agents;

use App\Modules\Noyau\Demandes\SaisieDemande;
use App\Modules\Noyau\Demandes\Telephone;
use App\Modules\Noyau\Models\Agent;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as Validation;

/**
 * Validation des saisies de la fiche agent (schémas AgentSaisie, Famille, CompteBancaireSaisie et
 * éléments de rémunération). Les règles sont celles du formulaire public (SaisieDemande), pour
 * qu'un agent saisi par la RH et un agent venu d'une demande respectent les mêmes formats.
 * Les erreurs portent le chemin du champ dans le corps envoyé (« identite.nom »).
 */
final class SaisieAgent
{
    private const BLOCS = ['identite', 'administratif', 'formation', 'position'];

    public function __construct(private readonly SaisieDemande $saisie) {}

    /**
     * Blocs de la fiche, normalisés. En création, identité, administratif (avec le bureau
     * d'affectation) et position sont exigés ; en modification, seuls les blocs envoyés
     * sont validés, chacun en entier.
     *
     * @param  array<mixed>  $saisie
     * @return array<string, array<string, mixed>>
     */
    public function fiche(array $saisie, bool $creation): array
    {
        $regles = ['agent' => ['required', 'array']];
        foreach ($this->saisie->regles('agent') as $champ => $regle) {
            $bloc = explode('.', $champ)[1] ?? null;
            // En modification, un bloc absent n'est pas validé (ses champs imbriqués seraient exigés).
            if (in_array($bloc, self::BLOCS, true) && ($creation || array_key_exists($bloc, $saisie))) {
                $regles[$champ] = $regle;
            }
        }
        foreach (self::BLOCS as $bloc) {
            $obligatoire = $creation && $bloc !== 'formation';
            $regles['agent.'.$bloc] = [$obligatoire ? 'required' : 'sometimes', 'array'];
        }
        // La RH peut enregistrer un agent sans téléphone ni courriel connus.
        $regles['agent.identite.telephone'] = ['nullable', 'string', 'max:30', $this->telephone()];
        $regles['agent.identite.email'] = ['nullable', 'string', 'email', 'max:254'];
        $regles['agent.administratif.bureau_uuid'] = $creation ? ['required', 'uuid'] : ['prohibited'];
        if (! $creation && ! array_key_exists('identite', $saisie)) {
            unset($regles['agent.identite.telephone'], $regles['agent.identite.email']);
        }

        $valide = $this->valider(['agent' => $saisie], $regles, ['agent.administratif.bureau_uuid.prohibited' => 'Changez l\'affectation par une nouvelle affectation datée.']);
        /** @var array<string, mixed> $agent */
        $agent = $valide['agent'];
        $blocs = array_values(array_filter(self::BLOCS, fn (string $b) => array_key_exists($b, $agent)));
        $fiche = $this->saisie->normaliserBlocs($agent, $blocs);

        if ($creation && ($fiche['administratif']['bureau_uuid'] ?? null) === null) {
            throw ValidationException::withMessages(['administratif.bureau_uuid' => 'Choisissez un bureau de la DEAMB.']);
        }
        if (isset($fiche['identite'])) {
            $fiche['identite']['email'] = ($fiche['identite']['email'] ?? '') === '' ? null : $fiche['identite']['email'];
        }

        return $fiche;
    }

    /**
     * @param  array<mixed>  $saisie
     * @return array{etat_civil_id: int, nom_conjoint: string|null, contact_famille: string|null, nombre_enfants: int, enfants: list<array{nom_complet: string, date_naissance: string|null}>}
     */
    public function famille(array $saisie): array
    {
        $regles = Arr::where($this->saisie->regles('agent'), fn ($r, string $champ) => str_starts_with($champ, 'agent.famille'));
        $this->valider(['agent' => ['famille' => $saisie]], $regles, [], function (Validation $v) use ($saisie): void {
            $etatCivil = $saisie['etat_civil_code'] ?? null;
            $conjoint = $saisie['nom_conjoint'] ?? null;
            if (is_string($etatCivil) && in_array($etatCivil, $this->saisie->codes('etat_civil', 'exige_conjoint'), true)
                && (! is_string($conjoint) || trim($conjoint) === '')) {
                $v->errors()->add('agent.famille.nom_conjoint', 'Le nom du conjoint est obligatoire pour une personne mariée.');
            }
            $enfants = $saisie['enfants'] ?? [];
            $nombre = $saisie['nombre_enfants'] ?? null;
            if (is_array($enfants) && is_numeric($nombre) && count($enfants) > (int) $nombre) {
                $v->errors()->add('agent.famille.enfants', 'La liste compte plus d\'enfants que le nombre déclaré.');
            }
        }, 'agent.famille.');

        /** @var array{etat_civil_code: string, nom_conjoint: string|null, contact_famille: string|null, nombre_enfants: int, enfants: list<array{nom_complet: string|null, date_naissance: string|null}>} $famille */
        $famille = $this->saisie->normaliserBlocs(['famille' => $saisie], ['famille'])['famille'];

        return [
            'etat_civil_id' => $this->id('etat_civil', $famille['etat_civil_code']),
            'nom_conjoint' => $famille['nom_conjoint'],
            'contact_famille' => $famille['contact_famille'],
            'nombre_enfants' => $famille['nombre_enfants'],
            'enfants' => array_map(fn (array $e) => [
                'nom_complet' => (string) $e['nom_complet'],
                'date_naissance' => $e['date_naissance'],
            ], $famille['enfants']),
        ];
    }

    /**
     * @param  array<mixed>  $saisie
     * @return list<array{type_id: int, percu: bool, date_effet: string|null}>
     */
    public function remuneration(array $saisie): array
    {
        $valide = $this->valider(['elements' => $saisie], [
            'elements' => ['required', 'array', 'list', 'min:1'],
            'elements.*' => ['array'],
            'elements.*.type_code' => ['required', 'string', 'distinct', Rule::in($this->saisie->codes('type_element_remuneration'))],
            'elements.*.percu' => ['required', 'boolean'],
            'elements.*.date_effet' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [], null, 'elements.');

        /** @var list<array{type_code: string, percu: mixed, date_effet?: string|null}> $elements */
        $elements = $valide['elements'];

        return array_map(fn (array $e) => [
            'type_id' => $this->id('type_element_remuneration', $e['type_code']),
            'percu' => filter_var($e['percu'], FILTER_VALIDATE_BOOLEAN),
            'date_effet' => $e['date_effet'] ?? null,
        ], $elements);
    }

    /**
     * @param  array<mixed>  $saisie
     * @return array{banque_id: int, numero: string, principal: bool}
     */
    public function compte(array $saisie): array
    {
        $valide = $this->valider($saisie, [
            'banque_code' => ['required', 'string', Rule::in($this->saisie->codes('banque'))],
            'numero' => ['required', 'string', 'min:5', 'max:34', 'regex:/^[A-Za-z0-9 -]+$/'],
            'principal' => ['sometimes', 'boolean'],
        ], ['numero.regex' => 'Le numéro ne contient que des lettres, des chiffres, des espaces et des tirets.']);

        return [
            'banque_id' => $this->id('banque', is_string($valide['banque_code']) ? $valide['banque_code'] : ''),
            'numero' => SaisieDemande::numeroCompte($valide['numero']),
            'principal' => filter_var($valide['principal'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * Valide puis renvoie les erreurs sous le chemin du corps envoyé (sans le préfixe interne).
     *
     * @param  array<mixed>  $donnees
     * @param  array<string, mixed>  $regles
     * @param  array<string, string>  $messages
     * @return array<string, mixed>
     */
    private function valider(array $donnees, array $regles, array $messages = [], ?Closure $apres = null, string $prefixe = 'agent.'): array
    {
        $validation = Validator::make($donnees, $regles,
            [...$this->saisie->messages('agent'), ...$messages], $this->saisie->noms('agent'));
        if ($apres !== null) {
            $validation->after($apres);
        }

        try {
            /** @var array<string, mixed> $valide */
            $valide = $validation->validate();

            return $valide;
        } catch (ValidationException $e) {
            $erreurs = [];
            foreach ($e->errors() as $champ => $liste) {
                $cle = str_starts_with($champ, $prefixe) ? substr($champ, strlen($prefixe)) : $champ;
                $erreurs[$cle] = $liste;
            }
            throw ValidationException::withMessages($erreurs);
        }
    }

    private function telephone(): Closure
    {
        return function (string $attribut, mixed $valeur, Closure $echec): void {
            if (! is_string($valeur) || Telephone::normaliser($valeur) === null) {
                $echec('Le numéro de téléphone doit être congolais (+243 suivi de 9 chiffres).');
            }
        };
    }

    private function id(string $table, string $code): int
    {
        return Agent::idDe($table, $code) ?? throw ValidationException::withMessages([$table => 'Valeur inconnue.']);
    }
}
