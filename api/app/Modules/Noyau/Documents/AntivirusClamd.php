<?php

namespace App\Modules\Noyau\Documents;

/**
 * Client du démon ClamAV (protocole INSTREAM sur TCP). Le contenu est envoyé par blocs
 * préfixés de leur longueur ; clamd répond « stream: OK » ou « stream: <signature> FOUND ».
 */
final class AntivirusClamd implements Antivirus
{
    private const BLOC = 8192;

    public function __construct(
        private readonly string $hote,
        private readonly int $port,
        private readonly int $delai = 30,
    ) {}

    public function estSain(string $contenu): bool
    {
        $connexion = @stream_socket_client("tcp://{$this->hote}:{$this->port}", $code, $message, $this->delai);
        if ($connexion === false) {
            throw new AntivirusIndisponible("clamd injoignable ({$message}).");
        }
        stream_set_timeout($connexion, $this->delai);

        try {
            fwrite($connexion, "zINSTREAM\0");
            foreach (str_split($contenu, self::BLOC) as $bloc) {
                fwrite($connexion, pack('N', strlen($bloc)).$bloc);
            }
            fwrite($connexion, pack('N', 0));
            $reponse = trim((string) stream_get_contents($connexion), "\0\n ");
        } finally {
            fclose($connexion);
        }

        return match (true) {
            str_ends_with($reponse, 'OK') => true,
            str_ends_with($reponse, 'FOUND') => false,
            default => throw new AntivirusIndisponible("Réponse inattendue de clamd : {$reponse}"),
        };
    }
}
