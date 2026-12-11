import { Component, computed, effect, inject, input, signal, untracked } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { probleme } from '../../api/probleme';
import type { AlerteResume, NiveauAlerte, StatutAlerte } from '../../api/types-pigrb';
import { HEURE_KINSHASA } from '../../noyau/demandes/libelles';
import { Observable, map } from 'rxjs';
import type { TableauExport } from '../../ui/export/classeur';
import { toutesLesPages } from '../../ui/export/pages';
import { Exporter } from '../../ui/exporter';
import { Icone } from '../../ui/icone';
import { rxResource } from '../../ui/ressource';
import { AlerteService, FiltresAlertes } from './alerte.service';
import {
  LIBELLES_NIVEAU_ALERTE,
  LIBELLES_STATUT_ALERTE,
  NIVEAUX_ALERTE,
  valeurAlerte,
} from './libelles';

type Onglet = StatutAlerte | 'OUVERTES' | '';

/**
 * Alertes sur les risques : ouvertes d'abord, puis par niveau et date de détection. Les filtres
 * de statut et de fiche peuvent venir de l'adresse (lien d'une notification, d'une fiche).
 */
@Component({
  selector: 'pg-alertes-page',
  imports: [FormsModule, RouterLink, Exporter, Icone],
  templateUrl: './alertes-page.html',
  styleUrl: './alertes.scss',
})
export class AlertesPage {
  private readonly service = inject(AlerteService);
  private readonly router = inject(Router);

  /** Paramètres d'adresse (?statut=…&fiche=…). */
  readonly statut = input<string>();
  readonly fiche = input<string>();

  protected readonly libellesStatut = LIBELLES_STATUT_ALERTE;
  protected readonly libellesNiveau = LIBELLES_NIVEAU_ALERTE;
  protected readonly niveaux = NIVEAUX_ALERTE;
  protected readonly valeur = valeurAlerte;
  protected readonly onglets: { valeur: Onglet; libelle: string }[] = [
    { valeur: 'OUVERTES', libelle: 'Ouvertes' },
    { valeur: 'NOUVELLE', libelle: 'Nouvelles' },
    { valeur: 'PRISE_EN_CHARGE', libelle: 'Prises en charge' },
    { valeur: 'RESOLUE', libelle: 'Résolues' },
    { valeur: 'IGNOREE', libelle: 'Ignorées' },
    { valeur: 'LEVEE', libelle: 'Levées' },
    { valeur: '', libelle: 'Toutes' },
  ];

  protected readonly onglet = signal<Onglet>('OUVERTES');
  protected readonly niveau = signal<NiveauAlerte | ''>('');
  protected readonly regle = signal('');
  protected readonly ficheFiltre = signal('');
  protected readonly page = signal(1);
  protected readonly menuFiltres = signal(false);
  protected readonly nombreFiltres = computed(
    () => [this.niveau(), this.regle(), this.ficheFiltre()].filter(Boolean).length,
  );

  private readonly criteres = computed<FiltresAlertes>(() => ({
    statut: this.onglet(),
    niveau: this.niveau(),
    regle: this.regle(),
    fiche: this.ficheFiltre(),
    page: this.page(),
  }));

  protected readonly alertes = rxResource({
    params: () => this.criteres(),
    stream: ({ params }) => this.service.lister(params),
  });

  /** Export de toutes les alertes de l'onglet et des filtres en cours. */
  protected readonly exporterAlertes = (): Observable<TableauExport> => {
    const filtres = this.criteres();
    return toutesLesPages((page) => this.service.lister({ ...filtres, page }, 100)).pipe(
      map((alertes) => ({
        titre: 'Alertes sur les risques',
        colonnes: [
          'Niveau',
          'Alerte',
          'Risque',
          'Intitulé du risque',
          'Valeur relevée',
          'Seuil',
          'Unité',
          'Détectée le',
          'Statut',
          'Suivie par',
        ],
        lignes: alertes.map((a) => [
          LIBELLES_NIVEAU_ALERTE[a.niveau],
          a.regle.libelle,
          a.fiche.reference,
          a.fiche.intitule,
          a.valeur_observee,
          a.valeur_seuil,
          a.unite,
          HEURE_KINSHASA.format(new Date(a.detectee_le)),
          LIBELLES_STATUT_ALERTE[a.statut],
          a.prise_en_charge_par,
        ]),
      })),
    );
  };
  protected readonly regles = rxResource({ stream: () => this.service.regles() });

