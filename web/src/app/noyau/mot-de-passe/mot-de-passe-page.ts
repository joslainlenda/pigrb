import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { erreursDeChamp, statut } from '../../api/probleme';
import {
  CRITERES_MOT_DE_PASSE,
  confirmationIdentique,
  motDePasseRobuste,
} from '../../auth/mot-de-passe';
import { SessionService } from '../../auth/session.service';

/** Changement de son propre mot de passe (tout compte connecté). */
@Component({
  selector: 'pg-mot-de-passe-page',
  imports: [ReactiveFormsModule],
  templateUrl: './mot-de-passe-page.html',
  styles: `
    form,
    .message {
      max-width: 440px;
    }
    form,
    .resultat {
      margin-top: 24px;
    }
    .criteres {
      list-style: none;
      margin: -8px 0 16px;
      padding: 0;
      font-size: 13px;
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
export class MotDePassePage {
  private readonly session = inject(SessionService);

  protected readonly criteres = CRITERES_MOT_DE_PASSE;

  protected readonly formulaire = inject(NonNullableFormBuilder).group(
    {
      actuel: ['', [Validators.required, Validators.maxLength(255)]],
      motDePasse: ['', [Validators.required, Validators.maxLength(255), motDePasseRobuste]],
      confirmation: ['', Validators.required],
    },
    { validators: confirmationIdentique },
  );

  private readonly saisie = toSignal(this.formulaire.controls.motDePasse.valueChanges, {
    initialValue: '',
  });
  private readonly actuelSaisi = toSignal(this.formulaire.controls.actuel.valueChanges, {
    initialValue: '',
  });
  protected readonly different = computed(
    () => this.saisie() !== '' && this.saisie() !== this.actuelSaisi(),
  );
  protected readonly respectes = computed(
    () => new Set(this.criteres.filter((c) => c.respecte(this.saisie())).map((c) => c.cle)),
  );

  protected readonly envoi = signal(false);
  protected readonly tente = signal(false);
  protected readonly change = signal(false);
  protected readonly erreurActuel = signal<string | null>(null);
  protected readonly erreur = signal<string | null>(null);

  protected changer(): void {
    this.tente.set(true);
    if (this.formulaire.invalid || this.envoi()) {
      return;
    }

    const { actuel, motDePasse } = this.formulaire.getRawValue();
    this.envoi.set(true);
    this.erreur.set(null);
    this.erreurActuel.set(null);
    this.session.changerMotDePasse(actuel, motDePasse).subscribe({
      next: () => {
        this.envoi.set(false);
        this.change.set(true);
        this.formulaire.reset();
        this.tente.set(false);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        if (statut(e) === 422) {
          this.erreurActuel.set(erreursDeChamp(e, 'mot_de_passe_actuel').join(' ') || null);
          this.erreur.set(erreursDeChamp(e, 'nouveau_mot_de_passe').join(' ') || null);
        } else {
          this.erreur.set('Le service est momentanément indisponible. Réessayez dans un instant.');
        }
      },
    });
  }

  protected invalide(champ: 'actuel' | 'motDePasse' | 'confirmation'): boolean {
    return this.tente() && this.formulaire.controls[champ].invalid;
  }
}
