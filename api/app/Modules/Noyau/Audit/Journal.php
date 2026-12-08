<?php

namespace App\Modules\Noyau\Audit;

use App\Modules\Noyau\Models\EvenementAudit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Journal d'audit en ajout seul, chaîné : chaque événement porte l'empreinte SHA-256
 * de son contenu et de l'empreinte de l'événement précédent. Toute modification
 * ou suppression a posteriori rompt la chaîne (vérifiée par GET /audit/integrite).
 */
final class Journal
{
    public const EMPREINTE_INITIALE = '0000000000000000000000000000000000000000000000000000000000000000';

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>|null  $avant
     * @param  array<string, mixed>|null  $apres
     */
    public function enregistrer(
        string $action,
        string $objetType,
        ?string $objetUuid = null,
        ?array $avant = null,
        ?array $apres = null,
        ?int $compteId = null,
    ): void {
        $compteId ??= is_int(Auth::id()) ? Auth::id() : null;
        $ip = $this->request->ip();

        DB::transaction(function () use ($action, $objetType, $objetUuid, $avant, $apres, $compteId, $ip): void {
            // Sérialise les écritures pour que la chaîne reste linéaire.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('audit.evenement'))");

            /** @var string|null $derniere */
            $derniere = DB::table('audit.evenement')->orderByDesc('id')->value('empreinte');
            $precedente = $derniere ?? self::EMPREINTE_INITIALE;
            $horodatage = CarbonImmutable::now('UTC');

            DB::table('audit.evenement')->insert([
                'horodatage' => $horodatage->format('Y-m-d H:i:s.uP'),
                'compte_id' => $compteId,
                'action' => $action,
                'objet_type' => $objetType,
                'objet_uuid' => $objetUuid,
                'avant' => $avant === null ? null : self::json($avant),
                'apres' => $apres === null ? null : self::json($apres),
                'ip' => $ip,
                'empreinte_precedente' => $precedente,
                'empreinte' => self::empreinte($precedente, $horodatage, $compteId, $action, $objetType, $objetUuid, $avant, $apres, $ip),
            ]);
        });
    }

    /**
     * Vérifie la chaîne sur une période (dates de Kinshasa, bornes incluses).
     *
     * @return array{intacte: bool, premier_evenement_rompu: int|null}
     */
    public function verifier(string $du, string $au): array
    {
        $debut = CarbonImmutable::parse($du, 'Africa/Kinshasa')->startOfDay()->utc();
        $fin = CarbonImmutable::parse($au, 'Africa/Kinshasa')->addDay()->startOfDay()->utc();

        /** @var string|null $avantPeriode */
        $avantPeriode = EvenementAudit::query()->where('horodatage', '<', $debut)->orderByDesc('id')->value('empreinte');
        $precedente = $avantPeriode ?? self::EMPREINTE_INITIALE;

        $evenements = EvenementAudit::query()
            ->where('horodatage', '>=', $debut)
            ->where('horodatage', '<', $fin)
            ->orderBy('id')
            ->lazyById(500, 'id');

        foreach ($evenements as $e) {
            $attendue = self::empreinte($e->empreinte_precedente, $e->horodatage, $e->compte_id, $e->action,
                $e->objet_type, $e->objet_uuid, $e->avant, $e->apres, $e->ip);

            if ($e->empreinte_precedente !== $precedente || ! hash_equals($attendue, $e->empreinte)) {
                return ['intacte' => false, 'premier_evenement_rompu' => $e->id];
            }
            $precedente = $e->empreinte;
        }

        return ['intacte' => true, 'premier_evenement_rompu' => null];
    }

    /**
     * @param  array<array-key, mixed>|null  $avant
     * @param  array<array-key, mixed>|null  $apres
     */
    public static function empreinte(
        string $precedente,
        CarbonInterface $horodatage,
        ?int $compteId,
        string $action,
        string $objetType,
        ?string $objetUuid,
        ?array $avant,
        ?array $apres,
        ?string $ip,
    ): string {
        return hash('sha256', implode("\n", [
            $precedente,
            $horodatage->utc()->format('Y-m-d\TH:i:s.u\Z'),
            (string) $compteId,
            $action,
            $objetType,
            (string) $objetUuid,
            $avant === null ? '' : self::json($avant),
            $apres === null ? '' : self::json($apres),
            (string) $ip,
        ]));
    }

    /**
     * JSON canonique (clés triées) : PostgreSQL (jsonb) ne conserve pas l'ordre des clés.
     *
     * @param  array<array-key, mixed>  $donnees
     */
    private static function json(array $donnees): string
    {
        return json_encode(self::trier($donnees), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<array-key, mixed>  $donnees
     * @return array<array-key, mixed>
     */
    private static function trier(array $donnees): array
    {
        if (! array_is_list($donnees)) {
            ksort($donnees, SORT_STRING);
        }

        return array_map(fn ($v) => is_array($v) ? self::trier($v) : $v, $donnees);
    }
}
