<?php

namespace App\Modules\Pigrb\Mesures;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Demandes\DepotDocuments;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Enums\StatutRisque;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\MesureAttenuation;
use App\Modules\Pigrb\Models\MesureJustificatif;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Mesures d'atténuation d'un risque (étape 5c) : création, modification, points de suivi et
 * justificatifs. Le registre étant commun à la DEAMB, quiconque détient « pigrb.mesure.gerer »
 * gère les mesures de tout risque actif dont la fiche est validée. Tout est inscrit au journal.
 */
final class GestionMesures
{
    public const PERMISSION = 'pigrb.mesure.gerer';

    /** Taille maximale d'un justificatif, en kilo-octets (10 Mo). */
    public const TAILLE_MAX_KO = 10240;

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
        private readonly DepotDocuments $depot,
        private readonly SaisieMesure $saisie,
    ) {}

    /** Raison pour laquelle les mesures du risque ne se gèrent pas, ou null. */
    public function obstacle(FicheRisque $fiche): ?string
    {
        return $fiche->statut_circuit === StatutCircuit::Valide && $fiche->statut_risque === StatutRisque::Actif
            ? null
            : 'Les mesures se gèrent sur un risque actif dont la fiche est validée.';
    }

    public function peutGerer(CompteUtilisateur $moi, FicheRisque $fiche): bool
    {
        return $this->autorisation->possede($moi, self::PERMISSION) && $this->obstacle($fiche) === null;
    }

    /** @param  array<string, mixed>  $entree */
    public function creer(CompteUtilisateur $moi, FicheRisque $fiche, array $entree): MesureAttenuation
    {
        $this->exiger($moi, $fiche);
        $colonnes = $this->saisie->valider($entree);

        return DB::transaction(function () use ($fiche, $colonnes): MesureAttenuation {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('pigrb.mesure'), ?)", [$fiche->id]);
            $numero = MesureAttenuation::query()->where('fiche_id', $fiche->id)->max('numero');
            $mesure = MesureAttenuation::query()->create($colonnes + [
                'uuid' => (string) Str::uuid(),
                'fiche_id' => $fiche->id,
                'numero' => (is_numeric($numero) ? (int) $numero : 0) + 1,
            ]);
            $this->journal->enregistrer('pigrb.mesure.creer', 'mesure_attenuation', $mesure->uuid, null,
                SaisieMesure::enSaisie($mesure) + ['fiche' => $fiche->uuid, 'statut' => $mesure->statut]);

            return $mesure;
        });
    }

    /** @param  array<string, mixed>  $entree */
    public function modifier(CompteUtilisateur $moi, MesureAttenuation $mesure, array $entree): void
    {
        $this->exiger($moi, $mesure->fiche);
        $avant = SaisieMesure::enSaisie($mesure);
        $colonnes = $this->saisie->valider($entree, $mesure);

        DB::transaction(function () use ($mesure, $avant, $colonnes): void {
            $mesure->update($colonnes);
            $apres = SaisieMesure::enSaisie($mesure);
            $ecarts = array_filter(array_keys($apres), fn (string $c) => ($avant[$c] ?? null) != ($apres[$c] ?? null));
            if ($ecarts === []) {
                throw ValidationException::withMessages(['mesure' => 'Aucune valeur n\'a été modifiée.']);
            }
            $this->journal->enregistrer('pigrb.mesure.modifier', 'mesure_attenuation', $mesure->uuid,
                array_intersect_key($avant, array_flip($ecarts)), array_intersect_key($apres, array_flip($ecarts)));
        });
    }

    /**
     * Point de suivi : met à jour statut, avancement et coût exécuté de la mesure. Une valeur non
     * renseignée garde la précédente ; une mesure réalisée prend la date du point comme fin réelle.
     *
     * @param  array<string, mixed>  $entree
     */
    public function suivre(CompteUtilisateur $moi, MesureAttenuation $mesure, array $entree): void
    {
        $this->exiger($moi, $mesure->fiche);
        $suivi = $this->saisie->validerSuivi($entree, $mesure);

        DB::transaction(function () use ($mesure, $suivi): void {
            $avant = ['statut' => $mesure->statut, 'avancement' => $mesure->avancement, 'cout_execute' => $mesure->cout_execute];
            $mesure->suivis()->create($suivi);
            $mesure->update([
                'statut' => $suivi['statut'],
                'avancement' => $suivi['avancement'] ?? $mesure->avancement,
                'cout_execute' => $suivi['cout_execute'] ?? $mesure->cout_execute,
                'date_fin_reelle' => $suivi['statut'] === 'REALISEE' ? $suivi['date_suivi'] : null,
            ]);
            $this->journal->enregistrer('pigrb.mesure.suivre', 'mesure_attenuation', $mesure->uuid, $avant, $suivi);
        });
    }

    public function ajouterJustificatif(CompteUtilisateur $moi, MesureAttenuation $mesure, ?string $libelle, ?UploadedFile $fichier): MesureJustificatif
    {
        $this->exiger($moi, $mesure->fiche);
        Validator::make(['libelle' => $libelle, 'fichier' => $fichier], [
            'libelle' => ['required', 'string', 'max:255'],
            'fichier' => ['required', 'file', 'max:'.self::TAILLE_MAX_KO, 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png'],
        ], [
            'libelle.required' => 'Donnez un libellé au justificatif.',
            'fichier.required' => 'Joignez le fichier.',
            'fichier.mimes' => 'Le fichier doit être au format PDF, Word, Excel ou image (JPEG, PNG).',
            'fichier.max' => 'Le fichier dépasse 10 Mo.',
        ])->validate();

        return DB::transaction(function () use ($mesure, $libelle, $fichier): MesureJustificatif {
            $document = $this->depot->deposer($fichier ?? throw new \LogicException('Fichier validé absent.'), 'pigrb/mesures');
            $justificatif = $mesure->justificatifs()->create([
                'uuid' => (string) Str::uuid(),
                'document_id' => $document->id,
                'libelle' => trim($libelle ?? ''),
            ]);
            $this->journal->enregistrer('pigrb.mesure.justificatif.ajouter', 'mesure_attenuation', $mesure->uuid, null,
                ['justificatif' => $justificatif->uuid, 'libelle' => $justificatif->libelle, 'fichier' => $document->nom_original]);

            return $justificatif;
        });
    }

    public function retirerJustificatif(CompteUtilisateur $moi, MesureAttenuation $mesure, MesureJustificatif $justificatif): void
    {
        $this->exiger($moi, $mesure->fiche);
        DB::transaction(function () use ($mesure, $justificatif): void {
            $justificatif->delete();
            $this->journal->enregistrer('pigrb.mesure.justificatif.retirer', 'mesure_attenuation', $mesure->uuid,
                ['justificatif' => $justificatif->uuid, 'libelle' => $justificatif->libelle]);
        });
    }

    private function exiger(CompteUtilisateur $moi, FicheRisque $fiche): void
    {
        if (! $this->autorisation->possede($moi, self::PERMISSION)) {
            throw new AuthorizationException('Votre rôle ne permet pas de gérer les mesures.');
        }
        if ($raison = $this->obstacle($fiche)) {
            throw new ConflictHttpException($raison);
        }
    }
}
