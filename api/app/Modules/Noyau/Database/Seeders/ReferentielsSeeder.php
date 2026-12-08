<?php

namespace App\Modules\Noyau\Database\Seeders;

use App\Modules\Noyau\Models\ValeurReferentiel;
use Illuminate\Database\Seeder;

/**
 * Valeurs validées par la DEAMB (registre des décisions du 07 et du 08/12/2026).
 * Le chargement est idempotent : relancé, il met à jour sans dupliquer.
 */
class ReferentielsSeeder extends Seeder
{
    public function run(): void
    {
        $this->charger('grade', [
            ['DIRECTEUR', 'Directeur', ['responsable_structure' => true]],
            ['CD', 'Chef de Division', ['responsable_structure' => true]],
            ['CB', 'Chef de Bureau', ['responsable_structure' => true]],
            ['ATA1', "Attaché d'administration de 1ère classe"],
            ['ATA2', "Attaché d'administration de 2ème classe"],
            ['AGA1', "Agent d'administration de 1ère classe"],
            ['AGA2', "Agent d'administration de 2ème classe"],
            ['AA1', 'Agent auxiliaire de 1ère classe'],
            ['AA2', 'Agent auxiliaire de 2ème classe'],
            ['HUISSIER', 'Huissier'],
        ]);

        $this->charger('niveau_etudes', [
            ['DOCTORAT', 'Doctorat'],
            ['MASTER', 'Master'],
            ['LICENCE', 'Licence'],
            ['GRADUAT', 'Graduat'],
            ['D6', 'Diplôme d\'État (D6)'],
        ]);

        $this->charger('position_administrative', [
            ['ACTIVITE', 'En activité'],
            ['DETACHEMENT', 'En détachement'],
            ['DISPONIBILITE', 'En disponibilité'],
            ['SUSPENSION', 'En suspension'],
        ]);

        $this->charger('etat_civil', [
            ['MARIE', 'Marié(e)', ['exige_conjoint' => true]],
            ['CELIBATAIRE', 'Célibataire'],
            ['VEUF', 'Veuf / Veuve'],
            ['DIVORCE', 'Divorcé(e)'],
        ]);

        $this->charger('banque', [
            ['FBN', 'FBNBank'],
        ]);

        $this->charger('type_element_remuneration', [
            ['SALAIRE_BASE', 'Salaire de base', ['question' => 'Percevez-vous le salaire de base ?', 'exige_compte' => true]],
            ['PRIME_DIRECTION', 'Prime de Direction (Prime DEAMB)', ['question' => 'Percevez-vous la Prime de Direction (Prime DEAMB) ?', 'exige_compte' => true]],
            ['PRIME_ETAT', 'Prime de rétro spécifique (État unique)', ['question' => 'Percevez-vous la Prime de rétro spécifique (État unique) ?', 'exige_compte' => true]],
            ['PRIME_ANALYSE_MACRO', "Prime d'analyses macro-budgétaires (dite « AJOUT »)", ['question' => "Percevez-vous la Prime d'analyses macro-budgétaires (« AJOUT ») ?", 'exige_compte' => true]],
            ['FRAP', 'Enregistrement au FRAP', ['question' => 'Êtes-vous enregistré(e) au FRAP ?']],
        ]);
    }

    /**
     * @param  list<array{0: string, 1: string, 2?: array<string, mixed>}>  $valeurs
     */
    private function charger(string $table, array $valeurs): void
    {
        foreach ($valeurs as $ordre => $valeur) {
            ValeurReferentiel::de($table)->updateOrInsert(
                ['code' => $valeur[0]],
                ['libelle' => $valeur[1], 'ordre' => ($ordre + 1) * 10, 'actif' => true] + ($valeur[2] ?? []),
            );
        }
    }
}
