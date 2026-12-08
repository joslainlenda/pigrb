<?php

namespace App\Modules\Noyau\Demandes;

use App\Modules\Noyau\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Range un fichier reçu sur le disque des documents (S3 / MinIO en déploiement), sous un nom
 * aléatoire. Le fichier reste EN_ATTENTE d'analyse antivirus : il ne sera pas servi avant d'être SAIN.
 */
final class DepotDocuments
{
    public function deposer(UploadedFile $fichier, string $dossier): Document
    {
        $disque = config('noyau.demandes.disque');
        $disque = is_string($disque) ? $disque : 'local';
        $uuid = (string) Str::uuid();
        $extension = $fichier->guessExtension() ?? 'bin';
        $chemin = $dossier.'/'.now('UTC')->format('Y/m').'/'.$uuid.'.'.$extension;

        $contenu = $fichier->get();
        if ($contenu === false || ! Storage::disk($disque)->put($chemin, $contenu)) {
            throw new RuntimeException('Le fichier n\'a pas pu être enregistré.');
        }

        return Document::query()->create([
            'uuid' => $uuid,
            'disque' => $disque,
            'chemin' => $chemin,
            'nom_original' => Str::limit($fichier->getClientOriginalName(), 250, ''),
            'type_mime' => $fichier->getMimeType() ?? 'application/octet-stream',
            'taille' => $fichier->getSize(),
            'empreinte_sha256' => hash('sha256', $contenu),
        ]);
    }
}
