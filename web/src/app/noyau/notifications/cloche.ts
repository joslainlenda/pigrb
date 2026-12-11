import { Component, ElementRef, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { NavigationEnd, Router } from '@angular/router';
import { filter } from 'rxjs';
import type { Notification } from '../../api/types';
import { HEURE_KINSHASA } from '../demandes/libelles';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { NotificationService } from './notification.service';

/**
 * Cloche de la barre supérieure : nombre de notifications non lues et panneau des plus récentes.
 * La liste est relue à chaque changement d'écran et à l'ouverture du panneau.
 */
@Component({
  selector: 'pg-cloche',
  imports: [Icone],
  templateUrl: './cloche.html',
  styleUrl: './cloche.scss',
  host: {
    '(document:keydown.escape)': 'ouvert.set(false)',
    '(document:click)': 'clicDehors($event)',
  },
})
export class Cloche {
  private readonly service = inject(NotificationService);
  private readonly router = inject(Router);
  private readonly hote = inject<ElementRef<HTMLElement>>(ElementRef);

  protected readonly ouvert = signal(false);
  protected readonly notifications = rxResource({ stream: () => this.service.lister() });
  protected readonly nonLues = computed(
    () => (this.notifications.value() ?? []).filter((n) => !n.lue_le).length,
  );
  protected readonly libelle = computed(() => {
    const n = this.nonLues();
    return n ? `Notifications : ${n} non lue${n > 1 ? 's' : ''}` : 'Notifications';
  });

  constructor() {
    this.router.events
      .pipe(
        filter((e) => e instanceof NavigationEnd),
        takeUntilDestroyed(),
      )
      .subscribe(() => this.notifications.reload());
  }

  protected basculer(): void {
    this.ouvert.update((o) => !o);
    if (this.ouvert()) {
      this.notifications.reload();
    }
  }

  protected clicDehors(evenement: MouseEvent): void {
    if (this.ouvert() && !this.hote.nativeElement.contains(evenement.target as Node)) {
      this.ouvert.set(false);
    }
  }

  protected ouvrir(n: Notification): void {
    this.ouvert.set(false);
    if (!n.lue_le) {
      this.marquer(n);
    }
    if (n.lien) {
      void this.router.navigateByUrl(n.lien);
    }
  }

  protected toutLire(): void {
    this.service.toutMarquerLu().subscribe(() => {
      const maintenant = new Date().toISOString();
      this.notifications.update((liste) =>
        liste?.map((n) => (n.lue_le ? n : { ...n, lue_le: maintenant })),
      );
    });
  }

  private marquer(n: Notification): void {
    this.service
      .marquerLue(n.uuid)
      .subscribe(() =>
        this.notifications.update((liste) =>
          liste?.map((x) => (x.uuid === n.uuid ? { ...x, lue_le: new Date().toISOString() } : x)),
        ),
      );
  }

  protected quand(n: Notification): string {
    return HEURE_KINSHASA.format(new Date(n.cree_le));
  }
}
