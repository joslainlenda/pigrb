<?php

namespace App\Modules\Noyau\Demandes;

use App\Modules\Noyau\Enums\TypeStructure;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Noyau\Support\Matricule;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as Validation;

/**
 * Validation et normalisation d'une saisie du formulaire public (schéma DemandeSaisie).
 * Les erreurs portent le chemin complet du champ (« demande.identite.nom »).
 */
final class SaisieDemande
{
    private const NOM_PROPRE = "/^[A-Za-zÀ-ÖØ-öø-ÿ' -]+$/u";

    /** @var array<string, list<string>> */
    private array $actifs = [];

    /**
     * @param  array<mixed>  $saisie
     * @return array{donnees: array<string, mixed>, bureau: Structure}
     */
    public function valider(array $saisie): array
    {
        $validation = Validator::make(['demande' => $saisie], $this->regles(), $this->messages(), $this->noms());
        $validation->after(fn (Validation $v) => $this->coherence($v));

        /** @var array{demande: array<string, mixed>} $valide */
        $valide = $validation->validate();

        return $this->normaliser($valide['demande']);
    }

    /**
     * Colonnes de la demande tirées des données normalisées : copies indexées (recherche, doublons).
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    public static function colonnes(array $donnees, Structure $bureau): array
    {
        return [
            'donnees' => $donnees,
            'nom' => data_get($donnees, 'identite.nom'),
            'postnom' => data_get($donnees, 'identite.postnom'),
            'prenom' => data_get($donnees, 'identite.prenom'),
            'date_naissance' => data_get($donnees, 'identite.date_naissance'),
            'matricule' => data_get($donnees, 'administratif.matricule'),
            'telephone' => data_get($donnees, 'identite.telephone'),
            'email' => data_get($donnees, 'identite.email'),
            'bureau_id' => $bureau->id,
        ];
    }

    /** @return array<string, mixed> */
    private function regles(): array
    {
        $nomPropre = ['required', 'string', 'min:2', 'max:100', 'regex:'.self::NOM_PROPRE];
        $telephone = function (string $attribut, mixed $valeur, Closure $echec): void {
            if (! is_string($valeur) || Telephone::normaliser($valeur) === null) {
                $echec('Le numéro de téléphone doit être congolais (+243 suivi de 9 chiffres).');
            }
        };
        $date = ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'];

        return [
            'demande' => ['required', 'array'],
            'demande.identite' => ['required', 'array'],
            'demande.identite.nom' => $nomPropre,
            'demande.identite.postnom' => $nomPropre,
            'demande.identite.prenom' => $nomPropre,
            'demande.identite.sexe' => ['required', Rule::in(['M', 'F'])],
            'demande.identite.date_naissance' => ['required', 'date_format:Y-m-d', 'after:1930-01-01', 'before:-16 years'],
            'demande.identite.ville_naissance' => ['nullable', 'string', 'max:100'],
            'demande.identite.pays_naissance' => ['nullable', 'string', 'max:100'],
            'demande.identite.telephone' => ['required', 'string', 'max:30', $telephone],
            'demande.identite.email' => ['required', 'string', 'email', 'max:254'],
            'demande.identite.adresse' => ['nullable', 'string', 'max:500'],

            'demande.administratif' => ['required', 'array'],
            'demande.administratif.matricule' => ['required', 'string', 'max:20', function (string $a, mixed $valeur, Closure $echec): void {
                if (! is_string($valeur) || (strtoupper(trim($valeur)) !== 'N.U' && Matricule::normaliser($valeur) === null)) {
                    $echec('Le matricule compte 6 ou 7 chiffres, ou « N.U » si vous n\'en avez pas.');
                }
            }],
            'demande.administratif.bureau_uuid' => ['required', 'uuid'],
            'demande.administratif.date_arrete_admission' => $date,
            'demande.administratif.grade_engagement_code' => ['nullable', 'string', Rule::in($this->codes('grade'))],
            'demande.administratif.reference_arrete_admission' => ['nullable', 'string', 'max:255'],
            'demande.administratif.grade_actuel_code' => ['nullable', 'string', Rule::in($this->codes('grade'))],
            'demande.administratif.reference_avancement_grade' => ['nullable', 'string', 'max:255'],
            'demande.administratif.reference_commission_affectation' => ['nullable', 'string', 'max:255'],
            'demande.administratif.date_commission_affectation' => $date,

            'demande.formation' => ['required', 'array'],
            'demande.formation.niveau_etudes_code' => ['nullable', 'string', Rule::in($this->codes('niveau_etudes'))],
            'demande.formation.domaine_etudes' => ['nullable', 'string', 'max:255'],
            'demande.formation.formation_complementaire' => ['nullable', 'string', 'max:500'],
            'demande.formation.besoin_formation' => ['sometimes', 'boolean'],
            'demande.formation.domaine_formation_souhaite' => ['nullable', 'string', 'max:255', 'required_if_accepted:demande.formation.besoin_formation'],

            'demande.remuneration' => ['present', 'array'],
            'demande.remuneration.*' => ['array'],
            'demande.remuneration.*.type_code' => ['required', 'string', 'distinct', Rule::in($this->codes('type_element_remuneration'))],
            'demande.remuneration.*.percu' => ['required', 'boolean'],

            'demande.comptes_bancaires' => ['sometimes', 'array', 'max:5'],
            'demande.comptes_bancaires.*' => ['array'],
            'demande.comptes_bancaires.*.banque_code' => ['required', 'string', Rule::in($this->codes('banque'))],
            'demande.comptes_bancaires.*.numero' => ['required', 'string', 'min:5', 'max:34', 'regex:/^[A-Za-z0-9 -]+$/'],
            'demande.comptes_bancaires.*.principal' => ['sometimes', 'boolean'],

            'demande.famille' => ['required', 'array'],
            'demande.famille.etat_civil_code' => ['required', 'string', Rule::in($this->codes('etat_civil'))],
            'demande.famille.nom_conjoint' => ['nullable', 'string', 'max:200'],
            'demande.famille.contact_famille' => ['nullable', 'string', 'max:30', $telephone],
            'demande.famille.nombre_enfants' => ['required', 'integer', 'min:0', 'max:30'],
            'demande.famille.enfants' => ['sometimes', 'array', 'max:30'],
            'demande.famille.enfants.*' => ['array'],
            'demande.famille.enfants.*.nom_complet' => ['required', 'string', 'max:200'],
            'demande.famille.enfants.*.date_naissance' => $date,

            'demande.position' => ['required', 'array'],
            'demande.position.position_administrative_code' => ['required', 'string', Rule::in($this->codes('position_administrative'))],
            'demande.position.reference_arrete_transfert' => ['nullable', 'string', 'max:255'],
            'demande.position.date_arrete_transfert' => $date,

            'demande.confirmation_exactitude' => ['accepted'],
        ];
    }

