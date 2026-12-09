<?php

namespace App\Modules\Noyau\Reprise;

use App\Modules\Noyau\Enums\TypeStructure;
use App\Modules\Noyau\Models\Structure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Traduit les valeurs libres de l'ancienne base en codes du nouveau modèle.
 *
 * Une valeur est reconnue si, une fois simplifiée (minuscules, sans accents ni ponctuation),
 * elle égale le code ou le libellé d'une valeur du référentiel, ou un alias connu. Le fichier
 * de correspondances (JSON, facultatif) complète ces règles : il est préparé après une première
 * exécution à blanc, à partir des valeurs signalées comme inconnues.
 *
 * Format du fichier :
 * {
 *   "divisions": {"3": "DIV-SR"},            identifiant ancien → code de structure
 *   "bureaux": {"12": "BUR-SR-PRIM"},
 *   "grade": {"Attaché 1ère cl.": "ATA1"},   valeur ancienne → code
 *   "niveau_etudes": {}, "position_administrative": {}, "etat_civil": {}, "sexe": {"Masc": "M"}
 * }
 */
final class Correspondances
{
    public const REFERENTIELS = ['grade', 'niveau_etudes', 'position_administrative', 'etat_civil'];

    /** Alias usuels, déjà simplifiés. */
    private const ALIAS = [
        'grade' => [
            'dir' => 'DIRECTEUR', 'chefdedivision' => 'CD', 'chefdebureau' => 'CB', 'huissier' => 'HUISSIER',
            'attache1' => 'ATA1', 'attache2' => 'ATA2', 'attachedadministration1' => 'ATA1', 'attachedadministration2' => 'ATA2',
            'attachedadministrationde1ereclasse' => 'ATA1', 'attachedadministrationde2emeclasse' => 'ATA2',
            'agentdadministration1' => 'AGA1', 'agentdadministration2' => 'AGA2',
            'agentdadministrationde1ereclasse' => 'AGA1', 'agentdadministrationde2emeclasse' => 'AGA2',
            'agentauxiliaire1' => 'AA1', 'agentauxiliaire2' => 'AA2',
            'agentauxiliairede1ereclasse' => 'AA1', 'agentauxiliairede2emeclasse' => 'AA2',
        ],
        'niveau_etudes' => [
            'doctorat' => 'DOCTORAT', 'phd' => 'DOCTORAT', 'docteur' => 'DOCTORAT',
            'master' => 'MASTER', 'dea' => 'MASTER', 'des' => 'MASTER',
            'licence' => 'LICENCE', 'licencie' => 'LICENCE', 'l2' => 'LICENCE', 'bac5' => 'LICENCE',
            'graduat' => 'GRADUAT', 'gradue' => 'GRADUAT', 'g3' => 'GRADUAT', 'bac3' => 'GRADUAT',
            'd6' => 'D6', 'diplomedetat' => 'D6', 'etat' => 'D6',
        ],
        'position_administrative' => [
            'activite' => 'ACTIVITE', 'actif' => 'ACTIVITE', 'enservice' => 'ACTIVITE',
            'detachement' => 'DETACHEMENT', 'detache' => 'DETACHEMENT',
            'disponibilite' => 'DISPONIBILITE', 'suspension' => 'SUSPENSION', 'suspendu' => 'SUSPENSION',
        ],
        'etat_civil' => [
            'marie' => 'MARIE', 'mariee' => 'MARIE', 'celibataire' => 'CELIBATAIRE',
            'veuf' => 'VEUF', 'veuve' => 'VEUF', 'divorce' => 'DIVORCE', 'divorcee' => 'DIVORCE',
        ],
        'sexe' => [
            'm' => 'M', 'h' => 'M', 'masculin' => 'M', 'homme' => 'M', 'male' => 'M',
            'f' => 'F', 'feminin' => 'F', 'femme' => 'F', 'female' => 'F',
        ],
    ];

    /** Mots sans valeur discriminante dans les noms de structures. */
    private const MOTS_VIDES = ['division', 'bureau', 'secteur', 'secteurs', 'de', 'des', 'du', 'la', 'le', 'les', 'et', 'd', 'l', 'enquetes', 'en'];

    /** @var array<string, array<string, int>> table → valeur simplifiée → id */
    private array $index = [];

