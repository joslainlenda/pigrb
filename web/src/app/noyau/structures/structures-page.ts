import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import type { Structure } from '../../api/types';
import { Chiffres } from '../../ui/chiffres';
import { Icone } from '../../ui/icone';
import { PersonneApercu, PileAvatars } from '../../ui/pile-avatars';
import { rxResource } from '../../ui/ressource';
import { StructuresService } from './structures.service';

interface LigneDivision {
  division: Structure;
  bureaux: Structure[];
  effectif: number;
  /** Agents de la division puis de ses bureaux, pour la pile de photos. */
  apercu: PersonneApercu[];
}

/**
 * Structures de la DEAMB : les divisions et leurs bureaux, avec le responsable (agent affecté au
 * grade correspondant) et l'effectif des agents actifs. Lecture seule : la création et la
 * modification des structures sont reportées.
 */
@Component({
  selector: 'pg-structures-page',
  imports: [FormsModule, Chiffres, Icone, PileAvatars],
  templateUrl: './structures-page.html',
  styleUrl: './structures-page.scss',
})
export class StructuresPage {
  private readonly service = inject(StructuresService);

  protected readonly inclureFermees = signal(false);
  protected readonly recherche = signal('');
  protected readonly replies = signal<ReadonlySet<string>>(new Set());

  protected readonly arbre = rxResource({
    params: () => this.inclureFermees(),
    stream: ({ params }) => this.service.arbre(params),
  });

  protected readonly lignes = computed<LigneDivision[]>(() => {
    const terme = normaliser(this.recherche());
    return (this.arbre.value()?.enfants ?? [])
      .map((division) => {
        const bureaux = division.enfants ?? [];
        const correspond = (s: Structure) =>
          !terme ||
          normaliser(
            [
              s.code,
              s.libelle,
              s.responsable?.nom_complet ?? '',
              ...apercu(s).map((p) => p.nom_complet),
            ].join(' '),
          ).includes(terme);
        return {
          division,
          bureaux: correspond(division) ? bureaux : bureaux.filter(correspond),
          effectif: (division.effectif ?? 0) + bureaux.reduce((n, b) => n + (b.effectif ?? 0), 0),
          apercu: [division, ...bureaux].flatMap(apercu).slice(0, 10),
          visible: correspond(division) || bureaux.some(correspond),
        };
      })
      .filter((l) => l.visible);
  });

  protected readonly chiffres = computed(() => {
    const racine = this.arbre.value();
    const divisions = racine?.enfants ?? [];
    const bureaux = divisions.flatMap((d) => d.enfants ?? []);
    const toutes = racine ? [racine, ...divisions, ...bureaux] : [];
    return [
      { libelle: 'Divisions', valeur: racine ? divisions.length : null },
      { libelle: 'Bureaux', valeur: racine ? bureaux.length : null },
      {
        libelle: 'Agents actifs affectés',
        valeur: racine ? toutes.reduce((n, s) => n + (s.effectif ?? 0), 0) : null,
        detail: racine ? `Dont ${racine.effectif ?? 0} à la Direction` : undefined,
      },
      {
        libelle: 'Sans responsable',
        valeur: racine ? toutes.filter((s) => !s.responsable).length : null,
        ton: 'alerte' as const,
      },
    ];
  });

  protected basculer(uuid: string | undefined): void {
    if (!uuid) {
      return;
    }
    const suivant = new Set(this.replies());
    if (suivant.has(uuid)) {
      suivant.delete(uuid);
    } else {
      suivant.add(uuid);
    }
    this.replies.set(suivant);
  }

  protected readonly apercu = apercu;

  protected replie(uuid: string | undefined): boolean {
    return !!uuid && this.replies().has(uuid) && !this.recherche();
  }
}

function apercu(s: Structure): PersonneApercu[] {
  return s.apercu_agents ?? [];
}

function normaliser(texte: string): string {
  return texte
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
    .trim();
}
