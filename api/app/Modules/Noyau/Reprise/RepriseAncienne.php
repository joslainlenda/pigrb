<?php

namespace App\Modules\Noyau\Reprise;

use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Demandes\SaisieDemande;
use App\Modules\Noyau\Demandes\Telephone;
use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentAffectation;
use App\Modules\Noyau\Models\AgentCompteBancaire;
use App\Modules\Noyau\Models\AgentElementRemuneration;
use App\Modules\Noyau\Models\AgentEnfant;
use App\Modules\Noyau\Models\AgentTransfert;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Noyau\Support\Matricule;
use DateTimeImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reprise des agents de l'ancienne application (base MySQL « topdirect ») à partir d'un dump.
 *
 * Tables lues : agents, divisions, offices (les bureaux) et enfants. Les comptes utilisateurs,
 * mots de passe et rôles de l'ancienne application ne sont pas repris : les comptes sont recréés
 * et activés par lien. Les photos (avatar) ne sont pas dans le dump : elles sont seulement comptées.
 *
 * La reprise est idempotente : un agent dont l'identifiant ancien figure déjà dans id_ancien est
 * laissé tel quel. Sans « executer », tout est fait dans une transaction annulée à la fin, ce qui
 * vérifie aussi les contraintes de la base sans rien écrire.
 */
final class RepriseAncienne
{
    /** Colonne ancienne → élément de rémunération (perçu si la valeur est strictement positive). */
    private const ELEMENTS = [
        'salaire_base' => 'SALAIRE_BASE',
        'prime_direction' => 'PRIME_DIRECTION',
        'prime_etat' => 'PRIME_ETAT',
        'frap' => 'FRAP',
    ];

    private Rapport $rapport;

    private Correspondances $correspondances;

    /** @var array<string, array<string, string|null>> */
    private array $divisions = [];

    /** @var array<string, array<string, string|null>> */
    private array $bureaux = [];

    /** @var array<string, list<string>> id agent ancien → noms des enfants */
    private array $enfants = [];

    public function __construct(private readonly Journal $journal) {}

