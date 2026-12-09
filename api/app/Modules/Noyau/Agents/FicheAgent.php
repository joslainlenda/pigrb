<?php

namespace App\Modules\Noyau\Agents;

use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Demandes\DepotDocuments;
use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentAffectation;
use App\Modules\Noyau\Models\AgentCompteBancaire;
use App\Modules\Noyau\Models\AgentElementRemuneration;
use App\Modules\Noyau\Models\AgentEnfant;
use App\Modules\Noyau\Models\AgentTransfert;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Support\Dates;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Gestion de la fiche agent complète. Chaque écriture est journalisée ; les données sensibles
 * (famille, rémunération, comptes) n'apparaissent dans le journal que par leur nature, jamais
 * en clair (un numéro de compte n'y figure que par ses 4 derniers chiffres).
 */
final class FicheAgent
{
    public function __construct(
        private readonly Journal $journal,
        private readonly DepotDocuments $depot,
    ) {}

    /** @param array<string, array<string, mixed>> $fiche */
    public function creer(array $fiche, Structure $bureau): Agent
    {
        $colonnes = self::colonnes($fiche);
        $this->exigerMatriculeLibre($colonnes['matricule'] ?? null, null);

        return DB::transaction(function () use ($fiche, $colonnes, $bureau): Agent {
            $agent = Agent::query()->create([
                'uuid' => (string) Str::uuid(),
                ...$colonnes,
                'statut' => StatutAgent::Actif,
                'statut_date' => Dates::aujourdhui(),
            ]);
            $administratif = $fiche['administratif'];
            $date = $administratif['date_commission_affectation'] ?? null;
            AgentAffectation::query()->create([
                'agent_id' => $agent->id,
                'structure_id' => $bureau->id,
                'reference_commission' => $administratif['reference_commission_affectation'] ?? null,
                'date_commission' => $date,
                'date_debut' => is_string($date) ? $date : Dates::aujourdhui(),
            ]);
            $this->transfertDeLaPosition($agent, $fiche['position'] ?? []);
            $this->journal->enregistrer('noyau.agent.creer', 'agent', $agent->uuid, null,
                ['matricule' => $agent->matricule, 'structure' => $bureau->code]);

            return $agent->refresh();
        });
    }

    /** @param array<string, array<string, mixed>> $fiche */
    public function modifier(Agent $agent, array $fiche): void
    {
        $colonnes = self::colonnes($fiche);
        if (array_key_exists('matricule', $colonnes)) {
            $this->exigerMatriculeLibre($colonnes['matricule'], $agent->id);
        }

        DB::transaction(function () use ($agent, $fiche, $colonnes): void {
            $agent->fill($colonnes);
            $modifies = array_keys($agent->getDirty());
            $avant = array_intersect_key($agent->getOriginal(), array_flip($modifies));
            $agent->save();
            if (isset($fiche['position'])) {
                $this->transfertDeLaPosition($agent, $fiche['position']);
            }
            $this->journal->enregistrer('noyau.agent.modifier', 'agent', $agent->uuid,
                self::journalisable($avant), self::journalisable($agent->only($modifies)));
        });
    }

    public function changerStatut(Agent $agent, StatutAgent $statut, string $date, ?string $motif): void
    {
        DB::transaction(function () use ($agent, $statut, $date, $motif): void {
            $avant = $agent->statut;
            $agent->update(['statut' => $statut, 'statut_date' => $date]);

            // Un agent qui n'est plus en activité ne garde pas l'accès à la plateforme.
            $desactives = [];
            if ($statut !== StatutAgent::Actif) {
                CompteUtilisateur::query()->where('agent_id', $agent->id)
                    ->whereIn('statut', [StatutCompte::Actif->value, StatutCompte::EnAttenteActivation->value])
                    ->get()
                    ->each(function (CompteUtilisateur $compte) use (&$desactives): void {
                        $compte->update(['statut' => StatutCompte::Desactive]);
                        $compte->jetons()->whereNull('utilise_le')->where('expire_le', '>', now())->update(['expire_le' => now()]);
                        $desactives[] = $compte->uuid;
                    });
            }

            $this->journal->enregistrer('noyau.agent.statut', 'agent', $agent->uuid, ['statut' => $avant->value],
                ['statut' => $statut->value, 'date' => $date, 'motif' => $motif, 'comptes_desactives' => $desactives]);
        });
    }

    public function remplacerPhoto(Agent $agent, UploadedFile $photo): void
    {
        $document = $this->depot->deposer($photo, 'agents');
        $agent->update(['photo_document_id' => $document->id]);
        $this->journal->enregistrer('noyau.agent.photo', 'agent', $agent->uuid, null, ['document' => $document->uuid]);
    }

    /** Nouvelle affectation : l'affectation en cours est close la veille de la nouvelle. */
    public function affecter(Agent $agent, Structure $structure, string $debut, ?string $reference, ?string $dateCommission): AgentAffectation
    {
        return DB::transaction(function () use ($agent, $structure, $debut, $reference, $dateCommission): AgentAffectation {
            $enCours = AgentAffectation::query()->where('agent_id', $agent->id)->whereNull('date_fin')->lockForUpdate()->first();
            if ($enCours !== null) {
                if ($enCours->date_debut->toDateString() >= $debut) {
                    throw ValidationException::withMessages(['date_debut' => 'La nouvelle affectation doit commencer après le '
                        .$enCours->date_debut->format('d/m/Y').', début de l\'affectation en cours.']);
                }
                $enCours->update(['date_fin' => CarbonImmutable::parse($debut)->subDay()->toDateString()]);
            }
            $affectation = AgentAffectation::query()->create([
                'agent_id' => $agent->id,
                'structure_id' => $structure->id,
                'reference_commission' => $reference,
                'date_commission' => $dateCommission,
                'date_debut' => $debut,
            ]);
            $this->journal->enregistrer('noyau.agent.affecter', 'agent', $agent->uuid,
                ['structure' => $enCours?->structure->code], ['structure' => $structure->code, 'date_debut' => $debut]);

            return $affectation;
        });
    }

    public function ajouterTransfert(Agent $agent, string $reference, ?string $date, ?string $commentaire): AgentTransfert
    {
        $transfert = AgentTransfert::query()->create([
            'uuid' => (string) Str::uuid(),
            'agent_id' => $agent->id,
            'reference_arrete' => $reference,
            'date_arrete' => $date,
            'commentaire' => $commentaire,
        ]);
        $this->journal->enregistrer('noyau.agent.transfert', 'agent', $agent->uuid, null, ['reference' => $reference]);

        return $transfert;
    }

    /**
     * Remplace la situation familiale, enfants compris.
     *
     * @param  array{etat_civil_id: int, nom_conjoint: string|null, contact_famille: string|null, nombre_enfants: int, enfants: list<array{nom_complet: string, date_naissance: string|null}>}  $famille
     */
    public function remplacerFamille(Agent $agent, array $famille): void
    {
        DB::transaction(function () use ($agent, $famille): void {
            $agent->update([
                'etat_civil_id' => $famille['etat_civil_id'],
                'nom_conjoint' => $famille['nom_conjoint'],
                'contact_famille' => $famille['contact_famille'],
                'nombre_enfants' => $famille['nombre_enfants'],
            ]);
            AgentEnfant::query()->where('agent_id', $agent->id)->delete();
            foreach ($famille['enfants'] as $enfant) {
                AgentEnfant::query()->create(['agent_id' => $agent->id, ...$enfant]);
            }
            $this->journal->enregistrer('noyau.agent.famille', 'agent', $agent->uuid, null,
                ['nombre_enfants' => $famille['nombre_enfants'], 'enfants_listes' => count($famille['enfants'])]);
        });
    }

    /**
     * Une ligne par changement : la ligne en cours est close la veille de la date d'effet et une
     * nouvelle ligne (perçu ou non) la remplace. Sans ligne, l'élément est réputé non perçu.
     *
     * @param  list<array{type_id: int, percu: bool, date_effet: string|null}>  $elements
     * @return list<string> types modifiés (codes)
     */
    public function majRemuneration(Agent $agent, array $elements): array
    {
        return DB::transaction(function () use ($agent, $elements): array {
            $modifies = [];
            foreach ($elements as $element) {
                $effet = $element['date_effet'] ?? Dates::aujourdhui();
                $enCours = AgentElementRemuneration::query()->where('agent_id', $agent->id)
                    ->where('type_id', $element['type_id'])->whereNull('date_fin')->lockForUpdate()->first();
                if (($enCours !== null && $enCours->percu) === $element['percu']) {
                    continue;
                }
                if ($enCours !== null) {
                    if ($enCours->date_debut->toDateString() >= $effet) {
                        // Même jour (ou rectification) : on corrige la ligne au lieu d'empiler.
                        $enCours->update(['percu' => $element['percu']]);
                        $modifies[] = (string) Agent::code('type_element_remuneration', $element['type_id']);

                        continue;
                    }
                    $enCours->update(['date_fin' => CarbonImmutable::parse($effet)->subDay()->toDateString()]);
                }
                AgentElementRemuneration::query()->create([
                    'agent_id' => $agent->id,
                    'type_id' => $element['type_id'],
                    'percu' => $element['percu'],
                    'date_debut' => $effet,
                ]);
                $modifies[] = (string) Agent::code('type_element_remuneration', $element['type_id']);
            }
            if ($modifies !== []) {
                $this->journal->enregistrer('noyau.agent.remuneration', 'agent', $agent->uuid, null, ['types' => $modifies]);
            }

            return $modifies;
        });
    }

    /** @param array{banque_id: int, numero: string, principal: bool} $saisie */
    public function ajouterCompte(Agent $agent, array $saisie): AgentCompteBancaire
    {
        $empreinte = AgentCompteBancaire::empreinte($saisie['numero']);
        $connu = AgentCompteBancaire::query()->where('numero_empreinte', $empreinte)->whereNull('date_fin')->first();
        if ($connu !== null) {
            throw new ConflictHttpException($connu->agent_id === $agent->id
                ? 'Ce compte est déjà enregistré pour cet agent.'
                : 'Ce numéro de compte est déjà rattaché à un autre agent.');
        }

        return DB::transaction(function () use ($agent, $saisie, $empreinte): AgentCompteBancaire {
            $ouverts = AgentCompteBancaire::query()->where('agent_id', $agent->id)->whereNull('date_fin')->lockForUpdate()->get();
            $principal = $saisie['principal'] || $ouverts->isEmpty();
            if ($principal) {
                $ouverts->where('principal', true)->each(fn (AgentCompteBancaire $c) => $c->update(['principal' => false]));
            }
            $compte = AgentCompteBancaire::query()->create([
                'uuid' => (string) Str::uuid(),
                'agent_id' => $agent->id,
                'banque_id' => $saisie['banque_id'],
                'numero_chiffre' => Crypt::encryptString($saisie['numero']),
                'numero_fin' => substr($saisie['numero'], -4),
                'numero_empreinte' => $empreinte,
                'principal' => $principal,
                'date_debut' => Dates::aujourdhui(),
            ]);
            $this->journal->enregistrer('noyau.agent.compte_bancaire.ajouter', 'agent', $agent->uuid, null,
                ['compte' => $compte->uuid, 'numero' => $compte->numeroMasque(), 'principal' => $principal]);

            return $compte;
        });
    }

    public function modifierCompte(Agent $agent, AgentCompteBancaire $compte, ?bool $principal, ?string $dateFin): void
    {
        if ($compte->date_fin !== null) {
            throw new ConflictHttpException('Ce compte est clos.');
        }
        if ($dateFin !== null && $dateFin < $compte->date_debut->toDateString()) {
            throw ValidationException::withMessages(['date_fin' => 'La date de clôture précède l\'ouverture du compte ('.$compte->date_debut->format('d/m/Y').').']);
        }

        DB::transaction(function () use ($agent, $compte, $principal, $dateFin): void {
            if ($principal === true && ! $compte->principal) {
                AgentCompteBancaire::query()->where('agent_id', $agent->id)->whereNull('date_fin')
                    ->where('principal', true)->update(['principal' => false]);
                $compte->principal = true;
            }
            if ($dateFin !== null) {
                $compte->date_fin = CarbonImmutable::parse($dateFin);
                $compte->principal = false;
            }
            $compte->save();
            $this->journal->enregistrer('noyau.agent.compte_bancaire.modifier', 'agent', $agent->uuid, null,
                ['compte' => $compte->uuid, 'numero' => $compte->numeroMasque(), 'principal' => $compte->principal, 'date_fin' => $dateFin]);
        });
    }

    /** Affichage du numéro en clair : toujours journalisé. */
    public function reveler(Agent $agent, AgentCompteBancaire $compte): string
    {
        $this->journal->enregistrer('noyau.agent.compte_bancaire.afficher', 'agent', $agent->uuid, null,
            ['compte' => $compte->uuid, 'numero' => $compte->numeroMasque()]);

        return $compte->numero();
    }

    /**
     * Colonnes de noyau.agent tirées des blocs normalisés (seuls les blocs présents).
     *
     * @param  array<string, array<string, mixed>>  $fiche
     * @return array<string, mixed>
     */
    public static function colonnes(array $fiche): array
    {
        $colonnes = [];
        if (isset($fiche['identite'])) {
            $colonnes += array_intersect_key($fiche['identite'], array_flip(['nom', 'postnom', 'prenom', 'sexe', 'date_naissance',
                'ville_naissance', 'pays_naissance', 'telephone', 'email', 'adresse']));
        }
        if (isset($fiche['administratif'])) {
            $a = $fiche['administratif'];
            $colonnes += [
                'matricule' => $a['matricule'],
                'matricule_statut' => $a['matricule_statut'],
                'date_arrete_admission' => $a['date_arrete_admission'],
                'grade_engagement_id' => Agent::idDe('grade', $a['grade_engagement_code']),
                'reference_arrete_admission' => $a['reference_arrete_admission'],
                'grade_id' => Agent::idDe('grade', $a['grade_actuel_code']),
                'reference_avancement_grade' => $a['reference_avancement_grade'],
            ];
        }
        if (isset($fiche['formation'])) {
            $f = $fiche['formation'];
            $colonnes += [
                'niveau_etudes_id' => Agent::idDe('niveau_etudes', $f['niveau_etudes_code']),
                'domaine_etudes' => $f['domaine_etudes'],
                'formation_complementaire' => $f['formation_complementaire'],
                'besoin_formation' => $f['besoin_formation'],
                'domaine_formation_souhaite' => $f['domaine_formation_souhaite'],
            ];
        }
        if (isset($fiche['position'])) {
            $colonnes['position_administrative_id'] = Agent::idDe('position_administrative', $fiche['position']['position_administrative_code']);
        }

        return $colonnes;
    }

    /** @param array<string, mixed> $position */
    private function transfertDeLaPosition(Agent $agent, array $position): void
    {
        $reference = $position['reference_arrete_transfert'] ?? null;
        if (is_string($reference)
            && ! AgentTransfert::query()->where('agent_id', $agent->id)->where('reference_arrete', $reference)->exists()) {
            $date = $position['date_arrete_transfert'] ?? null;
            $this->ajouterTransfert($agent, $reference, is_string($date) ? $date : null, null);
        }
    }

    private function exigerMatriculeLibre(mixed $matricule, ?int $saufAgent): void
    {
        if (! is_string($matricule)) {
            return;
        }
        $pris = Agent::query()->where('matricule', $matricule)
            ->when($saufAgent !== null, fn ($q) => $q->where('id', '<>', $saufAgent))
            ->exists();
        if ($pris) {
            throw new ConflictHttpException('Ce matricule est déjà attribué à un autre agent.');
        }
    }

    /**
     * Valeurs lisibles pour le journal (dates en texte).
     *
     * @param  array<string, mixed>  $valeurs
     * @return array<string, mixed>
     */
    private static function journalisable(array $valeurs): array
    {
        return array_map(fn (mixed $v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d')
            : ($v instanceof \BackedEnum ? $v->value : $v), $valeurs);
    }
}
