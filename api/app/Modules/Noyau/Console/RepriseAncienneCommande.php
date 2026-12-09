<?php

namespace App\Modules\Noyau\Console;

use App\Modules\Noyau\Reprise\RepriseAncienne;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Reprise des agents de l'ancienne application depuis un dump MySQL. À blanc par défaut :
 * le rapport dit ce qui serait repris, les valeurs non reconnues et les agents écartés.
 * Le dump contient des données réelles : il reste hors du dépôt et n'est jamais chargé
 * sur l'environnement de test.
 */
class RepriseAncienneCommande extends Command
{
    protected $signature = 'noyau:reprise
        {dump : Chemin du dump SQL de l\'ancienne base (hors du dépôt)}
        {--correspondances= : Fichier JSON de correspondances (structures et valeurs de référentiel)}
        {--rapport= : Écrit le rapport complet en JSON à ce chemin}
        {--executer : Écrit réellement dans la base (sinon, exécution à blanc)}';

    private const LIBELLES = [
        'agents_lus' => 'Agents lus',
        'agents_crees' => 'Agents créés',
        'agents_deja_repris' => 'Agents déjà repris',
        'agents_ignores' => 'Agents écartés',
        'affectations' => 'Affectations',
        'enfants' => 'Enfants',
        'elements_remuneration' => 'Éléments de rémunération perçus',
        'comptes_bancaires' => 'Comptes bancaires',
        'transferts' => 'Arrêtés de transfert',
        'photos_non_reprises' => 'Photos non reprises',
    ];

    protected $description = 'Reprend les agents, enfants et affectations de l\'ancienne application (à blanc sans --executer)';

    public function handle(RepriseAncienne $reprise): int
    {
        $ecrire = (bool) $this->option('executer');
        $correspondances = $this->option('correspondances');
        $chemin = $this->option('rapport');

        try {
            $rapport = $reprise->executer(
                (string) $this->argument('dump'),
                is_string($correspondances) ? $correspondances : null,
                $ecrire,
            );
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($ecrire ? 'Reprise exécutée.' : 'Exécution à blanc : rien n\'a été écrit (ajoutez --executer pour reprendre).');
        $this->table(['Rubrique', 'Nombre'], array_map(
            fn (string $cle, int $nombre): array => [self::LIBELLES[$cle] ?? $cle, $nombre],
            array_keys($rapport->compteurs), $rapport->compteurs,
        ));

        foreach ($rapport->structuresInconnues as $rubrique => $structures) {
            $this->warn("Structures non reconnues ({$rubrique}), à ajouter au fichier de correspondances :");
            foreach ($structures as $id => $nom) {
                $this->line("  {$id} : {$nom}");
            }
        }
        foreach ($rapport->valeursInconnues as $rubrique => $valeurs) {
            $this->warn("Valeurs non reconnues ({$rubrique}), laissées vides :");
            foreach ($valeurs as $valeur => $nombre) {
                $this->line("  « {$valeur} » ({$nombre})");
            }
        }
        foreach ($rapport->ignores as $motif => $ids) {
            $this->warn('Agents écartés, '.$motif.' : '.count($ids).' (ids anciens : '.implode(', ', array_slice($ids, 0, 20)).(count($ids) > 20 ? '…' : '').')');
        }
        foreach ($rapport->avertissements as $motif => $ids) {
            $this->line('Réserve, '.$motif.' : '.count($ids));
        }

        if (is_string($chemin)) {
            file_put_contents($chemin, json_encode($rapport->versTableau(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->line("Rapport complet : {$chemin}");
        }

        return self::SUCCESS;
    }
}
