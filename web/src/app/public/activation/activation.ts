import { Component, computed, inject, input, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { erreursDeChamp, statut } from '../../api/probleme';
import {
  CRITERES_MOT_DE_PASSE,
  confirmationIdentique,
  motDePasseRobuste,
} from '../../auth/mot-de-passe';
import { SessionService } from '../../auth/session.service';
import { CadrePublic } from '../cadre-public';

type Etat = 'saisie' | 'active' | 'expire';

/** Activation du compte (ou nouveau mot de passe) avec le lien reçu par courriel. */
@Component({
  selector: 'pg-activation',
  imports: [ReactiveFormsModule, RouterLink, CadrePublic],
  templateUrl: './activation.html',
  styles: `
    h1 {
      margin: 0 0 4px;
      font-size: 23px;
      font-weight: 600;
    }
    .intro {
      margin: 0 0 24px;
      color: var(--pg-texte-doux);
      font-size: 15px;
    }
    .criteres {
      list-style: none;
      margin: 0 0 16px;
      padding: 0;
      font-size: 14px;
      color: var(--pg-texte-doux);
    }
    .criteres li {
      display: flex;
      gap: 8px;
      align-items: center;
      min-height: 24px;
    }
    .criteres li::before {
      content: '○';
      width: 14px;
      text-align: center;
    }
    .criteres .ok {
      color: var(--pg-succes);
    }
    .criteres .ok::before {
      content: '✓';
    }
  `,
})
export class Activation {
  private readonly session = inject(SessionService);

  /** Paramètre « jeton » du lien reçu par courriel. */
  readonly jeton = input<string>();

  protected readonly criteres = CRITERES_MOT_DE_PASSE;

  protected readonly formulaire = inject(NonNullableFormBuilder).group(
    {
      motDePasse: ['', [Validators.required, Validators.maxLength(255), motDePasseRobuste]],
      confirmation: ['', Validators.required],
    },
    { validators: confirmationIdentique },
  );

  private readonly saisie = toSignal(this.formulaire.controls.motDePasse.valueChanges, {
    initialValue: '',
  });
  protected readonly respectes = computed(
    () => new Set(this.criteres.filter((c) => c.respecte(this.saisie())).map((c) => c.cle)),
  );

  protected readonly etat = signal<Etat>('saisie');
  protected readonly envoi = signal(false);
  protected readonly tente = signal(false);
  protected readonly erreur = signal<string | null>(null);

  protected activer(): void {
    this.tente.set(true);
    const jeton = this.jeton();
    if (!jeton || this.formulaire.invalid || this.envoi()) {
      return;
    }

    this.envoi.set(true);
    this.erreur.set(null);
    this.session.activer(jeton, this.formulaire.getRawValue().motDePasse).subscribe({
      next: () => this.etat.set('active'),
      error: (e: unknown) => {
        this.envoi.set(false);
        if (statut(e) === 410) {
          this.etat.set('expire');
        } else if (statut(e) === 422) {
          this.erreur.set(
            erreursDeChamp(e, 'mot_de_passe').join(' ') || "Le mot de passe n'est pas accepté.",
          );
        } else {
          this.erreur.set('Le service est momentanément indisponible. Réessayez dans un instant.');
        }
      },
    });
  }

  protected invalide(champ: 'motDePasse' | 'confirmation'): boolean {
    return this.tente() && this.formulaire.controls[champ].invalid;
  }
}
