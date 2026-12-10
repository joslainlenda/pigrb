import { BandeauStatistiques } from '../statistiques/bandeau-statistiques';
import { Component, computed, inject, signal } from '@angular/core';
import { rxResource } from '../../ui/ressource';
import { FormsModule } from '@angular/forms';
import { aujourdhuiKinshasa } from '../../api/dates';
import { probleme } from '../../api/probleme';
import type { EvenementAudit } from '../../api/types';
import { Icone } from '../../ui/icone';
import { AuditService, Integrite, LIBELLES_ACTION_AUDIT } from './audit.service';

const HEURE_KINSHASA = new Intl.DateTimeFormat('fr-FR', {
  dateStyle: 'short',
  timeStyle: 'medium',
  timeZone: 'Africa/Kinshasa',
});

interface Difference {
  champ: string;
  avant: string;
  apres: string;
}

/** Journal d'audit : recherche par action et par période, détail avant/après, contrôle d'intégrité. */
@Component({
  selector: 'pg-audit-page',
  imports: [FormsModule, Icone, BandeauStatistiques],
  templateUrl: './audit-page.html',
  styles: `
    .integrite {
      margin: 4px 20px 8px;
    }
    .detail__corps {
      padding-top: 4px;
      font-size: 13px;
    }
    .detail__corps table {
      width: auto;
      min-width: 50%;
    }
    .detail__corps th,
    .detail__corps td {
      height: 36px;
      background: transparent;
    }
    .detail__meta {
      margin: 0 0 8px;
      color: var(--pg-texte-doux);
    }
    code {
      font-size: 12px;
      word-break: break-all;
    }
  `,
})
export class AuditPage {
  private readonly service = inject(AuditService);

  protected readonly libelles = LIBELLES_ACTION_AUDIT;
  protected readonly actions = Object.keys(LIBELLES_ACTION_AUDIT);

  protected readonly action = signal('');
  protected readonly du = signal(`${aujourdhuiKinshasa().slice(0, 4)}-01-01`);
  protected readonly au = signal(aujourdhuiKinshasa());
  protected readonly page = signal(1);

  protected readonly evenements = rxResource({
    params: () => ({ action: this.action(), du: this.du(), au: this.au(), page: this.page() }),
    stream: ({ params }) => this.service.evenements(params),
  });

  protected readonly pages = computed(() => {
    const meta = this.evenements.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });

  protected readonly ouvert = signal<number | null>(null);

  protected readonly integrite = signal<Integrite | null>(null);
  protected readonly verification = signal(false);
  protected readonly erreurIntegrite = signal<string | null>(null);

  protected filtrer(champ: 'action' | 'du' | 'au', valeur: string): void {
    this[champ].set(valeur);
    this.page.set(1);
    this.integrite.set(null);
  }

  protected basculer(e: EvenementAudit): void {
    this.ouvert.set(this.ouvert() === e.id ? null : (e.id ?? null));
  }

  protected verifier(): void {
    if (!this.du() || !this.au()) {
      this.erreurIntegrite.set('Choisissez la période à vérifier (du… au…).');
      return;
    }
    this.verification.set(true);
    this.erreurIntegrite.set(null);
    this.service.integrite(this.du(), this.au()).subscribe({
      next: (resultat) => {
        this.integrite.set(resultat);
        this.verification.set(false);
      },
      error: (e: unknown) => {
        this.verification.set(false);
        this.erreurIntegrite.set(
          probleme(e)?.detail ?? 'La vérification a échoué. Réessayez dans un instant.',
        );
      },
    });
  }

  protected libelle(action: string | undefined): string {
    return (action && this.libelles[action]) ?? action ?? '';
  }

  protected heure(iso: string | undefined): string {
    return iso ? HEURE_KINSHASA.format(new Date(iso)) : '—';
  }

  /** Champs modifiés, pris dans l'union des clés « avant » et « après ». */
  protected differences(e: EvenementAudit): Difference[] {
    const avant = (e.avant ?? {}) as Record<string, unknown>;
    const apres = (e.apres ?? {}) as Record<string, unknown>;
    const champs = [...new Set([...Object.keys(avant), ...Object.keys(apres)])].sort();
    return champs.map((champ) => ({
      champ,
      avant: champ in avant ? this.valeur(avant[champ]) : '—',
      apres: champ in apres ? this.valeur(apres[champ]) : '—',
    }));
  }

  private valeur(v: unknown): string {
    if (v === null || v === undefined) {
      return '—';
    }
    return typeof v === 'object' ? JSON.stringify(v) : String(v);
  }
}
