<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Réponse d'erreur au format RFC 9457, conforme au schéma « Probleme » du contrat OpenAPI.
 */
final class Probleme
{
    /** Titres en français des erreurs HTTP courantes (le message technique n'est jamais exposé). */
    private const TITRES = [
        400 => 'Requête invalide',
        401 => 'Authentification requise',
        403 => 'Accès refusé',
        410 => 'Ressource expirée',
        423 => 'Ressource verrouillée',
        404 => 'Ressource introuvable',
        405 => 'Méthode non autorisée',
        409 => 'Conflit avec l\'état actuel',
        412 => 'La ressource a été modifiée entre-temps',
        428 => 'En-tête If-Match requis',
        429 => 'Trop de requêtes',
    ];

    /**
     * @param  array<string, mixed>  $extra
     */
    public static function reponse(int $status, string $code, string $titre, ?string $detail = null, array $extra = []): JsonResponse
    {
        $corps = array_filter([
            'type' => 'urn:pigrb:probleme:'.$code,
            'title' => $titre,
            'status' => $status,
            'detail' => $detail,
            'id_requete' => (string) Str::uuid(),
        ], fn ($valeur) => $valeur !== null) + $extra;

        return new JsonResponse($corps, $status, ['Content-Type' => 'application/problem+json']);
    }

    public static function depuisException(Throwable $e, Request $request): JsonResponse
    {
        return match (true) {
            $e instanceof ValidationException => self::reponse(422, 'validation', 'Données invalides',
                'Un ou plusieurs champs sont invalides.', ['erreurs' => $e->errors()]),
            $e instanceof AuthenticationException => self::reponse(401, 'non-authentifie', 'Authentification requise'),
            $e instanceof AuthorizationException => self::reponse(403, 'acces-refuse', 'Accès refusé',
                $e->getMessage() !== '' && $e->getMessage() !== 'This action is unauthorized.'
                    ? $e->getMessage() : 'Votre rôle ou votre périmètre ne permet pas cette action.'),
            $e instanceof ModelNotFoundException => self::reponse(404, 'introuvable', 'Ressource introuvable'),
            // Laravel convertit une AuthorizationException en 403 HTTP avant le rendu : son message est conservé.
            $e instanceof HttpExceptionInterface && $e->getStatusCode() === 403 => self::reponse(403, 'acces-refuse', 'Accès refusé',
                $e->getMessage() !== '' && $e->getMessage() !== 'This action is unauthorized.'
                    ? $e->getMessage() : 'Votre rôle ou votre périmètre ne permet pas cette action.'),
            // Conflits et versions : le message, rédigé en français par l'API, explique quoi faire.
            $e instanceof HttpExceptionInterface => self::avecEntetes(self::reponse($e->getStatusCode(), 'http-'.$e->getStatusCode(),
                self::TITRES[$e->getStatusCode()] ?? 'Erreur',
                in_array($e->getStatusCode(), [409, 412, 428], true) && $e->getMessage() !== '' ? $e->getMessage() : null),
                $e->getHeaders()),
            default => self::reponse(500, 'erreur-interne', 'Erreur interne',
                config('app.debug') ? $e->getMessage() : 'Une erreur inattendue est survenue.'),
        };
    }

    /**
     * Conserve les en-têtes utiles de l'exception (Retry-After d'une limite de débit, Allow…).
     *
     * @param  array<array-key, mixed>  $entetes
     */
    private static function avecEntetes(JsonResponse $reponse, array $entetes): JsonResponse
    {
        foreach ($entetes as $nom => $valeur) {
            if (is_string($nom) && (is_string($valeur) || is_int($valeur))) {
                $reponse->headers->set($nom, (string) $valeur);
            }
        }

        return $reponse;
    }
}
