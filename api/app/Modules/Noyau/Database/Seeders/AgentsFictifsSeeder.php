<?php

namespace App\Modules\Noyau\Database\Seeders;

use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentAffectation;
use App\Modules\Noyau\Models\AgentCompteBancaire;
use App\Modules\Noyau\Models\AgentElementRemuneration;
use App\Modules\Noyau\Models\AgentEnfant;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Models\ValeurReferentiel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 482 agents FICTIFS répartis dans les 29 structures, avec un responsable par structure
 * (DIRECTEUR, CD, CB), avec formation, famille, éléments perçus et un compte bancaire inventé
 * (numéro fictif chiffré). Données inventées et reproductibles (graine fixe) ;
 * adresses en « .test », jamais délivrées. Ne s'exécute pas en production ni sur une base déjà peuplée.
 */
class AgentsFictifsSeeder extends Seeder
{
    public const NOMBRE_AGENTS = 482;

    private const NOMS = ['MUKENDI', 'KABONGO', 'TSHIBANDA', 'ILUNGA', 'KALALA', 'MBUYI', 'NGOY', 'KASONGO', 'LUMBU', 'MPOYI',
        'KABEYA', 'BAKAJIKA', 'MWAMBA', 'NZUZI', 'LUBAKI', 'MATONDO', 'NSIMBA', 'MAKIADI', 'KIALA', 'MAVUNGU',
        'LUKUSA', 'TSHIMANGA', 'MULUMBA', 'BANZA', 'KAZADI', 'MUTOMBO', 'NKULU', 'MBALA', 'LOKWA', 'BOLAMBA'];

    private const POSTNOMS = ['MBOMBO', 'KAPINGA', 'NGALULA', 'MUSAU', 'KANKU', 'BIAYI', 'NKONGOLO', 'MALU', 'KAYEMBE', 'NDAYA',
        'MASENGO', 'LUFULUABO', 'MUANDA', 'DIKIZEYA', 'NLANDU', 'KHONDE', 'MAYIMONA', 'LUZOLO', 'NGOMA', 'BOKETSHU'];

    /** prénom => sexe */
    private const PRENOMS = ['Jean' => 'M', 'Marie' => 'F', 'Joseph' => 'M', 'Grâce' => 'F', 'Patrick' => 'M', 'Chantal' => 'F',
        'Didier' => 'M', 'Esther' => 'F', 'Christian' => 'M', 'Nadine' => 'F', 'Fabrice' => 'M', 'Sarah' => 'F',
        'Héritier' => 'M', 'Rachel' => 'F', 'Junior' => 'M', 'Gloire' => 'F', 'Daniel' => 'M', 'Ruth' => 'F',
        'Olivier' => 'M', 'Merveille' => 'F', 'Serge' => 'M', 'Clarisse' => 'F', 'Trésor' => 'M', 'Josée' => 'F',
        'Éric' => 'M', 'Béatrice' => 'F', 'Albert' => 'M', 'Divine' => 'F', 'Cédric' => 'M', 'Prisca' => 'F'];

    private const VILLES = ['Kinshasa', 'Lubumbashi', 'Mbuji-Mayi', 'Kananga', 'Kisangani', 'Matadi', 'Bukavu', 'Goma', 'Kikwit', 'Mbandaka'];

    private const NIVEAUX = ['DOCTORAT', 'MASTER', 'LICENCE', 'LICENCE', 'LICENCE', 'GRADUAT', 'GRADUAT', 'D6'];

    private const DOMAINES = ['Économie', 'Finances publiques', 'Statistique', 'Droit', 'Gestion', 'Informatique', 'Sociologie'];

    private const ETATS_CIVILS = ['MARIE', 'MARIE', 'MARIE', 'CELIBATAIRE', 'CELIBATAIRE', 'VEUF', 'DIVORCE'];

