<?php

namespace App\Modules\Noyau\Agents;

use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentCompteBancaire;
use App\Modules\Noyau\Models\AgentElementRemuneration;
use App\Modules\Noyau\Models\AgentEnfant;
use App\Modules\Noyau\Models\AgentTransfert;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Support\Dates;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Reporte une demande acceptée dans la fiche agent : carrière, formation, famille et enfants,
 * position, éléments de rémunération perçus, comptes bancaires, arrêté de transfert et photo.
 *
 * En complément d'une fiche existante (FUSION), rien n'est écrasé : une colonne n'est remplie
 * que si elle est vide, un enfant n'est ajouté que si la fiche n'en a aucun, un élément de
 * rémunération que si son type n'a pas de ligne en cours, un compte que s'il n'est pas déjà connu.
 */
final class RepriseDemande
{
    /**
     * Retourne la liste de ce qui a été repris (noms de colonnes ou de rubriques).
     *
     * @return list<string>
     */
    public function reprendre(Agent $agent, DemandeEnregistrement $demande): array
    {
        $donnees = $demande->donnees;
        $bloc = fn (string $cle): array => is_array($donnees[$cle] ?? null) ? $donnees[$cle] : [];
        $administratif = $bloc('administratif');
        $formation = $bloc('formation');
        $famille = $bloc('famille');
        $position = $bloc('position');

        $repris = [];
        $colonnes = [
            'date_arrete_admission' => $administratif['date_arrete_admission'] ?? null,
            'grade_engagement_id' => Agent::idDe('grade', $administratif['grade_engagement_code'] ?? null),
            'reference_arrete_admission' => $administratif['reference_arrete_admission'] ?? null,
            'reference_avancement_grade' => $administratif['reference_avancement_grade'] ?? null,
            'niveau_etudes_id' => Agent::idDe('niveau_etudes', $formation['niveau_etudes_code'] ?? null),
            'domaine_etudes' => $formation['domaine_etudes'] ?? null,
            'formation_complementaire' => $formation['formation_complementaire'] ?? null,
            'besoin_formation' => ($formation['besoin_formation'] ?? false) === true ? true : null,
            'domaine_formation_souhaite' => $formation['domaine_formation_souhaite'] ?? null,
            'position_administrative_id' => Agent::idDe('position_administrative', $position['position_administrative_code'] ?? null),
            'etat_civil_id' => Agent::idDe('etat_civil', $famille['etat_civil_code'] ?? null),
            'nom_conjoint' => $famille['nom_conjoint'] ?? null,
            'contact_famille' => $famille['contact_famille'] ?? null,
            'nombre_enfants' => is_int($famille['nombre_enfants'] ?? null) && $famille['nombre_enfants'] > 0 ? $famille['nombre_enfants'] : null,
        ];
        foreach ($colonnes as $colonne => $valeur) {
            $actuelle = $agent->getAttribute($colonne);
            // false et 0 sont les valeurs par défaut de la fiche : on les considère comme vides.
            if ($valeur !== null && ($actuelle === null || $actuelle === false || $actuelle === 0)) {
                $agent->setAttribute($colonne, $valeur);
                $repris[] = $colonne;
            }
        }

        $photo = $demande->photo;
        if ($agent->photo_document_id === null && $photo !== null) {
            $agent->photo_document_id = $photo->document_id;
            $repris[] = 'photo';
        }
        $agent->save();

        /** @var list<array<string, mixed>> $enfants */
        $enfants = is_array($famille['enfants'] ?? null) ? $famille['enfants'] : [];
        if ($enfants !== [] && ! $agent->enfants()->exists()) {
            foreach ($enfants as $enfant) {
                AgentEnfant::query()->create([
                    'agent_id' => $agent->id,
                    'nom_complet' => $enfant['nom_complet'] ?? '',
                    'date_naissance' => $enfant['date_naissance'] ?? null,
                ]);
            }
            $repris[] = 'enfants';
        }

        if ($this->remuneration($agent, $donnees['remuneration'] ?? [])) {
            $repris[] = 'remuneration';
        }
        if ($this->comptes($agent, $donnees['comptes_bancaires'] ?? [])) {
            $repris[] = 'comptes_bancaires';
        }

        $reference = $position['reference_arrete_transfert'] ?? null;
        if (is_string($reference)
            && ! AgentTransfert::query()->where('agent_id', $agent->id)->where('reference_arrete', $reference)->exists()) {
            AgentTransfert::query()->create([
                'uuid' => (string) Str::uuid(),
                'agent_id' => $agent->id,
                'reference_arrete' => $reference,
                'date_arrete' => $position['date_arrete_transfert'] ?? null,
            ]);
            $repris[] = 'transfert';
        }

        return $repris;
    }

    /** Seuls les éléments perçus sont enregistrés (règle DEAMB). */
    private function remuneration(Agent $agent, mixed $elements): bool
    {
        $ajout = false;
        $enCours = $agent->elementsEnCours()->pluck('type_id')->all();
        foreach (is_array($elements) ? $elements : [] as $element) {
            $type = is_array($element) && ($element['percu'] ?? false) === true
                ? Agent::idDe('type_element_remuneration', $element['type_code'] ?? null) : null;
            if ($type === null || in_array($type, $enCours, true)) {
                continue;
            }
            AgentElementRemuneration::query()->create([
                'agent_id' => $agent->id,
                'type_id' => $type,
                'percu' => true,
                'date_debut' => Dates::aujourdhui(),
            ]);
            $enCours[] = $type;
            $ajout = true;
        }

        return $ajout;
    }

    /** Un numéro déjà rattaché à un autre agent bloque l'acceptation (409). */
    private function comptes(Agent $agent, mixed $comptes): bool
    {
        $ajout = false;
        $aUnPrincipal = $agent->comptesBancaires()->where('principal', true)->exists();
        foreach (is_array($comptes) ? $comptes : [] as $compte) {
            $banque = is_array($compte) ? Agent::idDe('banque', $compte['banque_code'] ?? null) : null;
            if ($banque === null || ! is_string($compte['numero_chiffre'] ?? null)) {
                continue;
            }
            $numero = Crypt::decryptString($compte['numero_chiffre']);
            $empreinte = AgentCompteBancaire::empreinte($numero);
            $connu = AgentCompteBancaire::query()->where('numero_empreinte', $empreinte)->whereNull('date_fin')->first();
            if ($connu !== null && $connu->agent_id !== $agent->id) {
                throw new ConflictHttpException('Le compte bancaire se terminant par '.substr($numero, -4).' est déjà rattaché à un autre agent.');
            }
            if ($connu !== null) {
                continue;
            }
            $principal = ! $aUnPrincipal && ($compte['principal'] ?? false) === true;
            AgentCompteBancaire::query()->create([
                'uuid' => (string) Str::uuid(),
                'agent_id' => $agent->id,
                'banque_id' => $banque,
                'numero_chiffre' => $compte['numero_chiffre'],
                'numero_fin' => substr($numero, -4),
                'numero_empreinte' => $empreinte,
                'principal' => $principal,
                'date_debut' => Dates::aujourdhui(),
            ]);
            $aUnPrincipal = $aUnPrincipal || $principal;
            $ajout = true;
        }

        return $ajout;
    }
}