  protected readonly pages = computed(() => {
    const meta = this.alertes.value()?.meta;
    return meta?.total && meta.par_page ? Math.max(1, Math.ceil(meta.total / meta.par_page)) : 1;
  });

  /** Fiche filtrée, reprise d'une ligne affichée pour nommer le filtre. */
  protected readonly ficheNommee = computed(() => {
    const uuid = this.ficheFiltre();
    return uuid
      ? this.alertes.value()?.donnees.find((a) => a.fiche.uuid === uuid)?.fiche
      : undefined;
  });

  protected readonly controleEnCours = signal(false);
  protected readonly annonce = signal<string | null>(null);
  protected readonly erreur = signal<string | null>(null);

  constructor() {
    effect(() => {
      const statut = this.statut();
      const fiche = this.fiche() ?? '';
      untracked(() => {
        const connu = this.onglets.some((o) => o.valeur === statut);
        this.onglet.set(statut !== undefined && connu ? (statut as Onglet) : 'OUVERTES');
        this.ficheFiltre.set(fiche);
        this.page.set(1);
      });
    });
  }

  protected compte(o: Onglet): number | null {
    const c = this.alertes.value()?.compteurs;
    if (!c) {
      return null;
    }
    if (o === 'OUVERTES') {
      return c.NOUVELLE + c.PRISE_EN_CHARGE;
    }
    if (o === '') {
      return Object.values(c).reduce((s, n) => s + n, 0);
    }
    return c[o];
  }

  protected choisirOnglet(o: Onglet): void {
    this.onglet.set(o);
    this.page.set(1);
  }

  protected filtrerNiveau(valeur: string): void {
    this.niveau.set(valeur as NiveauAlerte | '');
    this.page.set(1);
  }

  protected filtrerRegle(valeur: string): void {
    this.regle.set(valeur);
    this.page.set(1);
  }

  protected retirerFiche(): void {
    this.ficheFiltre.set('');
    this.page.set(1);
    void this.router.navigate([], { queryParams: { fiche: null }, queryParamsHandling: 'merge' });
  }

  protected effacerFiltres(): void {
    this.niveau.set('');
    this.regle.set('');
    if (this.ficheFiltre()) {
      this.retirerFiche();
    }
    this.page.set(1);
  }

  protected controler(): void {
    this.controleEnCours.set(true);
    this.annonce.set(null);
    this.erreur.set(null);
    this.service.controler().subscribe({
      next: (b) => {
        this.controleEnCours.set(false);
        this.annonce.set(
          `Contrôle effectué : ${b.regles} règle${b.regles > 1 ? 's' : ''} active${b.regles > 1 ? 's' : ''}, ` +
            `${b.detectees} situation${b.detectees > 1 ? 's' : ''} relevée${b.detectees > 1 ? 's' : ''}, ` +
            `${b.nouvelles} nouvelle${b.nouvelles > 1 ? 's' : ''} alerte${b.nouvelles > 1 ? 's' : ''}` +
            (b.critiques ? ` dont ${b.critiques} critique${b.critiques > 1 ? 's' : ''}` : '') +
            `, ${b.levees} levée${b.levees > 1 ? 's' : ''}.`,
        );
        this.alertes.reload();
      },
      error: (e: unknown) => {
        this.controleEnCours.set(false);
        this.erreur.set(
          probleme(e)?.detail ?? 'Le contrôle n’a pas pu être lancé. Réessayez dans un instant.',
        );
      },
    });
  }

  protected detectee(a: AlerteResume): string {
    return HEURE_KINSHASA.format(new Date(a.detectee_le));
  }
}