    public function executer(string $dump, ?string $fichierCorrespondances, bool $ecrire): Rapport
    {
        $this->rapport = new Rapport;
        $this->correspondances = new Correspondances($fichierCorrespondances);
        $tables = LecteurDump::lire($dump, ['agents', 'divisions', 'offices', 'enfants']);

        foreach ($tables['divisions'] as $ligne) {
            $this->divisions[(string) $ligne['id']] = $ligne;
        }
        foreach ($tables['offices'] as $ligne) {
            $this->bureaux[(string) $ligne['id']] = $ligne;
        }
        foreach ($tables['enfants'] as $ligne) {
            $nom = self::texte($ligne['name']);
            if ($ligne['status'] !== '0' && $nom !== null && $ligne['agent_id'] !== null) {
                $this->enfants[$ligne['agent_id']][] = mb_strtoupper(mb_substr($nom, 0, 200));
            }
        }

        DB::beginTransaction();
        try {
            foreach ($tables['agents'] as $ligne) {
                $this->rapport->compter('agents_lus');
                $this->agent($ligne);
            }
            if ($ecrire) {
                $this->journal->enregistrer('noyau.reprise.executer', 'reprise', null, null, $this->rapport->compteurs);
                DB::commit();
            } else {
                DB::rollBack();
            }
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $this->rapport;
    }

    /** @param array<string, string|null> $a */
    private function agent(array $a): void
    {
        $id = (string) $a['id'];
        if (Agent::query()->where('id_ancien', $id)->exists()) {
            $this->rapport->compter('agents_deja_repris');

            return;
        }

        $nom = self::texte($a['name']);
        if ($nom === null) {
            $this->rapport->ignorer($id, 'nom absent');

            return;
        }
        $sexe = $this->correspondances->sexe($a['gender']);
        if ($sexe === null) {
            $this->inconnue('sexe', $a['gender']);
            $this->rapport->ignorer($id, 'sexe non reconnu');

            return;
        }
        $structure = $this->structure($a);
        if ($structure === null) {
            $this->rapport->ignorer($id, 'structure non reconnue');

            return;
        }
        $matricule = $this->matricule($id, $a['matricule']);
        if ($matricule !== null && Agent::query()->where('matricule', $matricule)->exists()) {
            $this->rapport->ignorer($id, 'matricule déjà présent dans la nouvelle base');

            return;
        }

        $enfants = $this->enfants[$id] ?? [];
        $nombreEnfants = max(count($enfants), max(0, (int) ($a['nb_enfants'] ?? 0)));
        if ($nombreEnfants > 30) {
            $this->rapport->avertir($id, 'nombre d\'enfants supérieur à 30, ramené au nombre de noms connus');
            $nombreEnfants = min(30, count($enfants));
        }

        $agent = Agent::query()->create([
            'uuid' => (string) Str::uuid(),
            'id_ancien' => $id,
            'matricule' => $matricule,
            'matricule_statut' => $matricule === null ? 'NON_ATTRIBUE' : 'ATTRIBUE',
            'nom' => mb_strtoupper($this->borne($id, $nom, 100, 'nom')),
            'postnom' => mb_strtoupper($this->borne($id, self::texte($a['middlename']) ?? '', 100, 'postnom')),
            'prenom' => mb_convert_case($this->borne($id, self::texte($a['firstname']) ?? '', 100, 'prénom'), MB_CASE_TITLE),
            'sexe' => $sexe,
            'date_naissance' => $this->date($id, $a['birthday'], 'date de naissance'),
            'ville_naissance' => $this->bornee($id, $a['city'], 100, 'ville'),
            'pays_naissance' => $this->bornee($id, $a['country'], 100, 'pays'),
            'adresse' => $this->bornee($id, $a['address'], 500, 'adresse'),
            'telephone' => $this->telephone($id, $a['phone'], 'téléphone'),
            'email' => $this->email($id, $a['email']),
            'grade_id' => $this->referentiel('grade', $a['grade_actuel']),
            'grade_engagement_id' => $this->referentiel('grade', $a['grade_arrete_admiss']),
            'date_arrete_admission' => $this->date($id, $a['date_arrete_admiss'], 'date de l\'arrêté d\'admission'),
            'reference_arrete_admission' => $this->bornee($id, $a['reference_arrete_admiss'], 255, 'référence d\'admission'),
            'reference_avancement_grade' => $this->bornee($id, $a['reference_doc_avance_grade'], 255, 'référence d\'avancement'),
            'niveau_etudes_id' => $this->referentiel('niveau_etudes', $a['studies_level']),
            'domaine_etudes' => $this->bornee($id, $a['domain'], 255, 'domaine d\'études'),
            'besoin_formation' => (int) ($a['besoin_formation'] ?? 0) > 0,
            'domaine_formation_souhaite' => $this->bornee($id, $a['domaine_formation'], 255, 'domaine de formation'),
            'position_administrative_id' => $this->referentiel('position_administrative', $a['position']),
            'etat_civil_id' => $this->referentiel('etat_civil', $a['etat_civil']),
            'nom_conjoint' => $this->bornee($id, $a['conjoint'], 200, 'conjoint'),
            'contact_famille' => $this->telephone($id, $a['telephone_famille'], 'téléphone de la famille'),
            'nombre_enfants' => $nombreEnfants,
            'statut' => $a['status'] === '0' ? StatutAgent::Inactif : StatutAgent::Actif,
            'statut_date' => Dates::aujourdhui(),
        ]);
        $this->rapport->compter('agents_crees');

        $dateService = $this->date($id, $a['date_mise_service'], 'date de mise en service');
        AgentAffectation::query()->create([
            'agent_id' => $agent->id,
            'structure_id' => $structure->id,
            'reference_commission' => $this->bornee($id, $a['reference_mise_service'], 255, 'référence de mise en service'),
            'date_commission' => $dateService,
            'date_debut' => $dateService ?? Dates::aujourdhui(),
        ]);
        $this->rapport->compter('affectations');

        foreach ($enfants as $enfant) {
            AgentEnfant::query()->create(['agent_id' => $agent->id, 'nom_complet' => $enfant]);
        }
        $this->rapport->compter('enfants', count($enfants));

        foreach (self::ELEMENTS as $colonne => $code) {
            $type = Agent::idDe('type_element_remuneration', $code);
            if ($type !== null && (int) ($a[$colonne] ?? 0) > 0) {
                AgentElementRemuneration::query()->create([
                    'agent_id' => $agent->id, 'type_id' => $type, 'percu' => true, 'date_debut' => Dates::aujourdhui(),
                ]);
                $this->rapport->compter('elements_remuneration');
            }
        }

        $this->compte($agent, $id, $a['compte']);
        $this->transfert($agent, $id, $a['mobilite'], $a['date_transfert']);

        if (self::texte($a['avatar']) !== null) {
            $this->rapport->compter('photos_non_reprises');
        }
    }

    /** @param array<string, string|null> $a */
    private function structure(array $a): ?Structure
    {
        $bureauAncien = $a['bureau_id'] !== null && $a['bureau_id'] !== '0' ? $this->bureaux[$a['bureau_id']] ?? null : null;
        $divisionId = $a['division_id'] !== null && $a['division_id'] !== '0' ? $a['division_id'] : $bureauAncien['division_id'] ?? null;
        $divisionAncienne = $divisionId !== null ? $this->divisions[$divisionId] ?? null : null;

        $division = null;
        if ($divisionAncienne !== null) {
            $division = $this->correspondances->structure('divisions', (string) $divisionId, $divisionAncienne['name'], $divisionAncienne['description']);
            if ($division === null) {
                $this->rapport->structuresInconnues['divisions'][(string) $divisionId] = (string) $divisionAncienne['name'];
            }
        }
        if ($bureauAncien !== null) {
            $bureau = $this->correspondances->structure('bureaux', (string) $a['bureau_id'], $bureauAncien['name'], $bureauAncien['description'], $division);
            if ($bureau !== null) {
                return $bureau;
            }
            $this->rapport->structuresInconnues['bureaux'][(string) $a['bureau_id']] = (string) $bureauAncien['name'];

            return null;
        }

        return $division;
    }

    private function matricule(string $id, ?string $brut): ?string
    {
        $texte = self::texte($brut);
        if ($texte === null || in_array(Correspondances::simplifier($texte), ['nu', 'na', 'neant', 'sansmatricule'], true)) {
            return null;
        }
        $matricule = Matricule::normaliser(preg_replace('/[.\-\/]/', '', $texte) ?? $texte);
        if ($matricule === null) {
            $this->rapport->avertir($id, 'matricule illisible, repris comme N.U');
        }

        return $matricule;
    }

    private function compte(Agent $agent, string $id, ?string $brut): void
    {
        $texte = self::texte($brut);
        $banque = Agent::idDe('banque', 'FBN');
        if ($texte === null || $banque === null) {
            return;
        }
        $numero = SaisieDemande::numeroCompte($texte);
        if (preg_match('/^[A-Z0-9]{5,34}$/', $numero) !== 1) {
            $this->rapport->avertir($id, 'numéro de compte illisible, non repris');

            return;
        }
        $empreinte = AgentCompteBancaire::empreinte($numero);
        if (AgentCompteBancaire::query()->where('numero_empreinte', $empreinte)->whereNull('date_fin')->exists()) {
            $this->rapport->avertir($id, 'numéro de compte déjà rattaché à un autre agent, non repris');

            return;
        }
        AgentCompteBancaire::query()->create([
            'uuid' => (string) Str::uuid(),
            'agent_id' => $agent->id,
            'banque_id' => $banque,
            'numero_chiffre' => Crypt::encryptString($numero),
            'numero_fin' => substr($numero, -4),
            'numero_empreinte' => $empreinte,
            'principal' => true,
            'date_debut' => Dates::aujourdhui(),
        ]);
        $this->rapport->compter('comptes_bancaires');
    }

    /**
     * L'ancienne base ne garde ni référence ni objet de l'arrêté de transfert : la mobilité et la
     * date sont conservées en commentaire, la référence est à compléter dans la fiche.
     */
    private function transfert(Agent $agent, string $id, ?string $mobilite, ?string $dateBrute): void
    {
        $mobilite = self::texte($mobilite);
        $dateBrute = self::texte($dateBrute);
        $sansObjet = $mobilite === null || in_array(Correspondances::simplifier($mobilite), ['0', 'non', 'aucun', 'aucune', 'neant'], true);
        if ($sansObjet && $dateBrute === null) {
            return;
        }
        $details = array_filter(['mobilité : '.$mobilite => $mobilite !== null, 'date : '.$dateBrute => $dateBrute !== null]);
        AgentTransfert::query()->create([
            'uuid' => (string) Str::uuid(),
            'agent_id' => $agent->id,
            'reference_arrete' => 'À compléter',
            'date_arrete' => $this->date($id, $dateBrute, 'date de transfert'),
            'commentaire' => mb_substr('Repris de l\'ancienne application ('.implode(' ; ', array_keys($details)).').', 0, 1000),
        ]);
        $this->rapport->compter('transferts');
    }

    private function referentiel(string $table, ?string $valeur): ?int
    {
        $id = $this->correspondances->referentiel($table, $valeur);
        if ($id === null) {
            $this->inconnue($table, $valeur);
        }

        return $id;
    }

    private function inconnue(string $rubrique, ?string $valeur): void
    {
        $texte = self::texte($valeur);
        if ($texte !== null) {
            $this->rapport->inconnue($rubrique, $texte);
        }
    }

    /** Date lue sous les formats courants ; nulle (avec avertissement) si illisible ou improbable. */
    private function date(string $id, ?string $brut, string $libelle): ?string
    {
        $texte = self::texte($brut);
        if ($texte === null || str_starts_with($texte, '0000-00-00')) {
            return null;
        }
        $texte = preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?.*$/', '', $texte) ?? $texte;
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d'] as $format) {
            // Les avertissements (31/02, 13e mois…) écartent les dates que PHP « corrigerait ».
            $date = DateTimeImmutable::createFromFormat('!'.$format, $texte);
            if ($date !== false && DateTimeImmutable::getLastErrors() === false
                && (int) $date->format('Y') >= 1900 && $date->format('Y-m-d') <= Dates::aujourdhui()) {
                return $date->format('Y-m-d');
            }
        }
        $this->rapport->avertir($id, "{$libelle} illisible, non reprise");

        return null;
    }

