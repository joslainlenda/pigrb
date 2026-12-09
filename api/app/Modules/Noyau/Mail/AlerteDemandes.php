<?php

namespace App\Modules\Noyau\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Récapitulatif quotidien des demandes en retard du périmètre du gestionnaire.
 * Seuls le numéro de suivi, le bureau et l'ancienneté figurent dans le message.
 */
class AlerteDemandes extends Mailable
{
    use Queueable;

    /** @param  list<array{numero_suivi: string, bureau: string, jours: int}>  $demandes */
    public function __construct(
        public readonly string $nomComplet,
        public readonly int $seuil,
        public readonly array $demandes,
    ) {}

    public function envelope(): Envelope
    {
        $nombre = count($this->demandes);

        return new Envelope(subject: "PIGRB : {$nombre} demande(s) d'enregistrement en attente depuis plus de {$this->seuil} jours");
    }

    public function content(): Content
    {
        $e = fn (string $texte) => htmlspecialchars($texte, ENT_QUOTES);
        $lignes = implode('', array_map(fn (array $d) => "<li>{$e($d['numero_suivi'])} · {$e($d['bureau'])} · {$d['jours']} jours</li>", $this->demandes));
        $base = config('app.frontend_url');
        $lien = (is_string($base) ? rtrim($base, '/') : '').'/demandes';

        return new Content(htmlString: <<<HTML
            <p>Bonjour {$e($this->nomComplet)},</p>
            <p>Ces demandes de votre périmètre attendent un traitement depuis plus de {$this->seuil} jours :</p>
            <ul>{$lignes}</ul>
            <p><a href="{$e($lien)}">Ouvrir les demandes d'enregistrement</a></p>
            <p>Ministère du Budget – DEAMB</p>
            HTML);
    }
}
