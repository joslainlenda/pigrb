<?php

namespace App\Modules\Noyau\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Demande de complément : motif du gestionnaire et lien (20 jours, usage unique) vers le
 * formulaire prérempli. Aucune donnée de la demande n'est reprise dans le message.
 */
class ComplementDemande extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $nomComplet,
        public readonly string $numeroSuivi,
        public readonly string $motif,
        public readonly string $lien,
        public readonly string $expireLe,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'PIGRB : votre demande d\'enregistrement est à compléter');
    }

    public function content(): Content
    {
        $e = fn (string $texte) => htmlspecialchars($texte, ENT_QUOTES);

        return new Content(htmlString: <<<HTML
            <p>Bonjour {$e($this->nomComplet)},</p>
            <p>Votre demande <strong>{$e($this->numeroSuivi)}</strong> doit être complétée avant d'être examinée :</p>
            <blockquote>{$e($this->motif)}</blockquote>
            <p>Ouvrez le lien suivant pour la corriger (valable jusqu'au {$e($this->expireLe)}, utilisable une seule fois) :</p>
            <p><a href="{$e($this->lien)}">{$e($this->lien)}</a></p>
            <p>Passé ce délai, la demande sera close et il faudra en déposer une nouvelle.</p>
            <p>Ministère du Budget – DEAMB</p>
            HTML);
    }
}