    private function telephone(string $id, ?string $brut, string $libelle): ?string
    {
        $texte = self::texte($brut);
        if ($texte === null) {
            return null;
        }
        $telephone = Telephone::normaliser($texte);
        if ($telephone === null) {
            $this->rapport->avertir($id, "{$libelle} illisible, non repris");
        }

        return $telephone;
    }

    private function email(string $id, ?string $brut): ?string
    {
        $texte = self::texte($brut);
        if ($texte === null) {
            return null;
        }
        $email = mb_strtolower($texte);
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->rapport->avertir($id, 'adresse électronique invalide, non reprise');

            return null;
        }

        return $email;
    }

    private function bornee(string $id, ?string $brut, int $max, string $libelle): ?string
    {
        $texte = self::texte($brut);

        return $texte === null ? null : $this->borne($id, $texte, $max, $libelle);
    }

    private function borne(string $id, string $texte, int $max, string $libelle): string
    {
        if (mb_strlen($texte) > $max) {
            $this->rapport->avertir($id, "{$libelle} trop long, tronqué à {$max} caractères");

            return mb_substr($texte, 0, $max);
        }

        return $texte;
    }

    /** Espaces resserrés ; null pour une valeur vide. */
    private static function texte(?string $valeur): ?string
    {
        $texte = trim(preg_replace('/\s+/u', ' ', (string) $valeur) ?? '');

        return $texte === '' ? null : $texte;
    }
}
