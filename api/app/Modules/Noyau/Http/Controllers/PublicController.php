<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Demandes\DefiAntiRobot;
use App\Modules\Noyau\Demandes\DepotDocuments;
use App\Modules\Noyau\Demandes\NumeroSuivi;
use App\Modules\Noyau\Demandes\SaisieDemande;
use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Http\Resources\StructureResumeResource;
use App\Modules\Noyau\Http\Resources\ValeurReferentielResource;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Models\DemandeHistorique;
use App\Modules\Noyau\Models\DemandePiece;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Noyau\Structures\ArbreStructures;
use App\Support\Probleme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Formulaire public d'enregistrement, sans authentification. Une demande ne crée jamais
 * d'agent ni de compte : elle attend la décision d'un gestionnaire.
 */
class PublicController extends Controller
{
    public function __construct(
        private readonly DefiAntiRobot $defi,
        private readonly SaisieDemande $saisie,
        private readonly DepotDocuments $depot,
        private readonly Journal $journal,
    ) {}

    /** GET /public/referentiels : structures actives (sans les responsables) et listes actives. */
    public function referentiels(Request $request, ArbreStructures $arbre): JsonResponse
    {
        $structures = $arbre->toutes()->filter(fn (Structure $s) => $s->estActive());
        $construire = function (Structure $s) use (&$construire, $structures, $request): array {
            return (new StructureResumeResource($s))->resolve($request) + [
                'enfants' => $structures->where('parent_id', $s->id)->sortBy('code')
                    ->map(fn (Structure $e) => $construire($e))->values()->all(),
            ];
        };
        $racine = $structures->first(fn (Structure $s) => $s->parent_id === null);
        $actives = fn (string $table) => ValeurReferentielResource::collection(
            ValeurReferentiel::de($table)->where('actif', true)->orderBy('ordre')->orderBy('libelle')->get()
        )->resolve($request);

        return response()->json([
            'structures' => $racine ? $construire($racine) : null,
            'grades' => $actives('grade'),
            'niveaux_etudes' => $actives('niveau_etudes'),
            'etats_civils' => $actives('etat_civil'),
            'positions_administratives' => $actives('position_administrative'),
            'banques' => $actives('banque'),
            'types_remuneration' => $actives('type_element_remuneration'),
        ]);
    }

    /** GET /public/defi */
    public function defi(): JsonResponse
    {
        return response()->json($this->defi->emettre());
    }

    /** POST /public/demandes (multipart : demande en JSON, photo facultative). */
    public function soumettre(Request $request): JsonResponse
    {
        $cle = $request->header('Idempotency-Key');
        if (! is_string($cle) || ! Str::isUuid($cle)) {
            return Probleme::reponse(400, 'idempotence', 'Requête invalide', 'L\'en-tête Idempotency-Key (uuid) est obligatoire.');
        }
        $cle = strtolower($cle);

        // Renvoi après une coupure réseau : on rend la demande déjà créée, sans en créer une seconde.
        $existante = DemandeEnregistrement::query()->where('cle_idempotence', $cle)->first();
        if ($existante !== null) {
            return response()->json(['numero_suivi' => $existante->numero_suivi, 'statut' => $existante->statut->value], 201);
        }

        $cleIp = 'noyau:demande-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($cleIp, $this->limite('envois_par_heure_et_ip', 5))) {
            return $this->tropDEnvois(RateLimiter::availableIn($cleIp));
        }

        [$donnees, $bureau, $photo] = $this->recevoir($request);

        $telephone = data_get($donnees, 'identite.telephone');
        $telephone = is_string($telephone) ? $telephone : '';
        $cleTelephone = 'noyau:demande-tel:'.$telephone;
        if (RateLimiter::tooManyAttempts($cleTelephone, $this->limite('envois_par_jour_et_telephone', 3))) {
            return $this->tropDEnvois(RateLimiter::availableIn($cleTelephone));
        }

        $demande = DB::transaction(function () use ($donnees, $bureau, $photo, $cle): DemandeEnregistrement {
            $demande = DemandeEnregistrement::query()->create([
                'uuid' => (string) Str::uuid(),
                'numero_suivi' => NumeroSuivi::generer(),
                'statut' => StatutDemande::EnAttente,
                'cle_idempotence' => $cle,
                'soumise_le' => now(),
            ] + $this->colonnes($donnees, $bureau));

            $this->joindrePhoto($demande, $photo);
            DemandeHistorique::query()->create([
                'demande_id' => $demande->id,
                'statut_avant' => null,
                'statut_apres' => StatutDemande::EnAttente,
                'commentaire' => 'Demande soumise par le formulaire public.',
            ]);
            $this->journal->enregistrer('noyau.demande.soumettre', 'demande', $demande->uuid, null, [
                'numero_suivi' => $demande->numero_suivi,
                'bureau' => $bureau->code,
            ]);

            return $demande;
        });

        RateLimiter::hit($cleIp, 3600);
        RateLimiter::hit($cleTelephone, 86400);

