<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Verrou optimiste du contrat : ETag = version de la ligne, If-Match exigé en modification.
 * 428 si l'en-tête manque, 412 si la ligne a changé depuis la lecture.
 */
final class VerrouOptimiste
{
    public static function etag(Model $modele): string
    {
        $version = $modele->getAttribute('version');

        return '"'.(is_numeric($version) ? (int) $version : 0).'"';
    }

    public static function exiger(Request $request, Model $modele): void
    {
        $entete = $request->header('If-Match');
        if (! is_string($entete) || trim($entete) === '') {
            throw new HttpException(428, 'Renvoyez l\'en-tête If-Match avec la version lue (ETag).');
        }

        $attendue = trim(str_replace('W/', '', $entete));
        $attendue = trim($attendue, '"');
        if ($attendue !== trim(self::etag($modele), '"')) {
            throw new HttpException(412, 'Ces données ont été modifiées par quelqu\'un d\'autre entre-temps. Rechargez-les avant de réessayer.');
        }
    }

    public static function avecEtag(JsonResponse $reponse, Model $modele): JsonResponse
    {
        $reponse->headers->set('ETag', self::etag($modele));

        return $reponse;
    }
}
