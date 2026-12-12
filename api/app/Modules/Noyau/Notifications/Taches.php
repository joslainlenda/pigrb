<?php

namespace App\Modules\Noyau\Notifications;

use App\Modules\Noyau\Models\CompteUtilisateur;

/**
 * Notifications des tâches d'un circuit (à vérifier, à valider, à corriger, décision rendue).
 * Les destinataires sont choisis par les permissions, donc par les rôles : qui peut agir à
 * l'étape suivante, ou l'auteur quand la décision le concerne. L'acteur n'est jamais notifié
 * de sa propre action, ni les comptes que la séparation des fonctions écarte de l'étape.
 * Seulement la cloche de la plateforme : rien ne part vers un service extérieur.
 */
final class Taches
{
    public const VERIFIER = 'tache.verifier';

    public const VALIDER = 'tache.valider';

    public const CORRIGER = 'tache.corriger';

    public const TRAITER = 'tache.traiter';

    public const DECISION = 'tache.decision';

    public function __construct(private readonly Notifications $notifications) {}

    /**
     * Prévient les titulaires de la permission qui peuvent agir.
     *
     * @param  list<int|null>  $sauf  Comptes à écarter (acteur, auteur, validateur précédent…)
     * @return int Nombre de comptes notifiés
     */
    public function auxTitulaires(string $permission, array $sauf, string $type, string $titre, string $contenu, string $lien): int
    {
        $ecartes = array_filter($sauf, fn (?int $id) => $id !== null);
        $n = 0;
        foreach ($this->notifications->titulaires($permission) as $compte) {
            if (in_array($compte->id, $ecartes, true)) {
                continue;
            }
            $this->notifications->envoyer($compte, $type, $titre, $contenu, $lien);
            $n++;
        }

        return $n;
    }

    /** Prévient un compte précis (l'auteur, en général), sauf s'il est l'acteur. */
    public function auCompte(?int $compteId, ?int $acteurId, string $type, string $titre, string $contenu, string $lien): void
    {
        if ($compteId === null || $compteId === $acteurId) {
            return;
        }
        $compte = CompteUtilisateur::query()->find($compteId);
        if ($compte instanceof CompteUtilisateur) {
            $this->notifications->envoyer($compte, $type, $titre, $contenu, $lien);
        }
    }
}
