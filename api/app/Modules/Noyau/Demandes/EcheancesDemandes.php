<?php

namespace App\Modules\Noyau\Demandes;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Mail\AlerteDemandes;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Models\DemandeHistorique;
use App\Modules\Noyau\Models\DemandePiece;
use App\Modules\Noyau\Models\Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Délais validés par la DEAMB, appliqués une fois par jour :
 * alerte après 10 jours sans traitement, clôture des demandes incomplètes après 20 jours,
 * purge des demandes rejetées après 3 mois.
 */
final class EcheancesDemandes
{
    public const MOTIF_CLOTURE = 'Clôture automatique : la demande n\'a pas été complétée dans le délai de 20 jours.';

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
    ) {}

    /**
     * Récapitulatif envoyé à chaque gestionnaire (noyau.demande.traiter) des demandes de son
     * périmètre soumises depuis plus de 10 jours et toujours en attente ou en vérification.
     *
     * @return int Nombre de messages envoyés
     */
    public function alerter(): int
    {
        $jours = $this->parametre('jours_alerte', 10);
        $enRetard = DemandeEnregistrement::query()
            ->whereIn('statut', [StatutDemande::EnAttente->value, StatutDemande::EnVerification->value])
            ->where('soumise_le', '<', now()->subDays($jours))
            ->with('bureau')
            ->orderBy('soumise_le')
            ->get();
        if ($enRetard->isEmpty()) {
            return 0;
        }

        $envois = 0;
        $comptes = CompteUtilisateur::query()->where('statut', StatutCompte::Actif->value)->with('agent')->get();
        foreach ($comptes as $compte) {
            $perimetre = $this->autorisation->perimetre($compte, 'noyau.demande.traiter');
            $siennes = $enRetard->filter(fn (DemandeEnregistrement $d) => in_array($d->bureau_id, $perimetre, true));
            if ($siennes->isEmpty() || $compte->agent->email === null) {
                continue;
            }
            Mail::to($compte->agent->email)->send(new AlerteDemandes(
                $compte->agent->nomComplet(),
                $jours,
                array_values($siennes->map(fn (DemandeEnregistrement $d) => [
                    'numero_suivi' => $d->numero_suivi,
                    'bureau' => $d->bureau->code,
                    'jours' => (int) $d->soumise_le->diffInDays(now()),
                ])->all()),
            ));
            $envois++;
        }

        return $envois;
    }

    /** Demandes à compléter dont le lien a expiré (20 jours) : rejetées avec un motif automatique. */
    public function cloturer(): int
    {
        $expirees = DemandeEnregistrement::query()
            ->where('statut', StatutDemande::ACompleter->value)
            ->where('jeton_complement_expire_le', '<', now())
            ->get();

        foreach ($expirees as $demande) {
            DB::transaction(function () use ($demande): void {
                $demande->update([
                    'statut' => StatutDemande::Rejetee,
                    'motif_decision' => self::MOTIF_CLOTURE,
                    'jeton_complement' => null,
                    'jeton_complement_expire_le' => null,
                    'traitee_le' => now(),
                ]);
                DemandeHistorique::query()->create([
                    'demande_id' => $demande->id,
                    'statut_avant' => StatutDemande::ACompleter,
                    'statut_apres' => StatutDemande::Rejetee,
                    'commentaire' => self::MOTIF_CLOTURE,
                ]);
                $this->journal->enregistrer('noyau.demande.cloturer', 'demande', $demande->uuid,
                    ['statut' => StatutDemande::ACompleter->value], ['statut' => StatutDemande::Rejetee->value]);
            });
        }

        return $expirees->count();
    }

    /**
     * Demandes rejetées depuis plus de 3 mois : la demande, son historique, ses pièces et leurs
     * fichiers sont effacés. Le journal d'audit ne garde que le numéro de suivi.
     */
    public function purger(): int
    {
        $limite = now()->subMonths($this->parametre('mois_purge_rejets', 3));
        $anciennes = DemandeEnregistrement::query()
            ->where('statut', StatutDemande::Rejetee->value)
            ->where(fn ($q) => $q->where('traitee_le', '<', $limite)
                ->orWhere(fn ($q) => $q->whereNull('traitee_le')->where('modifie_le', '<', $limite)))
            ->with('pieces.document')
            ->get();

        foreach ($anciennes as $demande) {
            DB::transaction(function () use ($demande): void {
                $documents = $demande->pieces->map(fn (DemandePiece $piece) => $piece->document);
                $demande->delete();
                $documents->each(function (Document $document): void {
                    Storage::disk($document->disque)->delete($document->chemin);
                    $document->delete();
                });
                $this->journal->enregistrer('noyau.demande.purger', 'demande', $demande->uuid, null,
                    ['numero_suivi' => $demande->numero_suivi]);
            });
        }

        return $anciennes->count();
    }

    private function parametre(string $cle, int $defaut): int
    {
        $valeur = config('noyau.demandes.'.$cle);

        return is_numeric($valeur) ? (int) $valeur : $defaut;
    }
}