    /** @var array<string, array<string, string>> rubrique → clé → code (fichier) */
    private array $fichier = [];

    /** @var array<string, Structure> */
    private array $structures = [];

    public function __construct(?string $cheminFichier = null)
    {
        if ($cheminFichier !== null) {
            $contenu = @file_get_contents($cheminFichier);
            $json = $contenu === false ? null : json_decode($contenu, true);
            if (! is_array($json)) {
                throw new RuntimeException("Fichier de correspondances illisible ou JSON invalide : {$cheminFichier}");
            }
            foreach ($json as $rubrique => $valeurs) {
                if (! is_array($valeurs)) {
                    continue;
                }
                foreach ($valeurs as $cle => $code) {
                    if (! is_string($code)) {
                        throw new RuntimeException("Correspondance invalide pour « {$cle} » : le code doit être une chaîne.");
                    }
                    $cleSimple = in_array($rubrique, ['divisions', 'bureaux'], true) ? (string) $cle : self::simplifier((string) $cle);
                    $this->fichier[(string) $rubrique][$cleSimple] = $code;
                }
            }
        }

        foreach (self::REFERENTIELS as $table) {
            foreach (DB::table("reference.{$table}")->get(['id', 'code', 'libelle']) as $ligne) {
                /** @var object{id: int, code: string, libelle: string} $ligne */
                $this->index[$table][self::simplifier($ligne->code)] = $ligne->id;
                $this->index[$table][self::simplifier($ligne->libelle)] = $ligne->id;
            }
        }
        foreach (Structure::query()->get() as $structure) {
            $this->structures[$structure->code] = $structure;
        }
    }

    /** Minuscules, sans accents, sans ponctuation ni espaces. */
    public static function simplifier(string $valeur): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower(Str::ascii($valeur, 'fr'))) ?? '';
    }

    /** Identifiant du référentiel, ou null si la valeur est vide ou inconnue (voir inconnue()). */
    public function referentiel(string $table, ?string $valeur): ?int
    {
        $simple = self::simplifier((string) $valeur);
        if ($simple === '') {
            return null;
        }
        $code = $this->fichier[$table][$simple] ?? self::ALIAS[$table][$simple] ?? null;

        return $code !== null
            ? ($this->index[$table][self::simplifier($code)] ?? null)
            : ($this->index[$table][$simple] ?? null);
    }

    public function sexe(?string $valeur): ?string
    {
        $simple = self::simplifier((string) $valeur);

        return $this->fichier['sexe'][$simple] ?? self::ALIAS['sexe'][$simple] ?? null;
    }

    /**
     * Structure correspondant à une division ou à un bureau de l'ancienne base.
     * Un bureau n'est cherché que parmi les bureaux de la division déjà reconnue, s'il y en a une.
     *
     * @param  'divisions'|'bureaux'  $rubrique
     */
    public function structure(string $rubrique, string $idAncien, ?string $nom, ?string $description, ?Structure $division = null): ?Structure
    {
        $code = $this->fichier[$rubrique][$idAncien] ?? null;
        if ($code !== null) {
            return $this->structures[$code] ?? throw new RuntimeException("Code de structure inconnu dans le fichier de correspondances : {$code}");
        }

        $type = $rubrique === 'divisions' ? TypeStructure::Division : TypeStructure::Bureau;
        foreach ([$nom, $description] as $texte) {
            $cle = self::cleStructure((string) $texte);
            if ($cle === '') {
                continue;
            }
            foreach ($this->structures as $structure) {
                if ($structure->type !== $type || ($division !== null && $structure->parent_id !== $division->id)) {
                    continue;
                }
                $segments = explode('-', $structure->code);
                $sigle = self::simplifier(end($segments));
                if ($cle === self::cleStructure($structure->libelle) || $cle === $sigle) {
                    return $structure;
                }
            }
        }

        return null;
    }

    public function structureParCode(string $code): ?Structure
    {
        return $this->structures[$code] ?? null;
    }

    private static function cleStructure(string $texte): string
    {
        $mots = preg_split('/[^a-z0-9]+/', strtolower(Str::ascii($texte, 'fr')), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_diff($mots, self::MOTS_VIDES));
    }
}