    /** Règles qui croisent plusieurs champs ou la base. */
    private function coherence(Validation $v): void
    {
        $d = $v->getData();
        $demande = is_array($d['demande'] ?? null) ? $d['demande'] : [];

        $bureauUuid = Arr::get($demande, 'administratif.bureau_uuid');
        if (is_string($bureauUuid) && $this->bureau($bureauUuid) === null) {
            $v->errors()->add('demande.administratif.bureau_uuid', 'Choisissez un bureau de la DEAMB.');
        }

        $etatCivil = Arr::get($demande, 'famille.etat_civil_code');
        $conjoint = Arr::get($demande, 'famille.nom_conjoint');
        if (is_string($etatCivil) && in_array($etatCivil, $this->codes('etat_civil', 'exige_conjoint'), true)
            && (! is_string($conjoint) || trim($conjoint) === '')) {
            $v->errors()->add('demande.famille.nom_conjoint', 'Le nom du conjoint est obligatoire pour une personne mariée.');
        }

        $enfants = Arr::get($demande, 'famille.enfants');
        $nombre = Arr::get($demande, 'famille.nombre_enfants');
        if (is_array($enfants) && is_numeric($nombre) && count($enfants) > (int) $nombre) {
            $v->errors()->add('demande.famille.enfants', 'La liste compte plus d\'enfants que le nombre déclaré.');
        }

        // Une réponse (perçu ou non) pour chaque type de rémunération actif.
        $reponses = Arr::get($demande, 'remuneration');
        $reponses = is_array($reponses) ? $reponses : [];
        $repondus = array_values(array_filter(array_map(fn ($r) => is_array($r) && is_string($r['type_code'] ?? null) ? $r['type_code'] : null, $reponses)));
        $manquants = array_diff($this->codes('type_element_remuneration'), $repondus);
        if ($manquants !== []) {
            $v->errors()->add('demande.remuneration', 'Répondez à chaque question sur la rémunération ('.implode(', ', $manquants).').');
        }

        $versesSurCompte = array_filter($reponses, fn ($r) => is_array($r)
            && filter_var($r['percu'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && in_array($r['type_code'] ?? null, $this->codes('type_element_remuneration', 'exige_compte'), true));
        $comptes = Arr::get($demande, 'comptes_bancaires');
        if ($versesSurCompte !== [] && (! is_array($comptes) || $comptes === [])) {
            $v->errors()->add('demande.comptes_bancaires', 'Indiquez au moins un compte bancaire : un élément perçu y est versé.');
        }
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array{donnees: array<string, mixed>, bureau: Structure}
     */
    private function normaliser(array $d): array
    {
        $texte = fn (mixed $v): ?string => is_string($v) && trim($v) !== '' ? trim(preg_replace('/\s+/u', ' ', $v) ?? $v) : null;
        $nom = fn (mixed $v): string => mb_strtoupper((string) $texte($v));

        /** @var array<string, mixed> $identite */
        $identite = $d['identite'];
        /** @var array<string, mixed> $administratif */
        $administratif = $d['administratif'];
        /** @var array<string, mixed> $formation */
        $formation = $d['formation'] ?? [];
        /** @var array<string, mixed> $famille */
        $famille = $d['famille'];
        /** @var array<string, mixed> $position */
        $position = $d['position'];

        $matricule = strtoupper(trim(self::chaine($administratif['matricule']))) === 'N.U'
            ? null : Matricule::normaliser(self::chaine($administratif['matricule']));
        $bureau = $this->bureau(self::chaine($administratif['bureau_uuid']));
        assert($bureau !== null);
        $besoin = filter_var($formation['besoin_formation'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $etatCivil = self::chaine($famille['etat_civil_code']);

        /** @var list<array<string, mixed>> $remuneration */
        $remuneration = $d['remuneration'] ?? [];
        /** @var list<array<string, mixed>> $comptes */
        $comptes = $d['comptes_bancaires'] ?? [];
        /** @var list<array<string, mixed>> $enfants */
        $enfants = $famille['enfants'] ?? [];

        $donnees = [
            'identite' => [
                'nom' => $nom($identite['nom']),
                'postnom' => $nom($identite['postnom']),
                'prenom' => mb_convert_case((string) $texte($identite['prenom']), MB_CASE_TITLE),
                'sexe' => $identite['sexe'],
                'date_naissance' => $identite['date_naissance'],
                'ville_naissance' => $texte($identite['ville_naissance'] ?? null),
                'pays_naissance' => $texte($identite['pays_naissance'] ?? null),
                'telephone' => Telephone::normaliser(self::chaine($identite['telephone'])),
                'email' => mb_strtolower(trim(self::chaine($identite['email']))),
                'adresse' => $texte($identite['adresse'] ?? null),
            ],
            'administratif' => [
                'matricule' => $matricule,
                'matricule_statut' => $matricule === null ? 'NON_ATTRIBUE' : 'ATTRIBUE',
                'bureau_uuid' => $bureau->uuid,
                'date_arrete_admission' => $administratif['date_arrete_admission'] ?? null,
                'grade_engagement_code' => $administratif['grade_engagement_code'] ?? null,
                'reference_arrete_admission' => $texte($administratif['reference_arrete_admission'] ?? null),
                'grade_actuel_code' => $administratif['grade_actuel_code'] ?? null,
                'reference_avancement_grade' => $texte($administratif['reference_avancement_grade'] ?? null),
                'reference_commission_affectation' => $texte($administratif['reference_commission_affectation'] ?? null),
                'date_commission_affectation' => $administratif['date_commission_affectation'] ?? null,
            ],
            'formation' => [
                'niveau_etudes_code' => $formation['niveau_etudes_code'] ?? null,
                'domaine_etudes' => $texte($formation['domaine_etudes'] ?? null),
                'formation_complementaire' => $texte($formation['formation_complementaire'] ?? null),
                'besoin_formation' => $besoin,
                'domaine_formation_souhaite' => $besoin ? $texte($formation['domaine_formation_souhaite'] ?? null) : null,
            ],
            'remuneration' => array_map(fn (array $r) => [
                'type_code' => $r['type_code'],
                'percu' => filter_var($r['percu'], FILTER_VALIDATE_BOOLEAN),
            ], $remuneration),
            // Le numéro de compte n'est jamais stocké en clair.
            'comptes_bancaires' => array_map(function (array $c) use ($comptes): array {
                $numero = strtoupper(preg_replace('/[\s-]+/', '', self::chaine($c['numero'])) ?? '');

                return [
                    'banque_code' => $c['banque_code'],
                    'numero_chiffre' => Crypt::encryptString($numero),
                    'numero_fin' => substr($numero, -4),
                    'principal' => count($comptes) === 1 || filter_var($c['principal'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ];
            }, $comptes),
            'famille' => [
                'etat_civil_code' => $etatCivil,
                'nom_conjoint' => in_array($etatCivil, $this->codes('etat_civil', 'exige_conjoint'), true)
                    ? $texte($famille['nom_conjoint'] ?? null) : null,
                'contact_famille' => is_string($famille['contact_famille'] ?? null) && trim($famille['contact_famille']) !== ''
                    ? Telephone::normaliser($famille['contact_famille']) : null,
                'nombre_enfants' => self::entier($famille['nombre_enfants']),
                'enfants' => array_map(fn (array $e) => [
                    'nom_complet' => $texte($e['nom_complet']),
                    'date_naissance' => $e['date_naissance'] ?? null,
                ], $enfants),
            ],
            'position' => [
                'position_administrative_code' => $position['position_administrative_code'],
                'reference_arrete_transfert' => $texte($position['reference_arrete_transfert'] ?? null),
                'date_arrete_transfert' => $position['date_arrete_transfert'] ?? null,
            ],
            'confirmation_exactitude' => true,
        ];

        return ['donnees' => $donnees, 'bureau' => $bureau];
    }

    private function bureau(string $uuid): ?Structure
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $uuid)) {
            return null;
        }
        $bureau = Structure::query()->where('uuid', $uuid)->where('type', TypeStructure::Bureau->value)->first();

        return $bureau !== null && $bureau->estActive() ? $bureau : null;
    }

    /**
     * Codes actifs d'un référentiel, éventuellement limités à ceux dont la colonne booléenne est vraie.
     *
     * @return list<string>
     */
    private function codes(string $table, ?string $drapeau = null): array
    {
        $cle = $table.'|'.$drapeau;
        if (! isset($this->actifs[$cle])) {
            $requete = ValeurReferentiel::de($table)->where('actif', true);
            if ($drapeau !== null) {
                $requete->where($drapeau, true);
            }
            /** @var list<string> $codes */
            $codes = $requete->orderBy('ordre')->pluck('code')->all();
            $this->actifs[$cle] = $codes;
        }

        return $this->actifs[$cle];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        $lettres = 'Lettres, espaces, apostrophes et traits d\'union seulement.';

        return [
            'demande.identite.nom.regex' => $lettres,
            'demande.identite.postnom.regex' => $lettres,
            'demande.identite.prenom.regex' => $lettres,
            'demande.identite.date_naissance.before' => 'L\'agent doit avoir au moins 16 ans.',
            'demande.identite.date_naissance.after' => 'La date de naissance est invraisemblable.',
            'demande.formation.domaine_formation_souhaite.required_if_accepted' => 'Précisez le domaine de formation souhaité.',
            'demande.comptes_bancaires.*.numero.regex' => 'Le numéro de compte ne contient que des lettres, des chiffres et des espaces.',
            'demande.confirmation_exactitude.accepted' => 'Vous devez certifier l\'exactitude des informations.',
        ];
    }

    /** @return array<string, string> */
    private function noms(): array
    {
        return [
            'demande.identite.nom' => 'nom',
            'demande.identite.postnom' => 'postnom',
            'demande.identite.prenom' => 'prénom',
            'demande.identite.sexe' => 'sexe',
            'demande.identite.date_naissance' => 'date de naissance',
            'demande.identite.telephone' => 'téléphone',
            'demande.identite.email' => 'adresse électronique',
            'demande.administratif.matricule' => 'matricule',
            'demande.administratif.bureau_uuid' => 'bureau',
            'demande.formation.domaine_formation_souhaite' => 'domaine de formation souhaité',
            'demande.famille.etat_civil_code' => 'état civil',
            'demande.famille.nombre_enfants' => 'nombre d\'enfants',
            'demande.position.position_administrative_code' => 'position administrative',
            'demande.confirmation_exactitude' => 'confirmation',
        ];
    }

    /** Valeur déjà validée, convertie sans perte. */
    private static function chaine(mixed $valeur): string
    {
        return is_scalar($valeur) ? (string) $valeur : '';
    }

    private static function entier(mixed $valeur): int
    {
        return is_numeric($valeur) ? (int) $valeur : 0;
    }
}