    /** Éléments de rémunération et probabilité (en %) qu'un agent fictif les perçoive. */
    private const ELEMENTS = ['SALAIRE_BASE' => 85, 'PRIME_DIRECTION' => 70, 'PRIME_ETAT' => 40, 'PRIME_ANALYSE_MACRO' => 30, 'FRAP' => 60];

    private const GRADES_COURANTS = ['ATA1', 'ATA2', 'AGA1', 'AGA2', 'AA1', 'AA2', 'HUISSIER'];

    /** @var array<int, true> */
    private array $matricules = [];

    public function run(): void
    {
        if (app()->isProduction() || Agent::query()->exists()) {
            return;
        }

        mt_srand(2026);
        $grades = array_flip(ValeurReferentiel::codes('grade'));
        $structures = Structure::query()->orderBy('id')->get();

        // Effectif hors responsables : 6 à la direction, 4 par division, le reste réparti entre les bureaux.
        $bureaux = $structures->filter(fn (Structure $s) => $s->type->value === 'BUREAU')->values();
        $divisions = $structures->filter(fn (Structure $s) => $s->type->value === 'DIVISION');
        $reste = self::NOMBRE_AGENTS - $structures->count() - 6 - 4 * $divisions->count();

        DB::transaction(function () use ($structures, $bureaux, $grades, $reste) {
            $n = 0;
            foreach ($structures as $structure) {
                $this->creer($structure, $grades[$structure->type->gradeResponsable()], true, ++$n);

                $effectif = match ($structure->type->value) {
                    'DIRECTION' => 6,
                    'DIVISION' => 4,
                    default => intdiv($reste, $bureaux->count()) + ($bureaux->search($structure) < $reste % $bureaux->count() ? 1 : 0),
                };
                for ($i = 0; $i < $effectif; $i++) {
                    $grade = self::GRADES_COURANTS[mt_rand(0, count(self::GRADES_COURANTS) - 1)];
                    $this->creer($structure, $grades[$grade], false, ++$n);
                }
            }
        });
    }

