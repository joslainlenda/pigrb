<?php

namespace App\Modules\Noyau\Mail;

use App\Modules\Noyau\Enums\TypeJeton;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Lien d'activation ou de réinitialisation, valable 24 heures. Aucun mot de passe n'est envoyé.
 */
class LienCompte extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly TypeJeton $type,
        public readonly string $nomComplet,
        public readonly string $identifiant,
        public readonly string $lien,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->type === TypeJeton::Activation
            ? 'PIGRB : activez votre compte'
            : 'PIGRB : définissez un nouveau mot de passe');
    }

    public function content(): Content
    {
        $e = fn (string $texte) => htmlspecialchars($texte, ENT_QUOTES);
        $action = $this->type === TypeJeton::Activation ? 'activer votre compte' : 'définir un nouveau mot de passe';

        return new Content(htmlString: <<<HTML
            <p>Bonjour {$e($this->nomComplet)},</p>
            <p>Votre identifiant de connexion est <strong>{$e($this->identifiant)}</strong>.</p>
            <p>Pour {$action}, ouvrez le lien suivant (valable 24 heures, utilisable une seule fois) :</p>
            <p><a href="{$e($this->lien)}">{$e($this->lien)}</a></p>
            <p>Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.</p>
            <p>Ministère du Budget – DEAMB</p>
            HTML);
    }
}
