<?php

namespace App\Modules\Noyau\Acces;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Code QR du lien d'activation, dessiné sur le serveur (aucun service externe) : l'agent le
 * scanne sur l'écran du gestionnaire pour ouvrir le lien sur son téléphone.
 */
final class CodeQr
{
    /** Image SVG en adresse data:, prête pour un <img>. */
    public static function svg(string $texte, int $taille = 240): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($taille, 1), new SvgImageBackEnd)))
            ->writeString($texte);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
