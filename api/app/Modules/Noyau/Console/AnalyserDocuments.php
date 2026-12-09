<?php

namespace App\Modules\Noyau\Console;

use App\Modules\Noyau\Documents\AnalyseDocuments;
use Illuminate\Console\Command;

/** Soumet à l'antivirus les fichiers reçus encore en attente. */
class AnalyserDocuments extends Command
{
    protected $signature = 'noyau:analyser-documents';

    protected $description = 'Analyse antivirus des photos et pièces en attente';

    public function handle(AnalyseDocuments $analyse): int
    {
        $bilan = $analyse->executer();
        $this->info("Sains : {$bilan['sains']} · infectés : {$bilan['infectes']} · en attente : {$bilan['en_attente']}");

        return self::SUCCESS;
    }
}
