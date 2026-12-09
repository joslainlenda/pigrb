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
    public function regles(string $p = 'demande'): array
    {
        $nomPropre = ['required', 'string', 'min:2', 'max:100', 'regex:'.self::NOM_PROPRE];
        $telephone = function (string $attribut, mixed $valeur, Closure $echec): void {
            if (! is_string($valeur) || Telephone::normaliser($valeur) === null) {
                $echec('Le numéro de téléphone doit être congolais (+243 suivi de 9 chiffres).');
            }
        };
        $date = ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'];

        return [
            $p => ['required', 'array'],
            $p.'.identite' => ['required', 'array'],
            $p.'.identite.nom' => $nomPropre,
            $p.'.identite.postnom' => $nomPropre,
            $p.'.identite.prenom' => $nomPropre,
            $p.'.identite.sexe' => ['required', Rule::in(['M', 'F'])],
            $p.'.identite.date_naissance' => ['required', 'date_format:Y-m-d', 'after:1930-01-01', 'before:-16 years'],
            $p.'.identite.ville_naissance' => ['nullable', 'string', 'max:100'],
            $p.'.identite.pays_naissance' => ['nullable', 'string', 'max:100'],
            $p.'.identite.telephone' => ['required', 'string', 'max:30', $telephone],
            $p.'.identite.email' => ['required', 'string', 'email', 'max:254'],
            $p.'.identite.adresse' => ['nullable', 'string', 'max:500'],

            $p.'.administratif' => ['required', 'array'],
            $p.'.administratif.matricule' => ['required', 'string', 'max:20', function (string $a, mixed $valeur, Closure $echec): void {
                if (! is_string($valeur) || (strtoupper(trim($valeur)) !== 'N.U' && Matricule::normaliser($valeur) === null)) {
                    $echec('Le matricule compte 6 ou 7 chiffres, ou « N.U » si vous n\'en avez pas.');
                }
            }],
            $p.'.administratif.bureau_uuid' => ['required', 'uuid'],
            $p.'.administratif.date_arrete_admission' => $date,
            $p.'.administratif.grade_engagement_code' => ['nullable', 'string', Rule::in($this->codes('grade'))],
            $p.'.administratif.reference_arrete_admission' => ['nullable', 'string', 'max:255'],
            $p.'.administratif.grade_actuel_code' => ['nullable', 'string', Rule::in($this->codes('grade'))],
            $p.'.administratif.reference_avancement_grade' => ['nullable', 'string', 'max:255'],
            $p.'.administratif.reference_commission_affectation' => ['nullable', 'string', 'max:255'],
            $p.'.administratif.date_commission_affectation' => $date,

            $p.'.formation' => ['required', 'array'],
            $p.'.formation.niveau_etudes_code' => ['nullable', 'string', Rule::in($this->codes('niveau_etudes'))],
            $p.'.formation.domaine_etudes' => ['nullable', 'string', 'max:255'],
            $p.'.formation.formation_complementaire' => ['nullable', 'string', 'max:500'],
            $p.'.formation.besoin_formation' => ['sometimes', 'boolean'],
            $p.'.formation.domaine_formation_souhaite' => ['nullable', 'string', 'max:255', 'required_if_accepted:'.$p.'.formation.besoin_formation'],

            $p.'.remuneration' => ['present', 'array'],
            $p.'.remuneration.*' => ['array'],
            $p.'.remuneration.*.type_code' => ['required', 'string', 'distinct', Rule::in($this->codes('type_element_remuneration'))],
            $p.'.remuneration.*.percu' => ['required', 'boolean'],

            $p.'.comptes_bancaires' => ['sometimes', 'array', 'max:5'],
            $p.'.comptes_bancaires.*' => ['array'],
            $p.'.comptes_bancaires.*.banque_code' => ['required', 'string', Rule::in($this->codes('banque'))],
            $p.'.comptes_bancaires.*.numero' => ['required', 'string', 'min:5', 'max:34', 'regex:/^[A-Za-z0-9 -]+$/'],
            $p.'.comptes_bancaires.*.principal' => ['sometimes', 'boolean'],

            $p.'.famille' => ['required', 'array'],
            $p.'.famille.etat_civil_code' => ['required', 'string', Rule::in($this->codes('etat_civil'))],
            $p.'.famille.nom_conjoint' => ['nullable', 'string', 'max:200'],
            $p.'.famille.contact_famille' => ['nullable', 'string', 'max:30', $telephone],
            $p.'.famille.nombre_enfants' => ['required', 'integer', 'min:0', 'max:30'],
            $p.'.famille.enfants' => ['sometimes', 'array', 'max:30'],
            $p.'.famille.enfants.*' => ['array'],
            $p.'.famille.enfants.*.nom_complet' => ['required', 'string', 'max:200'],
            $p.'.famille.enfants.*.date_naissance' => $date,

            $p.'.position' => ['required', 'array'],
            $p.'.position.position_administrative_code' => ['required', 'string', Rule::in($this->codes('position_administrative'))],
            $p.'.position.reference_arrete_transfert' => ['nullable', 'string', 'max:255'],
            $p.'.position.date_arrete_transfert' => $date,

            $p.'.confirmation_exactitude' => ['accepted'],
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
        /** @var array<string, mixed> $administratif */
        $administratif = $d['administratif'];
        $bureau = $this->bureau(self::chaine($administratif['bureau_uuid']));
        assert($bureau !== null);

        /** @var list<array<string, mixed>> $remuneration */
        $remuneration = $d['remuneration'] ?? [];
        /** @var list<array<string, mixed>> $comptes */
        $comptes = $d['comptes_bancaires'] ?? [];

        $donnees = [
            ...$this->normaliserBlocs($d, ['identite', 'administratif', 'formation']),
            'remuneration' => array_map(fn (array $r) => [
                'type_code' => $r['type_code'],
                'percu' => filter_var($r['percu'], FILTER_VALIDATE_BOOLEAN),
            ], $remuneration),
            // Le numéro de compte n'est jamais stocké en clair.
            'comptes_bancaires' => array_map(function (array $c) use ($comptes): array {
                $numero = self::numeroCompte($c['numero'] ?? '');

                return [
                    'banque_code' => $c['banque_code'],
                    'numero_chiffre' => Crypt::encryptString($numero),
                    'numero_fin' => substr($numero, -4),
                    'principal' => count($comptes) === 1 || filter_var($c['principal'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ];
            }, $comptes),
            ...$this->normaliserBlocs($d, ['famille', 'position']),
            'confirmation_exactitude' => true,
        ];

        return ['donnees' => $donnees, 'bureau' => $bureau];
    }

    /** Numéro de compte sans espaces ni tirets, en majuscules. */
    public static function numeroCompte(mixed $saisie): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', self::chaine($saisie)) ?? '');
    }

    /**
     * Normalise les blocs demandés d'une saisie déjà validée (noms en majuscules, prénom en
     * capitales initiales, téléphone +243…, matricule en chiffres ou nul pour N.U).
     * Partagé avec la fiche agent.
     *
     * @param  array<string, mixed>  $d
     * @param  list<string>  $blocs
     * @return array<string, array<string, mixed>>
     */
    public function normaliserBlocs(array $d, array $blocs): array
    {
        $texte = fn (mixed $v): ?string => is_string($v) && trim($v) !== '' ? trim(preg_replace('/\s+/u', ' ', $v) ?? $v) : null;
        $nom = fn (mixed $v): string => mb_strtoupper((string) $texte($v));
        $bloc = fn (string $cle): array => is_array($d[$cle] ?? null) ? $d[$cle] : [];
        $resultat = [];

        if (in_array('identite', $blocs, true)) {
            $identite = $bloc('identite');
            $resultat['identite'] = [
                'nom' => $nom($identite['nom'] ?? null),
                'postnom' => $nom($identite['postnom'] ?? null),
                'prenom' => mb_convert_case((string) $texte($identite['prenom'] ?? null), MB_CASE_TITLE),
                'sexe' => $identite['sexe'] ?? null,
                'date_naissance' => $identite['date_naissance'] ?? null,
                'ville_naissance' => $texte($identite['ville_naissance'] ?? null),
                'pays_naissance' => $texte($identite['pays_naissance'] ?? null),
                'telephone' => Telephone::normaliser(self::chaine($identite['telephone'] ?? '')),
                'email' => mb_strtolower(trim(self::chaine($identite['email'] ?? ''))),
                'adresse' => $texte($identite['adresse'] ?? null),
            ];
        }

        if (in_array('administratif', $blocs, true)) {
            $administratif = $bloc('administratif');
            $matricule = strtoupper(trim(self::chaine($administratif['matricule'] ?? ''))) === 'N.U'
                ? null : Matricule::normaliser(self::chaine($administratif['matricule'] ?? ''));
            $bureau = isset($administratif['bureau_uuid']) ? $this->bureau(self::chaine($administratif['bureau_uuid'])) : null;
            $resultat['administratif'] = [
                'matricule' => $matricule,
                'matricule_statut' => $matricule === null ? 'NON_ATTRIBUE' : 'ATTRIBUE',
                'bureau_uuid' => $bureau?->uuid,
                'date_arrete_admission' => $administratif['date_arrete_admission'] ?? null,
                'grade_engagement_code' => $administratif['grade_engagement_code'] ?? null,
                'reference_arrete_admission' => $texte($administratif['reference_arrete_admission'] ?? null),
                'grade_actuel_code' => $administratif['grade_actuel_code'] ?? null,
                'reference_avancement_grade' => $texte($administratif['reference_avancement_grade'] ?? null),
                'reference_commission_affectation' => $texte($administratif['reference_commission_affectation'] ?? null),
                'date_commission_affectation' => $administratif['date_commission_affectation'] ?? null,
            ];
        }

        if (in_array('formation', $blocs, true)) {
            $formation = $bloc('formation');
            $besoin = filter_var($formation['besoin_formation'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $resultat['formation'] = [
                'niveau_etudes_code' => $formation['niveau_etudes_code'] ?? null,
                'domaine_etudes' => $texte($formation['domaine_etudes'] ?? null),
                'formation_complementaire' => $texte($formation['formation_complementaire'] ?? null),
                'besoin_formation' => $besoin,
                'domaine_formation_souhaite' => $besoin ? $texte($formation['domaine_formation_souhaite'] ?? null) : null,
            ];
        }

        if (in_array('famille', $blocs, true)) {
            $famille = $bloc('famille');
            $etatCivil = self::chaine($famille['etat_civil_code'] ?? '');
            /** @var list<array<string, mixed>> $enfants */
            $enfants = is_array($famille['enfants'] ?? null) ? $famille['enfants'] : [];
            $resultat['famille'] = [
                'etat_civil_code' => $etatCivil,
                'nom_conjoint' => in_array($etatCivil, $this->codes('etat_civil', 'exige_conjoint'), true)
                    ? $texte($famille['nom_conjoint'] ?? null) : null,
                'contact_famille' => is_string($famille['contact_famille'] ?? null) && trim($famille['contact_famille']) !== ''
                    ? Telephone::normaliser($famille['contact_famille']) : null,
                'nombre_enfants' => self::entier($famille['nombre_enfants'] ?? 0),
                'enfants' => array_map(fn (array $e) => [
                    'nom_complet' => $texte($e['nom_complet'] ?? null),
                    'date_naissance' => $e['date_naissance'] ?? null,
                ], $enfants),
            ];
        }

        if (in_array('position', $blocs, true)) {
            $position = $bloc('position');
            $resultat['position'] = [
                'position_administrative_code' => $position['position_administrative_code'] ?? null,
                'reference_arrete_transfert' => $texte($position['reference_arrete_transfert'] ?? null),
                'date_arrete_transfert' => $position['date_arrete_transfert'] ?? null,
            ];
        }

        return $resultat;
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
    public function messages(string $p = 'demande'): array
    {
        $lettres = 'Lettres, espaces, apostrophes et traits d\'union seulement.';

        return [
            $p.'.identite.nom.regex' => $lettres,
            $p.'.identite.postnom.regex' => $lettres,
            $p.'.identite.prenom.regex' => $lettres,
            $p.'.identite.date_naissance.before' => 'L\'agent doit avoir au moins 16 ans.',
            $p.'.identite.date_naissance.after' => 'La date de naissance est invraisemblable.',
            $p.'.formation.domaine_formation_souhaite.required_if_accepted' => 'Précisez le domaine de formation souhaité.',
            $p.'.comptes_bancaires.*.numero.regex' => 'Le numéro de compte ne contient que des lettres, des chiffres et des espaces.',
            $p.'.confirmation_exactitude.accepted' => 'Vous devez certifier l\'exactitude des informations.',
        ];
    }

    /** @return array<string, string> */
    public function noms(string $p = 'demande'): array
    {
        return [
            $p.'.identite.nom' => 'nom',
            $p.'.identite.postnom' => 'postnom',
            $p.'.identite.prenom' => 'prénom',
            $p.'.identite.sexe' => 'sexe',
            $p.'.identite.date_naissance' => 'date de naissance',
            $p.'.identite.telephone' => 'téléphone',
            $p.'.identite.email' => 'adresse électronique',
            $p.'.administratif.matricule' => 'matricule',
            $p.'.administratif.bureau_uuid' => 'bureau',
            $p.'.formation.domaine_formation_souhaite' => 'domaine de formation souhaité',
            $p.'.famille.etat_civil_code' => 'état civil',
            $p.'.famille.nombre_enfants' => 'nombre d\'enfants',
            $p.'.position.position_administrative_code' => 'position administrative',
            $p.'.confirmation_exactitude' => 'confirmation',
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
