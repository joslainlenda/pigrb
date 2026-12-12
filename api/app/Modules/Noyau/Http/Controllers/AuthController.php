<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\ConstructeurSession;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Enums\ResultatConnexion;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Enums\TypeJeton;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Connexion;
use App\Modules\Noyau\Models\JetonCompte;
use App\Modules\Noyau\Support\Matricule;
use App\Support\Probleme;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AuthController extends Controller
{
    public function __construct(
        private readonly ConstructeurSession $session,
        private readonly Journal $journal,
    ) {}

    /**
     * POST /auth/connexion. Message identique quel que soit le motif de l'échec ;
     * verrouillage de 15 minutes après 5 échecs consécutifs.
     */
    public function connexion(Request $request): JsonResponse
    {
        // Sanctum n'ouvre de session que pour les origines déclarées (SANCTUM_STATEFUL_DOMAINS).
        if (! $request->hasSession()) {
            return Probleme::reponse(400, 'origine-non-autorisee', 'Requête invalide',
                'La connexion n\'est possible que depuis l\'application.');
        }

        $request->validate([
            'identifiant' => ['required', 'string', 'max:60'],
            'mot_de_passe' => ['required', 'string', 'max:255'],
        ]);
        $saisi = Matricule::normaliserIdentifiant($request->string('identifiant')->toString());

        $compte = CompteUtilisateur::query()
            ->where('identifiant', $saisi)
            ->where('statut', '<>', StatutCompte::Revoque->value)
            ->first();

        if ($compte?->estVerrouille()) {
            $this->tracer($request, $saisi, $compte, ResultatConnexion::Verrouille);

            return Probleme::reponse(423, 'compte-verrouille', 'Compte temporairement verrouillé',
                'Trop de tentatives incorrectes. Réessayez dans quelques minutes.');
        }

        // Le hachage est calculé même sans compte, pour ne pas révéler son existence par le temps de réponse.
        $motDePasseValide = Hash::check($request->string('mot_de_passe')->toString(), $compte->mot_de_passe ?? self::empreinteFactice());

        if ($compte === null || $compte->statut !== StatutCompte::Actif || $compte->mot_de_passe === null || ! $motDePasseValide) {
            if ($compte !== null) {
                $this->compterEchec($compte);
            }
            $this->tracer($request, $saisi, $compte, ResultatConnexion::Echec);

            return Probleme::reponse(401, 'identifiants-incorrects', 'Identifiant ou mot de passe incorrect');
        }

        CompteUtilisateur::query()->whereKey($compte->id)->update([
            'echecs_consecutifs' => 0,
            'verrouille_jusqu_au' => null,
            'derniere_connexion_le' => now(),
            'derniere_activite_le' => now(),
        ]);
        $compte->refresh();

        Auth::guard('web')->login($compte);
        $request->session()->regenerate();
        $this->tracer($request, $saisi, $compte, ResultatConnexion::Succes);

        return response()->json($this->session->construire($compte, $request));
    }

    public function deconnexion(Request $request): Response
    {
        $compte = $request->user();
        if ($compte instanceof CompteUtilisateur) {
            CompteUtilisateur::query()->whereKey($compte->id)->update(['derniere_activite_le' => null]);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function moi(Request $request): JsonResponse
    {
        /** @var CompteUtilisateur $compte */
        $compte = $request->user();

        return response()->json($this->session->construire($compte, $request));
    }

    /**
     * GET /auth/moi/photo : sa propre photo (avatar du menu), seulement si l'antivirus l'a
     * déclarée saine ; 404 sinon, et l'écran garde la silhouette par défaut.
     */
    public function maPhoto(Request $request): SymfonyResponse
    {
        /** @var CompteUtilisateur $compte */
        $compte = $request->user();
        $document = $compte->agent->photo;
        if ($document === null || $document->statut_analyse !== 'SAIN') {
            throw new ModelNotFoundException;
        }
        $disque = Storage::disk($document->disque);
        if (! $disque->exists($document->chemin)) {
            throw new ModelNotFoundException;
        }

        return $disque->response($document->chemin, null, [
            'Content-Type' => $document->type_mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ], 'inline');
    }

    /** POST /auth/activation : jeton valable 24 heures, à usage unique. */
    public function activation(Request $request): Response|JsonResponse
    {
        $request->validate([
            'jeton' => ['required', 'string', 'max:255'],
            'mot_de_passe' => ['required', 'string', 'max:255', self::regleMotDePasse()],
        ]);
        $jetonSaisi = $request->string('jeton')->toString();
        $motDePasse = $request->string('mot_de_passe')->toString();

        return DB::transaction(function () use ($jetonSaisi, $motDePasse) {
            $jeton = JetonCompte::query()
                ->where('empreinte', JetonCompte::empreinte($jetonSaisi))
                ->lockForUpdate()
                ->first();
            $compte = $jeton?->compte;

            if ($jeton === null || $compte === null || ! $jeton->estUtilisable()
                || ! in_array($compte->statut, [StatutCompte::EnAttenteActivation, StatutCompte::Actif], true)) {
                return Probleme::reponse(410, 'jeton-invalide', 'Lien expiré ou déjà utilisé',
                    'Demandez un nouveau lien au gestionnaire des utilisateurs.');
            }

            $jeton->update(['utilise_le' => now()]);
            $avant = $compte->statut->value;
            $compte->forceFill([
                'mot_de_passe' => $motDePasse,
                'mot_de_passe_change_le' => now(),
                'statut' => StatutCompte::Actif,
                'echecs_consecutifs' => 0,
                'verrouille_jusqu_au' => null,
            ])->save();

            $this->journal->enregistrer(
                $jeton->type === TypeJeton::Activation ? 'noyau.compte.activation' : 'noyau.compte.reinitialisation_mot_de_passe',
                'compte', $compte->uuid, ['statut' => $avant], ['statut' => $compte->statut->value], $compte->id);

            return response()->noContent();
        });
    }

    /** PUT /auth/mot-de-passe : les autres sessions sont fermées (contrôle d'empreinte de Sanctum). */
    public function motDePasse(Request $request): Response
    {
        /** @var CompteUtilisateur $compte */
        $compte = $request->user();
        $request->validate([
            'mot_de_passe_actuel' => ['required', 'string', 'max:255'],
            'nouveau_mot_de_passe' => ['required', 'string', 'max:255', 'different:mot_de_passe_actuel', self::regleMotDePasse()],
        ]);

        if ($compte->mot_de_passe === null || ! Hash::check($request->string('mot_de_passe_actuel')->toString(), $compte->mot_de_passe)) {
            throw ValidationException::withMessages(['mot_de_passe_actuel' => 'Le mot de passe actuel est incorrect.']);
        }

        $compte->forceFill(['mot_de_passe' => $request->string('nouveau_mot_de_passe')->toString(), 'mot_de_passe_change_le' => now()])->save();
        $this->journal->enregistrer('noyau.compte.changement_mot_de_passe', 'compte', $compte->uuid);

        return response()->noContent();
    }

    public static function regleMotDePasse(): Password
    {
        return Password::min(12)->letters()->numbers();
    }

    private function compterEchec(CompteUtilisateur $compte): void
    {
        // Un verrou expiré remet le compteur à zéro.
        $echecs = ($compte->verrouille_jusqu_au !== null ? 0 : $compte->echecs_consecutifs) + 1;
        $verrou = $echecs >= CompteUtilisateur::ECHECS_AVANT_VERROU;

        CompteUtilisateur::query()->whereKey($compte->id)->update([
            'echecs_consecutifs' => $verrou ? 0 : $echecs,
            'verrouille_jusqu_au' => $verrou ? now()->addMinutes(CompteUtilisateur::MINUTES_DE_VERROU) : null,
        ]);
    }

    private function tracer(Request $request, string $saisi, ?CompteUtilisateur $compte, ResultatConnexion $resultat): void
    {
        Connexion::query()->create([
            'horodatage' => now(),
            'compte_id' => $compte?->id,
            'identifiant_saisi' => Str::limit($saisi, 60, ''),
            'resultat' => $resultat,
            'ip' => $request->ip(),
            'navigateur' => Str::limit((string) $request->userAgent(), 255, ''),
        ]);
    }

    private static ?string $empreinteFactice = null;

    private static function empreinteFactice(): string
    {
        return self::$empreinteFactice ??= Hash::make(Str::random(32));
    }
}
