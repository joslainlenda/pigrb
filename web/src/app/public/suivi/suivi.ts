import { Component, inject, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { statut } from '../../api/probleme';
import type { StatutDemande } from '../../api/types';
import { CadrePublic } from '../cadre-public';
import {
  DemandePubliqueService,
  Suivi as ResultatSuivi,
} from '../enregistrement/demande-publique.service';

export const LIBELLES_STATUT_DEMANDE: Record<
  StatutDemande,
  { libelle: string; explication: string }
> = {
  EN_ATTENTE: {
    libelle: 'Reçue, en attente',
    explication: 'Votre demande sera prise en charge prochainement par la Direction.',
  },
  EN_VERIFICATION: {
    libelle: 'En vérification',
    explication: 'Un gestionnaire vérifie les informations fournies.',
  },
  A_COMPLETER: {
    libelle: 'À compléter',
    explication:
      'Des informations manquent. Utilisez le lien reçu par courriel (valable 20 jours) pour compléter la demande.',
  },
  ACCEPTEE: {
    libelle: 'Acceptée',
    explication:
      'Votre fiche est enregistrée. Le lien d’activation de votre compte vous sera envoyé.',
  },
  REJETEE: {
    libelle: 'Rejetée',
    explication: 'La demande n’a pas été retenue, pour le motif indiqué ci-dessous.',
  },
};

const HEURE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'long',
  timeStyle: 'short',
  timeZone: 'Africa/Kinshasa',
});

/** Suivi public d'une demande : numéro de suivi et date de naissance, aucune donnée personnelle en retour. */
@Component({
  selector: 'pg-suivi',
  imports: [ReactiveFormsModule, RouterLink, CadrePublic],
  template: `
    <pg-cadre-public>
      <h1>Suivre ma demande</h1>
      <p class="intro">Saisissez le numéro de suivi reçu à l'envoi et votre date de naissance.</p>

      @if (resultat(); as r) {
        <div class="resultat" role="status">
          <p class="resultat__statut" [attr.data-statut]="r.statut">
            {{ libelles[r.statut].libelle }}
          </p>
          <p>{{ libelles[r.statut].explication }}</p>
          @if (r.motif) {
            <p class="resultat__motif"><strong>Motif :</strong> {{ r.motif }}</p>
          }
          <p class="doux">Dernière mise à jour : {{ heure(r.mis_a_jour_le) }}</p>
        </div>
      }
      @if (erreur(); as message) {
        <p class="message message--erreur" role="alert">{{ message }}</p>
      }

      <form [formGroup]="formulaire" (ngSubmit)="rechercher()" novalidate>
        <div class="champ">
          <label for="numero">Numéro de suivi</label>
          <input
            id="numero"
            formControlName="numero"
            placeholder="DE-2026-XXXX-XXXX"
            autocomplete="off"
            [attr.aria-invalid]="tente() && formulaire.controls.numero.invalid"
          />
        </div>
        <div class="champ">
          <label for="naissance">Date de naissance</label>
          <input
            id="naissance"
            type="date"
            formControlName="naissance"
            [attr.aria-invalid]="tente() && formulaire.controls.naissance.invalid"
          />
        </div>
        <button type="submit" class="bouton bouton--principal bouton--large" [disabled]="envoi()">
          {{ envoi() ? 'Recherche…' : 'Voir le statut' }}
        </button>
      </form>

      <p class="pied"><a routerLink="/enregistrement">Déposer une demande</a></p>
    </pg-cadre-public>
  `,
  styles: `
    h1 {
      margin: 0 0 4px;
      font-size: 23px;
      font-weight: 600;
    }
    .intro,
    .doux {
      margin: 0 0 20px;
      font-size: 15px;
      color: var(--pg-texte-doux);
    }
    .resultat {
      margin-bottom: 20px;
      padding: 16px;
      border-radius: var(--pg-rayon);
      background: var(--pg-surface-douce);
      border: 1px solid var(--pg-bordure);
      font-size: 15px;
    }
    .resultat p {
      margin: 0 0 8px;
    }
    .resultat__statut {
      font-size: 18px;
      font-weight: 600;
    }
    .resultat__statut[data-statut='ACCEPTEE'] {
      color: var(--pg-succes);
    }
    .resultat__statut[data-statut='A_COMPLETER'] {
      color: var(--pg-alerte);
    }
    .resultat__statut[data-statut='REJETEE'] {
      color: var(--pg-danger);
    }
    .pied {
      margin: 20px 0 0;
      text-align: center;
      font-size: 14px;
    }
  `,
})
export class Suivi {
  private readonly service = inject(DemandePubliqueService);

  protected readonly libelles = LIBELLES_STATUT_DEMANDE;
  protected readonly formulaire = inject(NonNullableFormBuilder).group({
    numero: ['', [Validators.required, Validators.maxLength(30)]],
    naissance: ['', Validators.required],
  });
  protected readonly tente = signal(false);
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);
  protected readonly resultat = signal<ResultatSuivi | null>(null);

  protected rechercher(): void {
    this.tente.set(true);
    if (this.formulaire.invalid || this.envoi()) {
      this.erreur.set(
        this.formulaire.invalid ? 'Saisissez le numéro de suivi et la date de naissance.' : null,
      );
      return;
    }
    const { numero, naissance } = this.formulaire.getRawValue();
    this.envoi.set(true);
    this.erreur.set(null);
    this.resultat.set(null);
    this.service.suivre(numero, naissance).subscribe({
      next: (r) => {
        this.envoi.set(false);
        this.resultat.set(r);
      },
      error: (e: unknown) => {
        this.envoi.set(false);
        this.erreur.set(
          statut(e) === 404
            ? 'Aucune demande ne correspond à ce numéro et à cette date de naissance.'
            : statut(e) === 429
              ? 'Trop de recherches. Patientez une minute avant de réessayer.'
              : 'Le service est momentanément indisponible. Réessayez dans un instant.',
        );
      },
    });
  }

  protected heure(iso: string): string {
    return HEURE_KINSHASA.format(new Date(iso));
  }
}