        return response()->json(['numero_suivi' => $demande->numero_suivi, 'statut' => $demande->statut->value], 201);
    }

    /** POST /public/demandes/suivi : statut et motif seulement, aucune donnée personnelle. */
    public function suivi(Request $request): JsonResponse
    {
        $request->validate([
            'numero_suivi' => ['required', 'string', 'max:30'],
            'date_naissance' => ['required', 'date_format:Y-m-d'],
        ]);

        $demande = DemandeEnregistrement::query()
            ->where('numero_suivi', NumeroSuivi::normaliser($request->string('numero_suivi')->toString()))
            ->first();

        // Même réponse si le numéro est inconnu ou si la date ne correspond pas.
        if ($demande === null || $demande->date_naissance->toDateString() !== $request->string('date_naissance')->toString()) {
            return Probleme::reponse(404, 'introuvable', 'Ressource introuvable',
                'Aucune demande ne correspond à ce numéro de suivi et à cette date de naissance.');
        }

        $avecMotif = in_array($demande->statut, [StatutDemande::Rejetee, StatutDemande::ACompleter], true);

        return response()->json([
            'statut' => $demande->statut->value,
            'motif' => $avecMotif ? $demande->motif_decision : null,
            'mis_a_jour_le' => ($demande->modifie_le ?? $demande->soumise_le)->utc()->toIso8601ZuluString(),
        ]);
    }

    /** PUT /public/demandes/complement : la demande à compléter, avec le jeton reçu (20 jours, usage unique). */
    public function complement(Request $request): JsonResponse
    {
        $request->validate(['jeton' => ['required', 'string', 'max:200']]);

        $demande = DemandeEnregistrement::query()
            ->where('jeton_complement', hash('sha256', $request->string('jeton')->toString()))
            ->first();
        if ($demande === null || $demande->statut !== StatutDemande::ACompleter
            || $demande->jeton_complement_expire_le === null || $demande->jeton_complement_expire_le->isPast()) {
            return Probleme::reponse(410, 'jeton-expire', 'Ressource expirée',
                'Ce lien a expiré ou a déjà servi. Une demande incomplète est close après 20 jours ; vous pouvez en déposer une nouvelle.');
        }

        [$donnees, $bureau, $photo] = $this->recevoir($request);

        DB::transaction(function () use ($demande, $donnees, $bureau, $photo): void {
            $demande->fill($this->colonnes($donnees, $bureau) + [
                'statut' => StatutDemande::EnAttente,
                'jeton_complement' => null,
                'jeton_complement_expire_le' => null,
            ])->save();
            $this->joindrePhoto($demande, $photo);
            DemandeHistorique::query()->create([
                'demande_id' => $demande->id,
                'statut_avant' => StatutDemande::ACompleter,
                'statut_apres' => StatutDemande::EnAttente,
                'commentaire' => 'Demande complétée par le demandeur.',
            ]);
            $this->journal->enregistrer('noyau.demande.completer', 'demande', $demande->uuid,
                ['statut' => StatutDemande::ACompleter->value], ['statut' => StatutDemande::EnAttente->value]);
        });

        return response()->json(['numero_suivi' => $demande->numero_suivi, 'statut' => $demande->statut->value]);
    }

    /**
     * Contrôles communs à l'envoi et au complément : champ piège, défi, saisie, photo.
     *
     * @return array{0: array<string, mixed>, 1: Structure, 2: UploadedFile|null}
     */
    private function recevoir(Request $request): array
    {
        $request->validate([
            'demande' => ['required', 'string', 'max:200000'],
            'solution_defi' => ['required', 'string', 'max:64'],
            'defi' => ['required', 'string', 'max:200'],
            'photo' => ['nullable', 'file', 'mimes:jpeg,jpg,png', 'max:'.$this->limite('photo_ko_max', 5120)],
            'champ_piege' => ['nullable', 'string', 'max:0'],
        ], [
            'champ_piege.max' => 'Envoi refusé.',
        ]);

        if (! $this->defi->verifier($request->string('defi')->toString(), $request->string('solution_defi')->toString())) {
            throw ValidationException::withMessages([
                'solution_defi' => 'La vérification anti-robot a échoué ou a expiré. Renvoyez le formulaire.',
            ]);
        }

        $saisie = json_decode($request->string('demande')->toString(), true);
        if (! is_array($saisie)) {
            throw ValidationException::withMessages(['demande' => 'Le formulaire est illisible.']);
        }

        ['donnees' => $donnees, 'bureau' => $bureau] = $this->saisie->valider($saisie);
        $photo = $request->file('photo');

        return [$donnees, $bureau, $photo instanceof UploadedFile ? $photo : null];
    }

    /**
     * Copies indexées des données (recherche, doublons).
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function colonnes(array $donnees, Structure $bureau): array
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

    private function joindrePhoto(DemandeEnregistrement $demande, ?UploadedFile $photo): void
    {
        if ($photo === null) {
            return;
        }
        DemandePiece::query()->create([
            'demande_id' => $demande->id,
            'document_id' => $this->depot->deposer($photo, 'demandes')->id,
            'nature' => 'PHOTO',
        ]);
    }

    private function tropDEnvois(int $secondes): JsonResponse
    {
        $reponse = Probleme::reponse(429, 'trop-de-requetes', 'Trop de requêtes',
            'Trop d\'envois depuis ce poste ou pour ce numéro de téléphone. Réessayez plus tard.');
        $reponse->headers->set('Retry-After', (string) max(1, $secondes));

        return $reponse;
    }

    private function limite(string $cle, int $defaut): int
    {
        $valeur = config('noyau.demandes.'.$cle);

        return is_numeric($valeur) ? (int) $valeur : $defaut;
    }
}
