<?php

namespace App\Modules\Noyau\Demandes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Anti-robot auto-hébergé (aucun service tiers) : preuve de travail.
 * Le navigateur cherche une solution telle que SHA-256(« défi:solution ») commence par
 * « difficulte » bits nuls. Le défi est signé (HMAC de la clé de l'application),
 * daté, et ne sert qu'une fois.
 */
final class DefiAntiRobot
{
    /** @return array{defi: string, difficulte: int, expire_le: string} */
    public function emettre(): array
    {
        $expire = CarbonImmutable::now('UTC')->addMinutes(self::minutes());
        $corps = bin2hex(random_bytes(16)).'.'.$expire->getTimestamp();

        return [
            'defi' => $corps.'.'.$this->signature($corps),
            'difficulte' => self::difficulte(),
            'expire_le' => $expire->toIso8601ZuluString(),
        ];
    }

    /** Vrai si la solution est juste, le défi authentique, non expiré et jamais utilisé. */
    public function verifier(string $defi, string $solution): bool
    {
        $parties = explode('.', $defi);
        if (count($parties) !== 3 || strlen($solution) > 64) {
            return false;
        }
        [$aleatoire, $expire, $signature] = $parties;
        $corps = $aleatoire.'.'.$expire;

        if (! hash_equals($this->signature($corps), $signature)
            || ! ctype_digit($expire) || (int) $expire < time()
            || ! self::resolu($defi, $solution, self::difficulte())) {
            return false;
        }

        // Usage unique : le premier qui le présente le consomme.
        return Cache::add('noyau:defi:'.hash('sha256', $defi), true, self::minutes() * 60 + 60);
    }

    public static function resolu(string $defi, string $solution, int $difficulte): bool
    {
        $empreinte = hash('sha256', $defi.':'.$solution, true);
        $octetsNuls = intdiv($difficulte, 8);
        for ($i = 0; $i < $octetsNuls; $i++) {
            if ($empreinte[$i] !== "\0") {
                return false;
            }
        }
        $reste = $difficulte % 8;

        return $reste === 0 || (ord($empreinte[$octetsNuls]) >> (8 - $reste)) === 0;
    }

    /** Recherche de la solution (utilisée par les tests ; le navigateur fait de même). */
    public static function resoudre(string $defi, int $difficulte): string
    {
        for ($n = 0; ; $n++) {
            if (self::resolu($defi, (string) $n, $difficulte)) {
                return (string) $n;
            }
        }
    }

    private function signature(string $corps): string
    {
        $cle = config('app.key');

        return hash_hmac('sha256', 'defi|'.$corps, is_string($cle) ? $cle : '');
    }

    private static function difficulte(): int
    {
        $valeur = config('noyau.demandes.defi_difficulte');

        return is_numeric($valeur) ? max(1, min(30, (int) $valeur)) : 18;
    }

    private static function minutes(): int
    {
        $valeur = config('noyau.demandes.defi_minutes');

        return is_numeric($valeur) ? (int) $valeur : 30;
    }
}
