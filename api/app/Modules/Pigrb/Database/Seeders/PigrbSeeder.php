<?php

namespace App\Modules\Pigrb\Database\Seeders;

use App\Modules\Noyau\Models\Module;
use App\Modules\Noyau\Models\Permission;
use App\Modules\Noyau\Models\Role;
use App\Modules\Pigrb\Acces\CataloguePigrb;
use App\Modules\Pigrb\Alertes\TypesAlerte;
use App\Modules\Pigrb\Donnees\CatalogueDonnees;
use App\Modules\Pigrb\Drb\CatalogueDrb;
use App\Modules\Pigrb\Evaluation\Methode;
use App\Modules\Pigrb\Models\CategorieRisque;
use App\Modules\Pigrb\Models\CritereDrb;
use App\Modules\Pigrb\Models\FamilleRisque;
use App\Modules\Pigrb\Models\MethodeEvaluation;
use App\Modules\Pigrb\Models\NatureRisque;
use App\Modules\Pigrb\Models\RegleAlerte;
use App\Modules\Pigrb\Models\SourceDonnees;
use App\Modules\Pigrb\Models\VariableEconomique;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Socle du module PIGRB : permissions, rôles, familles R1 à R7 (libellés de la référence),
 * catégories (les 43 sous-catégories de l'ancienne application, doublons « Autre » fusionnés),
 * natures du risque et première version provisoire de la méthode d'évaluation. Idempotent.
 * À lancer après le socle du noyau (module PIGRB).
 *
 * Les sous-catégories restent vides : la liste est à fournir par la DEAMB (proposition, question 1).
 */
class PigrbSeeder extends Seeder
{
    /** @var array<string, string> */
    public const FAMILLES = [
        'R1' => 'Risques macroéconomiques',
        'R2' => 'Risques liés à la dette publique',
        'R3' => 'Risques liés aux entreprises publiques et aux PPP',
        'R4' => 'Risques du secteur bancaire et financier',
        'R5' => 'Risques spécifiques',
        'R6' => 'Risques institutionnels et liés aux institutions financières internationales',
        'R7' => 'Risques climatiques',
    ];

    /**
     * famille => [code => [libellé, id dans l'ancienne table sub_categories]]
     *
     * @var array<string, array<string, array{0: string, 1: int}>>
     */
    public const CATEGORIES = [
        'R1' => [
            'R1_CROISSANCE' => ['Croissance', 1],
            'R1_INFLATION' => ['Inflation', 2],
            'R1_CHANGE' => ['Taux de change', 3],
            'R1_MATIERES_PREMIERES' => ['Cours des matières premières', 4],
            'R1_ECONOMIE_CHINOISE' => ['Évolution de l\'économie chinoise', 5],
            'R1_RUSSIE_UKRAINE' => ['Guerre Russie-Ukraine', 6],
            'R1_AUTRES' => ['Autres chocs externes', 7],
        ],
        'R2' => [
            'R2_REFINANCEMENT' => ['Refinancement', 8],
            'R2_TAUX_INTERET' => ['Taux d\'intérêt', 9],
            'R2_CHANGE' => ['Taux de change', 10],
            'R2_GARANTIES' => ['Garanties', 11],
            'R2_NOUVELLES_EMISSIONS' => ['Profil des nouvelles émissions', 40],
            'R2_AUTRES' => ['Autres risques liés à la dette', 42],
        ],
        'R3' => [
            'R3_ENTREPRISES' => ['Entreprises publiques', 12],
            'R3_ETABLISSEMENTS' => ['Établissements publics', 13],
            'R3_PPP' => ['Partenariats public-privé (PPP)', 14],
            'R3_SITUATION_FINANCIERE' => ['Situation financière', 15],
            'R3_BESOINS_FINANCEMENT' => ['Besoins de financement', 16],
            'R3_AUTRES' => ['Autres risques des entreprises publiques et PPP', 43],
        ],
        'R4' => [
            'R4_CREDIT' => ['Risque de crédit', 17],
            'R4_LIQUIDITE' => ['Liquidité', 18],
            'R4_SYSTEMIQUE' => ['Risque systémique', 19],
            'R4_AUTRES' => ['Autres vulnérabilités financières', 20],
        ],
        'R5' => [
            'R5_CATASTROPHES' => ['Catastrophes naturelles', 21],
            'R5_SANTE' => ['Santé', 22],
            'R5_SECURITE' => ['Sécurité', 23],
            'R5_EVENEMENTS' => ['Événements', 24],
            'R5_POLITIQUES' => ['Politiques', 25],
            'R5_AUTRES' => ['Autres chocs spécifiques', 26],
        ],
        'R6' => [
            'R6_MASSE_SALARIALE' => ['Masse salariale', 27],
            'R6_RETRAITE' => ['Retraite', 28],
            'R6_POLITIQUE_FISCALE' => ['Politique fiscale', 29],
            'R6_AIDE_EXTERIEURE' => ['Aide extérieure', 30],
            'R6_PACTE_STABILITE' => ['Pacte de stabilité', 31],
            'R6_INVESTISSEMENTS' => ['Investissements', 32],
            'R6_PROGRAMMES_FMI' => ['Programmes liés au FMI', 33],
            'R6_AUTRES' => ['Autres risques institutionnels', 41],
        ],
        'R7' => [
            'R7_PLUIES_INTENSES' => ['Pluies intenses', 34],
            'R7_SECHERESSES' => ['Sécheresses', 35],
            'R7_INONDATIONS' => ['Inondations', 36],
            'R7_CANICULES' => ['Canicules', 37],
            'R7_EROSIONS' => ['Érosions', 38],
            'R7_AUTRES' => ['Autres aléas climatiques', 39],
        ],
    ];

    /** @var array<string, array{0: string, 1: string}> code => [axe, libellé] */
    public const NATURES = [
        'ENDOGENE' => ['ORIGINE', 'Endogène'],
        'EXOGENE' => ['ORIGINE', 'Exogène'],
        'DIRECT' => ['MODE', 'Direct'],
        'INDIRECT' => ['MODE', 'Indirect'],
        'EXPLICITE' => ['CARACTERE', 'Explicite'],
        'CONTINGENT' => ['CARACTERE', 'Éventuel ou contingent'],
    ];

    public function run(): void
    {
        $this->acces();

        $ordre = 0;
        foreach (self::FAMILLES as $code => $libelle) {
            $famille = FamilleRisque::query()->updateOrCreate(['code' => $code], ['libelle' => $libelle, 'ordre' => ++$ordre]);
            $rang = 0;
            foreach (self::CATEGORIES[$code] as $codeCategorie => [$libelleCategorie, $ancien]) {
                CategorieRisque::query()->updateOrCreate(['code' => $codeCategorie], [
                    'famille_id' => $famille->id,
                    'libelle' => $libelleCategorie,
                    'ordre' => ++$rang,
                    'id_ancien' => (string) $ancien,
                ]);
            }
        }

        $ordre = 0;
        foreach (self::NATURES as $code => [$axe, $libelle]) {
            NatureRisque::query()->updateOrCreate(['code' => $code], ['axe' => $axe, 'libelle' => $libelle, 'ordre' => ++$ordre]);
        }

        // Première version de la méthode : valeurs provisoires de l'ancienne application, en
        // attendant la validation de la DEAMB. Une version existante n'est jamais réécrite.
        MethodeEvaluation::query()->firstOrCreate(['code' => 'PROVISOIRE_2026'], [
            'uuid' => (string) Str::uuid(),
            'libelle' => 'Valeurs provisoires reprises de l\'ancienne application',
            'statut' => 'PROVISOIRE',
            'date_effet' => '2026-01-01',
            'regles' => Methode::PROVISOIRE,
            'commentaire' => 'Bornes et classes à valider par la DEAMB (proposition PIGRB, section 6, questions 2 à 4).',
        ]);

        // Règles d'alerte initiales (étape 5d) : valeurs provisoires, à valider par la DEAMB.
        // Une règle existante n'est jamais réécrite : l'administrateur PIGRB a pu la régler.
        $ordre = 0;
        foreach (TypesAlerte::REGLES_INITIALES as $code => [$type, $libelle, $niveau, $actif, $classe, $seuil, $delai]) {
            RegleAlerte::query()->firstOrCreate(['code' => $code], [
                'uuid' => (string) Str::uuid(),
                'type' => $type,
                'libelle' => $libelle,
                'niveau' => $niveau,
                'actif' => $actif,
                'classe_code' => $classe,
                'seuil' => $seuil,
                'delai_jours' => $delai,
                'ordre' => ++$ordre,
            ]);
        }

        // Étape 5h : critères de sélection de la DRB, valeurs provisoires à valider par la DEAMB.
        // Un critère existant n'est jamais réécrit.
        $ordre = 0;
        foreach (CatalogueDrb::CRITERES_INITIAUX as $code => [$type, $libelle, $actif, $classe, $seuil]) {
            CritereDrb::query()->firstOrCreate(['code' => $code], [
                'uuid' => (string) Str::uuid(),
                'type' => $type,
                'libelle' => $libelle,
                'actif' => $actif,
                'classe_code' => $classe,
                'seuil' => $seuil,
                'ordre' => ++$ordre,
            ]);
        }

        // Étape 5e : catalogue provisoire des variables et sources ; rien n'est réécrit.
        $ordre = 0;
        foreach (CatalogueDonnees::VARIABLES_INITIALES as $code => [$libelle, $unite, $domaine, $description]) {
            VariableEconomique::query()->firstOrCreate(['code' => $code], [
                'libelle' => $libelle, 'unite' => $unite, 'domaine' => $domaine, 'description' => $description, 'ordre' => ++$ordre,
            ]);
        }
        $ordre = 0;
        foreach (CatalogueDonnees::SOURCES_INITIALES as $code => [$libelle, $type, $url]) {
            SourceDonnees::query()->firstOrCreate(['code' => $code], [
                'libelle' => $libelle, 'type' => $type, 'url' => $url, 'ordre' => ++$ordre,
            ]);
        }
    }

    private function acces(): void
    {
        $module = Module::query()->firstOrCreate(['code' => CataloguePigrb::MODULE], ['libelle' => 'Gestion des risques budgétaires']);

        $permissions = [];
        foreach (CataloguePigrb::PERMISSIONS as $code => [$libelle, $sensible, $limitee]) {
            $permissions[$code] = Permission::query()->updateOrCreate(['code' => $code], [
                'module_id' => $module->id,
                'libelle' => $libelle,
                'sensible' => $sensible,
                'limitee_au_perimetre' => $limitee,
            ])->id;
        }

        foreach (CataloguePigrb::ROLES as $code => [$libelle, $description, $codes]) {
            $role = Role::query()->updateOrCreate(['code' => $code], [
                'libelle' => $libelle,
                'description' => $description,
                'module_id' => $module->id,
                'systeme' => true,
            ]);
            $role->permissions()->sync(array_map(fn (string $p) => $permissions[$p] ?? throw new \LogicException("Permission inconnue : {$p}"), $codes));
        }
    }
}