    private function creer(Structure $structure, int $gradeId, bool $responsable, int $numero): void
    {
        $prenoms = array_keys(self::PRENOMS);
        $prenom = $prenoms[mt_rand(0, count($prenoms) - 1)];
        $nom = self::NOMS[mt_rand(0, count(self::NOMS) - 1)];
        $postnom = self::POSTNOMS[mt_rand(0, count(self::POSTNOMS) - 1)];
        $matricule = (! $responsable && mt_rand(1, 100) <= 5) ? null : $this->matriculeUnique();

        $niveau = self::NIVEAUX[mt_rand(0, count(self::NIVEAUX) - 1)];
        $etatCivil = self::ETATS_CIVILS[mt_rand(0, count(self::ETATS_CIVILS) - 1)];
        $nombreEnfants = $etatCivil === 'CELIBATAIRE' ? mt_rand(0, 1) : mt_rand(0, 6);
        $besoin = mt_rand(1, 100) <= 40;

        $agent = Agent::query()->create([
            'uuid' => (string) Str::uuid(),
            'matricule' => $matricule,
            'matricule_statut' => $matricule === null ? 'NON_ATTRIBUE' : 'ATTRIBUE',
            'nom' => $nom,
            'postnom' => $postnom,
            'prenom' => $prenom,
            'sexe' => self::PRENOMS[$prenom],
            'date_naissance' => sprintf('%d-%02d-%02d', mt_rand(1965, 1998), mt_rand(1, 12), mt_rand(1, 28)),
            'ville_naissance' => self::VILLES[mt_rand(0, count(self::VILLES) - 1)],
            'pays_naissance' => 'RD Congo',
            'telephone' => '+2438'.str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT),
            'email' => Str::ascii(strtolower("{$prenom}.{$nom}.{$numero}")).'@agents.pigrb.test',
            'grade_id' => $gradeId,
            'grade_engagement_id' => $this->id('grade', self::GRADES_COURANTS[mt_rand(3, count(self::GRADES_COURANTS) - 1)]),
            'date_arrete_admission' => sprintf('%d-%02d-%02d', mt_rand(1995, 2020), mt_rand(1, 12), mt_rand(1, 28)),
            'reference_arrete_admission' => sprintf('ARR-FICTIF/%04d/%d', $numero, mt_rand(1995, 2020)),
            'niveau_etudes_id' => $this->id('niveau_etudes', $niveau),
            'domaine_etudes' => $niveau === 'D6' ? null : self::DOMAINES[mt_rand(0, count(self::DOMAINES) - 1)],
            'besoin_formation' => $besoin,
            'domaine_formation_souhaite' => $besoin ? self::DOMAINES[mt_rand(0, count(self::DOMAINES) - 1)] : null,
            'position_administrative_id' => $this->id('position_administrative', mt_rand(1, 100) <= 92 ? 'ACTIVITE' : 'DETACHEMENT'),
            'etat_civil_id' => $this->id('etat_civil', $etatCivil),
            'nom_conjoint' => $etatCivil === 'MARIE' ? self::NOMS[mt_rand(0, count(self::NOMS) - 1)].' '.$prenoms[mt_rand(0, count($prenoms) - 1)] : null,
            'contact_famille' => '+2439'.str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT),
            'nombre_enfants' => $nombreEnfants,
            'statut' => (! $responsable && mt_rand(1, 100) <= 3) ? 'INACTIF' : 'ACTIF',
        ]);

        AgentAffectation::query()->create([
            'agent_id' => $agent->id,
            'structure_id' => $structure->id,
            'date_debut' => $debut = sprintf('%d-%02d-01', mt_rand(2010, 2025), mt_rand(1, 12)),
        ]);

        for ($i = 0; $i < $nombreEnfants; $i++) {
            AgentEnfant::query()->create([
                'agent_id' => $agent->id,
                'nom_complet' => $nom.' '.$prenoms[mt_rand(0, count($prenoms) - 1)],
                'date_naissance' => sprintf('%d-%02d-%02d', mt_rand(2000, 2024), mt_rand(1, 12), mt_rand(1, 28)),
            ]);
        }
        foreach (self::ELEMENTS as $code => $pourcentage) {
            if (mt_rand(1, 100) <= $pourcentage) {
                AgentElementRemuneration::query()->create([
                    'agent_id' => $agent->id, 'type_id' => $this->id('type_element_remuneration', $code),
                    'percu' => true, 'date_debut' => $debut,
                ]);
            }
        }
        if (mt_rand(1, 100) <= 90) {
            // Numéro inventé, préfixé 9999 et unique par agent : il ne peut désigner aucun compte réel connu.
            $numeroCompte = '9999'.str_pad((string) $numero, 8, '0', STR_PAD_LEFT).str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
            AgentCompteBancaire::query()->create([
                'uuid' => (string) Str::uuid(), 'agent_id' => $agent->id, 'banque_id' => $this->id('banque', 'FBN'),
                'numero_chiffre' => Crypt::encryptString($numeroCompte), 'numero_fin' => substr($numeroCompte, -4),
                'numero_empreinte' => AgentCompteBancaire::empreinte($numeroCompte),
                'principal' => true, 'date_debut' => $debut,
            ]);
        }
    }

    private function id(string $table, string $code): int
    {
        return Agent::idDe($table, $code) ?? throw new \LogicException("Code {$code} absent de reference.{$table}.");
    }

    private function matriculeUnique(): string
    {
        do {
            $matricule = mt_rand(1, 100) <= 60
                ? (string) mt_rand(1_000_000, 9_999_999)
                : (string) mt_rand(100_000, 999_999);
        } while (isset($this->matricules[(int) $matricule]));

        $this->matricules[(int) $matricule] = true;

        return $matricule;
    }
}
