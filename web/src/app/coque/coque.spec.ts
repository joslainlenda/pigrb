import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { SessionService } from '../auth/session.service';
import { NotificationService } from '../noyau/notifications/notification.service';
import { MessagerieService } from '../messagerie/messagerie.service';
import { Coque } from './coque';

function menu(permissions: string[], photo: string | null = null): string[] {
  TestBed.configureTestingModule({
    imports: [Coque],
    providers: [
      provideRouter([]),
      { provide: NotificationService, useValue: { lister: () => of([]) } },
      {
        provide: MessagerieService,
        useValue: { nonLues: signal(3), actualiserNonLues: () => undefined },
      },
      {
        provide: SessionService,
        useValue: {
          possede: (p: string) => permissions.includes(p),
          possedeModule: (prefixe: string) => permissions.some((p) => p.startsWith(prefixe)),
          photo: () => photo,
          compte: () => ({
            identifiant: '1234567',
            agent: { nom_complet: 'MUKENDI KAPINGA Jean' },
          }),
        },
      },
    ],
  });
  const fixture = TestBed.createComponent(Coque);
  fixture.detectChanges();
  return Array.from(
    (fixture.nativeElement as HTMLElement).querySelectorAll('.menu__liste .menu__lien'),
  ).map((e) => e.textContent!.trim());
}

describe('Coque', () => {
  it("n'affiche que les entrées autorisées par les permissions", () => {
    const entrees = menu(['noyau.compte.consulter']);

    expect(entrees).toContain('Comptes utilisateurs');
    expect(entrees).toContain('Référentiels');
    expect(entrees).not.toContain("Journal d'audit");
    expect(entrees).not.toContain('Agents');
  });

  it("limite l'agent de saisie PIGRB au registre des risques", () => {
    const entrees = menu(['pigrb.risque.consulter', 'pigrb.risque.saisir', 'pigrb.mesure.gerer']);

    expect(entrees).toContain('Registre des risques');
    for (const cache of [
      'Cartographie',
      'Alertes',
      'Données économiques',
      'Simulations',
      'Passifs éventuels',
      'Déclarations (DRB)',
      'Tableau de bord des risques',
      'Tableau de bord',
      'Structures',
      'Référentiels',
    ]) {
      expect(entrees).not.toContain(cache);
    }
  });

  it('montre les écrans d’analyse à qui peut les consulter', () => {
    const entrees = menu(['pigrb.risque.consulter', 'pigrb.analyse.consulter']);

    expect(entrees).toContain('Cartographie');
    expect(entrees).toContain('Déclarations (DRB)');
    expect(entrees).not.toContain('Structures');
  });

  it('montre la messagerie à tout compte, avec le nombre de conversations non lues', () => {
    menu([]);
    const fixture = TestBed.createComponent(Coque);
    fixture.detectChanges();
    const lien = Array.from(
      (fixture.nativeElement as HTMLElement).querySelectorAll<HTMLElement>('.menu__lien'),
    ).find((e) => e.textContent?.includes('Messagerie'));

    expect(lien?.querySelector('.menu__pastille')?.textContent?.trim()).toBe('3');
  });

  it("affiche l'avatar par défaut quand l'agent n'a pas de photo", () => {
    menu([]);
    const fixture = TestBed.createComponent(Coque);
    fixture.detectChanges();

    expect(
      (fixture.nativeElement as HTMLElement)
        .querySelector('.compte__avatar img')
        ?.getAttribute('src'),
    ).toBe('/images/avatar-defaut.png');
  });

  it("affiche sa photo à la place de l'avatar par défaut quand elle existe", () => {
    menu([], '/api/v1/noyau/auth/moi/photo?v=abc');
    const fixture = TestBed.createComponent(Coque);
    fixture.detectChanges();

    expect(
      (fixture.nativeElement as HTMLElement)
        .querySelector('.compte__avatar img')
        ?.getAttribute('src'),
    ).toBe('/api/v1/noyau/auth/moi/photo?v=abc');
  });

  it('bascule le thème sombre sur <html> et le retire en quittant la coque', () => {
    localStorage.removeItem('pigrb.theme');
    menu([]);
    const fixture = TestBed.createComponent(Coque);
    fixture.detectChanges();
    const bouton = (fixture.nativeElement as HTMLElement).querySelector<HTMLButtonElement>(
      '.barre__droite .barre__icone',
    )!;
    const avant = document.documentElement.dataset['theme'];

    bouton.click();
    fixture.detectChanges();
    expect(document.documentElement.dataset['theme']).toBe(avant === 'sombre' ? 'clair' : 'sombre');
    expect(localStorage.getItem('pigrb.theme')).toBe(document.documentElement.dataset['theme']);

    fixture.destroy();
    expect(document.documentElement.dataset['theme']).toBeUndefined();
    localStorage.removeItem('pigrb.theme');
  });

  it('replie le menu en rail et garde ce choix', () => {
    localStorage.removeItem('pigrb.menu-replie');
    menu([]);
    const fixture = TestBed.createComponent(Coque);
    fixture.detectChanges();
    const racine = fixture.nativeElement as HTMLElement;

    racine.querySelector<HTMLButtonElement>('[aria-controls="menu-lateral"]')!.click();
    fixture.detectChanges();

    expect(racine.querySelector('.coque')?.classList).toContain('coque--replie');
    expect(localStorage.getItem('pigrb.menu-replie')).toBe('oui');
    localStorage.removeItem('pigrb.menu-replie');
  });

  it('cherche un écran sans tenir compte des accents', () => {
    menu(['noyau.compte.consulter']);
    const fixture = TestBed.createComponent(Coque);
    fixture.detectChanges();
    const racine = fixture.nativeElement as HTMLElement;
    const champ = racine.querySelector<HTMLInputElement>('#recherche-globale')!;

    champ.dispatchEvent(new Event('focus'));
    champ.value = 'referentiel';
    champ.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    const options = Array.from(racine.querySelectorAll('[role="option"]')).map((o) =>
      o.textContent!.trim(),
    );
    expect(options).toEqual(['Référentiels']);
  });
});
