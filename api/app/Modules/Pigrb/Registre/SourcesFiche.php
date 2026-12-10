<?php

namespace App\Modules\Pigrb\Registre;

use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Demandes\DepotDocuments;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\FicheSource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Sources d'une fiche (référence, section 3.5). Une fiche peut en avoir plusieurs, de trois types :
 * Toute source porte l'institution et la date de réception ou de consultation (modèle de la DEAMB).
 * - EN_LIGNE : adresse web ;
 * - DOCUMENT : PDF, Word ou Excel, avec institution, date et version du document ;
 * - IMPORT : fichier CSV ou Excel de données. Son bilan (lignes lues, acceptées, rejetées, rapport
 *   d'erreurs) sera rempli par le moteur d'import des données économiques (étape 5e).
 * Les fichiers passent par l'antivirus comme les pièces des demandes.
 */
final class SourcesFiche
{
    /** Taille maximale d'un fichier, en kilo-octets (10 Mo, comme l'ancienne application). */
    public const TAILLE_MAX_KO = 10240;

    /** Champs saisis, hors fichier. */
    public const CHAMPS = ['type', 'institution', 'url', 'date_consultation', 'date_document', 'version_document', 'commentaire'];

    public function __construct(
        private readonly CycleFiche $cycle,
        private readonly DepotDocuments $depot,
        private readonly Journal $journal,
    ) {}

    /** @param  array<string, mixed>  $entree */
    public function ajouter(CompteUtilisateur $moi, FicheRisque $fiche, array $entree, ?UploadedFile $fichier): FicheSource
    {
        $this->cycle->exigerAuteurModifiable($moi, $fiche);

        $type = $entree['type'] ?? null;
        $valide = Validator::make($entree + ['fichier' => $fichier], [
            'type' => ['required', Rule::in(FicheSource::TYPES)],
            'institution' => ['required', 'string', 'max:200'],
            'url' => ['required_if:type,EN_LIGNE', 'nullable', 'url:http,https', 'max:2048'],
            'date_consultation' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Dates::aujourdhui()],
            'date_document' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.Dates::aujourdhui()],
            'version_document' => ['nullable', 'string', 'max:50'],
            'commentaire' => ['nullable', 'string', 'max:2000'],
            'fichier' => $type === 'EN_LIGNE' ? ['prohibited'] : [
                'required', 'file', 'max:'.self::TAILLE_MAX_KO,
                $type === 'IMPORT' ? 'mimes:csv,txt,xls,xlsx' : 'mimes:pdf,doc,docx,xls,xlsx',
            ],
        ], [
            'url.required_if' => 'L\'adresse web est obligatoire pour une source en ligne.',
            'institution.required' => 'L\'institution source est obligatoire.',
            'date_consultation.required' => 'La date de réception ou de consultation est obligatoire.',
            'date_consultation.before_or_equal' => 'La date de réception ou de consultation ne peut pas être dans le futur.',
            'fichier.required' => 'Joignez le fichier.',
            'fichier.prohibited' => 'Une source en ligne ne comporte pas de fichier.',
            'fichier.mimes' => $type === 'IMPORT' ? 'Le fichier doit être au format CSV ou Excel.' : 'Le fichier doit être au format PDF, Word ou Excel.',
            'fichier.max' => 'Le fichier dépasse 10 Mo.',
        ])->validate();

        return DB::transaction(function () use ($fiche, $valide, $type, $fichier): FicheSource {
            $document = $type !== 'EN_LIGNE' && $fichier !== null ? $this->depot->deposer($fichier, 'pigrb/sources') : null;
            $texte = fn (string $champ) => is_string($valide[$champ] ?? null) && trim($valide[$champ]) !== '' ? trim($valide[$champ]) : null;

            $source = FicheSource::query()->create([
                'uuid' => (string) Str::uuid(),
                'fiche_id' => $fiche->id,
                'type' => $type,
                'institution' => $texte('institution'),
                'url' => $type === 'EN_LIGNE' ? $texte('url') : null,
                'date_consultation' => $valide['date_consultation'],
                'date_document' => $type === 'DOCUMENT' ? ($valide['date_document'] ?? null) : null,
                'version_document' => $type === 'DOCUMENT' ? $texte('version_document') : null,
                'document_id' => $document?->id,
                'commentaire' => $texte('commentaire'),
            ]);
            $this->journal->enregistrer('pigrb.source.ajouter', 'fiche_risque', $fiche->uuid, null,
                ['source' => $source->uuid, 'type' => $type, 'institution' => $source->institution, 'url' => $source->url]);

            return $source;
        });
    }

    public function retirer(CompteUtilisateur $moi, FicheRisque $fiche, FicheSource $source): void
    {
        $this->cycle->exigerAuteurModifiable($moi, $fiche);

        DB::transaction(function () use ($fiche, $source): void {
            $source->delete();
            $this->journal->enregistrer('pigrb.source.retirer', 'fiche_risque', $fiche->uuid,
                ['source' => $source->uuid, 'type' => $source->type, 'institution' => $source->institution, 'url' => $source->url]);
        });
    }
}
