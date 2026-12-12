<?php

namespace App\Modules\Pigrb\Passifs;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\PassifEventuel;
use App\Modules\Pigrb\Models\PassifHistorique;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Passifs éventuels (étape 5g) : saisie, modification et changements de statut. Le registre
 * étant commun à la DEAMB, quiconque détient « pigrb.passif.gerer » gère tous les passifs.
 * Le montant appelé ne change que par l'action « appeler », motivée ; tout est journalisé.
 */
final class GestionPassifs
{
    /** Champs saisis par formulaire (le montant appelé n'est saisi qu'à la création). */
    public const CHAMPS = [
        'intitule', 'nature', 'description', 'beneficiaire', 'institution', 'fondement', 'date_octroi', 'date_echeance',
        'montant_maximal', 'montant_appele', 'probabilite_appel', 'justification_probabilite', 'source', 'periode_reference', 'fiche_uuid',
    ];

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
    ) {}

    public function peutGerer(CompteUtilisateur $moi): bool
    {
        return $this->autorisation->possede($moi, CataloguePassifs::PERMISSION);
    }

    /** @param  array<string, mixed>  $entree */
    public function creer(CompteUtilisateur $moi, array $entree): PassifEventuel
    {
        $this->exiger($moi);
        $colonnes = $this->valider($entree, null);

        return DB::transaction(function () use ($colonnes): PassifEventuel {
            $passif = PassifEventuel::query()->create($colonnes + [
                'uuid' => (string) Str::uuid(),
                'reference' => $this->prochaineReference(),
                'statut' => 'ACTIF',
            ]);
            $this->tracer($passif, 'creer', null, null);
            $this->journal->enregistrer('pigrb.passif.creer', 'passif_eventuel', $passif->uuid, null, self::enSaisie($passif));

            return $passif;
        });
    }

    /** @param  array<string, mixed>  $entree */
    public function modifier(CompteUtilisateur $moi, PassifEventuel $passif, array $entree): void
    {
        $this->exiger($moi);
        if ($passif->statut === 'ETEINT') {
            throw new ConflictHttpException('Un passif éteint ne se modifie pas : réactivez-le d\'abord.');
        }
        if (array_key_exists('montant_appele', $entree)) {
            throw ValidationException::withMessages(['montant_appele' => 'Le montant appelé se met à jour par l\'action « Constater un appel ».']);
        }
        $avant = self::enSaisie($passif);
        $colonnes = $this->valider($entree, $passif);

        DB::transaction(function () use ($passif, $avant, $colonnes): void {
            $passif->fill($colonnes);
            $apres = self::enSaisie($passif);
            $ecarts = array_filter(array_keys($apres), fn (string $c) => ($avant[$c] ?? null) != ($apres[$c] ?? null));
            if ($ecarts === []) {
                throw ValidationException::withMessages(['passif' => 'Aucune valeur n\'a été modifiée.']);
            }
            $passif->save();
            $this->journal->enregistrer('pigrb.passif.modifier', 'passif_eventuel', $passif->uuid,
                array_intersect_key($avant, array_flip($ecarts)), array_intersect_key($apres, array_flip($ecarts)));
        });
    }

    /**
     * appeler : nouveau montant appelé cumulé (supérieur au précédent, au plus le maximal) ;
     * eteindre : plus d'exposition (échéance passée, garantie levée, jugement favorable…) ;
     * reactiver : retour à ACTIF, ou APPELE si un montant a déjà été appelé. Commentaire obligatoire.
     */
    public function transition(CompteUtilisateur $moi, PassifEventuel $passif, string $action, ?string $commentaire, mixed $montant): void
    {
        $this->exiger($moi);
        if (! array_key_exists($action, CataloguePassifs::ACTIONS)) {
            throw ValidationException::withMessages(['action' => 'Action inconnue.']);
        }
        if (! in_array($passif->statut, CataloguePassifs::ACTIONS[$action], true)) {
            throw new ConflictHttpException('Cette action n\'est pas possible au statut actuel du passif.');
        }
        $commentaire = $commentaire !== null && trim($commentaire) !== '' ? trim($commentaire) : null;
        if ($commentaire === null || mb_strlen($commentaire) < 5) {
            throw ValidationException::withMessages(['commentaire' => 'Le commentaire est obligatoire (5 caractères au moins).']);
        }
        $nouveauMontant = null;
        if ($action === 'appeler') {
            $texte = is_scalar($montant) ? str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], (string) $montant) : '';
            if (! is_numeric($texte)) {
                throw ValidationException::withMessages(['montant_appele' => 'Indiquez le montant appelé cumulé (milliards de CDF).']);
            }
            $nouveauMontant = round((float) $texte, 3);
            if ($nouveauMontant <= $passif->montant_appele || $nouveauMontant > $passif->montant_maximal) {
                throw ValidationException::withMessages(['montant_appele' => sprintf(
                    'Le montant appelé cumulé doit dépasser %s et ne pas excéder le montant maximal (%s).',
                    self::nombre($passif->montant_appele), self::nombre($passif->montant_maximal))]);
            }
        }

        DB::transaction(function () use ($passif, $action, $commentaire, $nouveauMontant): void {
            $avant = ['statut' => $passif->statut, 'montant_appele' => $passif->montant_appele];
            if ($nouveauMontant !== null) {
                $passif->montant_appele = $nouveauMontant;
            }
            $passif->statut = match ($action) {
                'appeler' => 'APPELE',
                'eteindre' => 'ETEINT',
                default => $passif->montant_appele > 0 ? 'APPELE' : 'ACTIF',
            };
            $passif->save();
            $this->tracer($passif, $action, $avant['statut'], $nouveauMontant === null
                ? $commentaire
                : 'Montant appelé cumulé : '.self::nombre($nouveauMontant).' Mds CDF. '.$commentaire);
            $this->journal->enregistrer('pigrb.passif.'.$action, 'passif_eventuel', $passif->uuid, $avant,
                ['statut' => $passif->statut, 'montant_appele' => $passif->montant_appele, 'commentaire' => $commentaire]);
        });
    }

    /** @return list<string> */
    public function actions(CompteUtilisateur $moi, PassifEventuel $passif): array
    {
        if (! $this->peutGerer($moi)) {
            return [];
        }
        $actions = $passif->statut === 'ETEINT' ? [] : ['modifier'];
        foreach (CataloguePassifs::ACTIONS as $action => $departs) {
            if (in_array($passif->statut, $departs, true) && ! ($action === 'appeler' && $passif->montant_appele >= $passif->montant_maximal)) {
                $actions[] = $action;
            }
        }

        return $actions;
    }

    /** @return array<string, mixed> */
    public static function enSaisie(PassifEventuel $p): array
    {
        return [
            'intitule' => $p->intitule,
            'nature' => $p->nature,
            'description' => $p->description,
            'beneficiaire' => $p->beneficiaire,
            'institution' => $p->institution,
            'fondement' => $p->fondement,
            'date_octroi' => $p->date_octroi?->toDateString(),
            'date_echeance' => $p->date_echeance?->toDateString(),
            'montant_maximal' => $p->montant_maximal,
            'montant_appele' => $p->montant_appele,
            'probabilite_appel' => $p->probabilite_appel,
            'justification_probabilite' => $p->justification_probabilite,
            'source' => $p->source,
            'periode_reference' => $p->periode_reference,
            'fiche_id' => $p->fiche_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $entree
     * @return array<string, mixed>
     */
    private function valider(array $entree, ?PassifEventuel $passif): array
    {
        $creation = $passif === null;
        $presents = array_intersect_key($entree, array_flip(self::CHAMPS));
        foreach (['montant_maximal', 'montant_appele', 'probabilite_appel'] as $champ) {
            if (isset($presents[$champ]) && is_string($presents[$champ])) {
                $texte = str_replace([' ', "\u{00A0}", "\u{202F}"], '', $presents[$champ]);
                $presents[$champ] = substr_count($texte, ',') === 1 && ! str_contains($texte, '.') ? str_replace(',', '.', $texte) : $texte;
            }
        }
        foreach ($presents as $champ => $valeur) {
            if (is_string($valeur) && trim($valeur) === '') {
                $presents[$champ] = null;
            }
        }
        $requis = $creation ? 'required' : 'sometimes';
        $maximal = $presents['montant_maximal'] ?? $passif?->montant_maximal;
        $appele = $presents['montant_appele'] ?? ($passif === null ? 0 : $passif->montant_appele);
        $octroi = $presents['date_octroi'] ?? $passif?->date_octroi?->toDateString();

        $valide = Validator::make($presents, [
            'intitule' => [$requis, 'string', 'min:5', 'max:255'],
            'nature' => [$requis, Rule::in(array_keys(CataloguePassifs::NATURES))],
            'description' => [$requis, 'string', 'min:10', 'max:10000'],
            'beneficiaire' => [$requis, 'string', 'min:2', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'],
            'fondement' => ['nullable', 'string', 'max:500'],
            'date_octroi' => ['nullable', 'date_format:Y-m-d'],
            'date_echeance' => ['nullable', 'date_format:Y-m-d', ...(is_string($octroi) ? ['after_or_equal:'.$octroi] : [])],
            'montant_maximal' => [$requis, 'numeric', 'min:0', 'max:1000000000', ...(is_numeric($appele) ? ['gte:'.(float) $appele] : [])],
            'montant_appele' => ['nullable', 'numeric', 'min:0', ...(is_numeric($maximal) ? ['lte:'.(float) $maximal] : [])],
            'probabilite_appel' => ['nullable', 'numeric', 'between:0,100'],
            'justification_probabilite' => ['nullable', 'string', 'max:5000'],
            'source' => ['nullable', 'string', 'max:500'],
            'periode_reference' => ['nullable', 'regex:/^(19|20)\d{2}$/'],
            'fiche_uuid' => ['nullable', 'uuid'],
        ], [
            'nature.in' => 'Nature attendue : garantie, PPP, contentieux ou autre engagement conditionnel.',
            'montant_maximal.gte' => 'Le montant maximal ne peut pas être inférieur au montant déjà appelé.',
            'montant_appele.lte' => 'Le montant appelé ne peut pas dépasser le montant maximal.',
            'probabilite_appel.between' => 'La probabilité d\'appel va de 0 à 100 %.',
            'date_echeance.after_or_equal' => 'L\'échéance ne peut pas précéder la date d\'octroi.',
            'periode_reference.regex' => 'Année attendue sur quatre chiffres, par exemple 2026.',
        ])->validate();

        $colonnes = [];
        foreach ($valide as $champ => $valeur) {
            if ($champ === 'fiche_uuid') {
                $colonnes['fiche_id'] = $valeur === null ? null : $this->fiche($valeur);
            } elseif (is_string($champ)) {
                $colonnes[$champ] = is_string($valeur) ? trim($valeur) : $valeur;
            }
        }
        if ($creation) {
            $colonnes['montant_appele'] ??= 0;
        }

        return $colonnes;
    }

    private function fiche(mixed $uuid): int
    {
        $id = FicheRisque::query()->where('uuid', $uuid)->where('statut_circuit', '!=', StatutCircuit::Brouillon->value)->value('id');
        if (! is_numeric($id)) {
            throw ValidationException::withMessages(['fiche_uuid' => 'Le risque lié est introuvable (une fiche en brouillon ne se lie pas).']);
        }

        return (int) $id;
    }

    private function exiger(CompteUtilisateur $moi): void
    {
        if (! $this->peutGerer($moi)) {
            throw new AuthorizationException('Permission requise : '.CataloguePassifs::PERMISSION.'.');
        }
    }

    private function tracer(PassifEventuel $passif, string $action, ?string $avant, ?string $commentaire): void
    {
        PassifHistorique::query()->create([
            'passif_id' => $passif->id,
            'action' => $action,
            'statut_avant' => $avant,
            'statut_apres' => $passif->statut,
            'commentaire' => $commentaire,
            'cree_par' => auth()->id(),
        ]);
    }

    private function prochaineReference(): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('pigrb.passif.reference'))");
        $prefixe = 'PE-'.substr(Dates::aujourdhui(), 0, 4).'-';
        $derniere = PassifEventuel::query()->where('reference', 'like', $prefixe.'%')->orderByDesc('reference')->value('reference');
        $numero = is_string($derniere) ? ((int) substr($derniere, strlen($prefixe))) + 1 : 1;

        return $prefixe.str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
    }

    private static function nombre(float $valeur): string
    {
        return number_format($valeur, 3, ',', ' ');
    }
}
