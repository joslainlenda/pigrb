<?php

namespace App\Modules\Noyau\Documents;

use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\Document;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Passe d'analyse : chaque document EN_ATTENTE est soumis à l'antivirus. Un fichier infecté est
 * effacé du stockage (la ligne reste, marquée INFECTE, pour la traçabilité).
 */
final class AnalyseDocuments
{
    public function __construct(
        private readonly Antivirus $antivirus,
        private readonly Journal $journal,
    ) {}

    /** @return array{sains: int, infectes: int, en_attente: int} */
    public function executer(int $limite = 200): array
    {
        $bilan = ['sains' => 0, 'infectes' => 0, 'en_attente' => 0];

        $documents = Document::query()->where('statut_analyse', 'EN_ATTENTE')->orderBy('id')->limit($limite)->get();
        foreach ($documents as $document) {
            $disque = Storage::disk($document->disque);
            $contenu = $disque->get($document->chemin);
            if ($contenu === null) {
                $bilan['en_attente']++;

                continue;
            }

            try {
                $sain = $this->antivirus->estSain($contenu);
            } catch (AntivirusIndisponible $e) {
                Log::warning('Analyse antivirus impossible : '.$e->getMessage());
                $bilan['en_attente'] += $documents->count() - $bilan['sains'] - $bilan['infectes'];

                break;
            }

            $document->update(['statut_analyse' => $sain ? 'SAIN' : 'INFECTE']);
            if ($sain) {
                $bilan['sains']++;
            } else {
                $disque->delete($document->chemin);
                $this->journal->enregistrer('noyau.document.infecte', 'document', $document->uuid, null, ['chemin' => $document->chemin]);
                $bilan['infectes']++;
            }
        }

        return $bilan;
    }
}
