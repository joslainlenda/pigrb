<?php

namespace App\Modules\Noyau\Notifications;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Création des notifications et choix de leurs destinataires. */
final class Notifications
{
    public function __construct(private readonly Autorisation $autorisation) {}

    public function envoyer(CompteUtilisateur $compte, string $type, string $titre, string $contenu, ?string $lien = null): Notification
    {
        return Notification::query()->create([
            'uuid' => (string) Str::uuid(),
            'compte_id' => $compte->id,
            'type' => $type,
            'titre' => Str::limit($titre, 197),
            'contenu' => $contenu,
            'lien' => $lien,
        ]);
    }

    /**
     * Comptes actifs qui détiennent la permission, quel qu'en soit le périmètre.
     *
     * @return Collection<int, CompteUtilisateur>
     */
    public function titulaires(string $permission): Collection
    {
        return CompteUtilisateur::query()->where('statut', StatutCompte::Actif->value)->orderBy('id')->get()
            ->filter(fn (CompteUtilisateur $c) => $this->autorisation->possede($c, $permission))
            ->values();
    }
}
