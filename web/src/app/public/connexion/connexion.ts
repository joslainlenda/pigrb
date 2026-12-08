import { Component, inject, input, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { statut } from '../../api/probleme';
import { retourSur } from '../../auth/auth.guard';
import { SessionService } from '../../auth/session.service';
import { CadrePublic } from '../cadre-public';

/** Message affiché selon la réponse de POST /auth/connexion (jamais le motif exact d'un refus). */
export function messageConnexion(erreur: unknown): string {
  switch (statut(erreur)) {
    case 401:
      return 'Identifiant ou mot de passe incorrect.';
    case 423:
      return 'Compte temporairement verrouillé après plusieurs tentatives incorrectes. Réessayez dans 15 minutes.';
    case 429:
      return 'Trop de tentatives depuis ce poste. Patientez une minute avant de réessayer.';
    case 422:
      return 'Renseignez votre identifiant et votre mot de passe.';
    default:
      return 'Le service est momentanément indisponible. Réessayez dans un instant.';
  }
}

@Component({
  selector: 'pg-connexion',
  imports: [ReactiveFormsModule, RouterLink, CadrePublic],
  templateUrl: './connexion.html',
  styles: `
    h1 {
      margin: 0 0 4px;
      font-size: 22px;
      font-weight: 600;
    }
    .intro {
      margin: 0 0 24px;
      color: var(--pg-texte-doux);
      font-size: 14px;
    }
    .bas {
      margin: 24px 0 0;
      font-size: 14px;
      text-align: center;
      color: var(--pg-texte-doux);
    }
  `,
})
export class Connexion {
  private readonly session = inject(SessionService);
  private readonly router = inject(Router);

  /** Paramètre « retour » de l'adresse : page demandée avant la connexion. */
  readonly retour = input<string>();

  protected readonly formulaire = inject(NonNullableFormBuilder).group({
    identifiant: ['', [Validators.required, Validators.maxLength(60)]],
    motDePasse: ['', [Validators.required, Validators.maxLength(255)]],
  });

  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly tente = signal(false);

  protected seConnecter(): void {
    this.tente.set(true);
    if (this.formulaire.invalid || this.envoi()) {
      return;
    }

    const { identifiant, motDePasse } = this.formulaire.getRawValue();
    this.envoi.set(true);
    this.erreur.set(null);

    this.session.connecter(identifiant, motDePasse).subscribe({
      next: () => void this.router.navigateByUrl(retourSur(this.retour())),
      error: (e: unknown) => {
        this.erreur.set(messageConnexion(e));
        this.formulaire.controls.motDePasse.reset();
        this.envoi.set(false);
      },
    });
  }

  protected invalide(champ: 'identifiant' | 'motDePasse'): boolean {
    return this.tente() && this.formulaire.controls[champ].invalid;
  }
}
