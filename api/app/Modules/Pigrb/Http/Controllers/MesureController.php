<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Mesures\GestionMesures;
use App\Modules\Pigrb\Mesures\PresentationMesure;
use App\Modules\Pigrb\Mesures\SaisieMesure;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\MesureAttenuation;
use App\Modules\Pigrb\Registre\FichesVisibles;
use App\Support\Probleme;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;

/**
 * Mesures d'atténuation (PIGRB, étape 5c). On voit les mesures d'un risque si l'on voit sa fiche ;
 * sinon 404.
 */
class MesureController extends Controller
{
    public function __construct(
        private readonly FichesVisibles $fichesVisibles,
        private readonly GestionMesures $gestion,
        private readonly PresentationMesure $presentation,
    ) {}

    /** GET /fiches/{uuid}/mesures : mesures du risque et leur synthèse. */
    public function index(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $fiche = $this->fiche($moi, $uuid);
        $mesures = $fiche->mesures()->with(['fiche', 'suivis'])->get();

        return response()->json([
            'donnees' => $mesures->map(fn (MesureAttenuation $m) => $this->presentation->resume($m))->values()->all(),
            'synthese' => $this->presentation->synthese($fiche, $mesures),
            'peut_gerer' => $this->gestion->peutGerer($moi, $fiche),
            'obstacle' => $this->gestion->obstacle($fiche),
        ]);
    }

    /** POST /fiches/{uuid}/mesures */
    public function store(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $mesure = $this->gestion->creer($moi, $this->fiche($moi, $uuid), $this->entree($request, [...SaisieMesure::CHAMPS, 'statut']));

        return $this->detail($moi, $mesure->refresh(), 201);
    }

    /** GET /mesures/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);

        return $this->detail($moi, $this->trouver($moi, $uuid));
    }

    /** PATCH /mesures/{uuid} : modification partielle sous If-Match. */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $mesure = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $mesure);
        $this->gestion->modifier($moi, $mesure, $this->entree($request, SaisieMesure::CHAMPS));

        return $this->detail($moi, $mesure->refresh());
    }

    /** POST /mesures/{uuid}/suivis : point de suivi, sous If-Match. */
    public function suivre(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $mesure = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $mesure);
        $this->gestion->suivre($moi, $mesure, $this->entree($request, ['date_suivi', 'avancement', 'cout_execute', 'statut', 'commentaire']));

        return $this->detail($moi, $mesure->refresh(), 201);
    }

    /** POST /mesures/{uuid}/justificatifs (multipart : libelle, fichier) */
    public function ajouterJustificatif(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $mesure = $this->trouver($moi, $uuid);
        $fichier = $request->file('fichier');
        $libelle = $request->input('libelle');
        $this->gestion->ajouterJustificatif($moi, $mesure, is_string($libelle) ? $libelle : null,
            $fichier instanceof UploadedFile ? $fichier : null);

        return $this->detail($moi, $mesure->refresh(), 201);
    }

    /** DELETE /mesures/{uuid}/justificatifs/{justificatif} */
    public function retirerJustificatif(Request $request, string $uuid, string $justificatif): JsonResponse
    {
        $moi = $this->moi($request);
        $mesure = $this->trouver($moi, $uuid);
        $this->gestion->retirerJustificatif($moi, $mesure, $mesure->justificatifs()->where('uuid', $justificatif)->firstOrFail());

        return response()->json(null, 204);
    }

    /** GET /mesures/{uuid}/justificatifs/{justificatif}/lien : lien signé vers un fichier sain. */
    public function lienJustificatif(Request $request, string $uuid, string $justificatif): JsonResponse
    {
        $mesure = $this->trouver($this->moi($request), $uuid);
        $document = $mesure->justificatifs()->where('uuid', $justificatif)->firstOrFail()->document;
        if ($document->statut_analyse !== 'SAIN') {
            return Probleme::reponse(409, 'document-en-quarantaine', 'Conflit avec l\'état actuel',
                $document->statut_analyse === 'INFECTE'
                    ? 'Ce fichier a été détecté comme infecté et supprimé.'
                    : 'Ce fichier est en cours d\'analyse antivirus. Réessayez dans quelques minutes.');
        }
        $minutes = config('noyau.documents.minutes_lien');
        $expire = now()->addMinutes(is_numeric($minutes) ? (int) $minutes : 5);

        return response()->json([
            'url' => URL::temporarySignedRoute('noyau.documents.fichier', $expire, ['uuid' => $document->uuid], absolute: false),
            'expire_le' => $expire->utc()->toIso8601ZuluString(),
        ]);
    }

    private function detail(CompteUtilisateur $moi, MesureAttenuation $mesure, int $statut = 200): JsonResponse
    {
        return VerrouOptimiste::avecEtag(response()->json($this->presentation->detail($mesure, $moi), $statut), $mesure);
    }

    private function fiche(CompteUtilisateur $moi, string $uuid): FicheRisque
    {
        return $this->fichesVisibles->requete($moi)->where('uuid', $uuid)->firstOrFail();
    }

    private function trouver(CompteUtilisateur $moi, string $uuid): MesureAttenuation
    {
        $mesure = MesureAttenuation::query()->where('uuid', $uuid)->firstOrFail();
        $this->fichesVisibles->requete($moi)->whereKey($mesure->fiche_id)->firstOrFail();

        return $mesure;
    }

    /**
     * @param  list<string>  $champs
     * @return array<string, mixed>
     */
    private function entree(Request $request, array $champs): array
    {
        $entree = [];
        foreach ($champs as $champ) {
            if ($request->exists($champ)) {
                $entree[$champ] = $request->input($champ);
            }
        }

        return $entree;
    }

    private function moi(Request $request): CompteUtilisateur
    {
        $moi = $request->user();
        if (! $moi instanceof CompteUtilisateur) {
            throw new AuthorizationException;
        }

        return $moi;
    }
}
