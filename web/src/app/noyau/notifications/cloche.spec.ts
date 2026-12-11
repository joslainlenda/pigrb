import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import type { Notification } from '../../api/types';
import { Cloche } from './cloche';
import { NotificationService } from './notification.service';

const NOTIFICATIONS: Notification[] = [
  {
    uuid: 'n1',
    type: 'pigrb.alertes',
    titre: '2 nouvelles alertes sur les risques budgétaires',
    contenu: 'Le contrôle a relevé 2 nouvelles alertes, dont 1 critique.',
    lien: '/alertes?statut=NOUVELLE',
    cree_le: '2026-12-11T05:30:00Z',
    lue_le: null,
  },
  {
    uuid: 'n2',
    type: 'pigrb.alertes',
    titre: '1 nouvelle alerte sur les risques budgétaires',
    contenu: 'Le contrôle a relevé 1 nouvelle alerte.',
    lien: '/alertes?statut=NOUVELLE',
    cree_le: '2026-12-10T05:30:00Z',
    lue_le: '2026-12-10T08:00:00Z',
  },
];

function rendre() {
  const service = {
    lister: vi.fn(() => of(NOTIFICATIONS)),
    marquerLue: vi.fn(() => of(undefined)),
    toutMarquerLu: vi.fn(() => of(undefined)),
  };
  TestBed.configureTestingModule({
    imports: [Cloche],
    providers: [provideRouter([]), { provide: NotificationService, useValue: service }],
  });
  const fixture = TestBed.createComponent(Cloche);
  fixture.detectChanges();
  const navigation = vi.spyOn(TestBed.inject(Router), 'navigateByUrl').mockResolvedValue(true);
  return { fixture, element: fixture.nativeElement as HTMLElement, service, navigation };
}

describe('Cloche', () => {
  it('compte les notifications non lues et les présente à l’ouverture', () => {
    const { fixture, element } = rendre();
    const cloche = element.querySelector<HTMLButtonElement>('.cloche__bouton')!;
    expect(cloche.getAttribute('aria-label')).toBe('Notifications : 1 non lue');
    expect(element.querySelector('.cloche__compte')?.textContent).toBe('1');

    cloche.click();
    fixture.detectChanges();
    const lignes = element.querySelectorAll('.cloche__notification');
    expect(lignes).toHaveLength(2);
    expect(lignes[0].classList).toContain('cloche__notification--non-lue');
    expect(lignes[1].classList).not.toContain('cloche__notification--non-lue');
  });

  it('marque comme lue et suit le lien de la notification', () => {
    const { fixture, element, service, navigation } = rendre();
    element.querySelector<HTMLButtonElement>('.cloche__bouton')!.click();
    fixture.detectChanges();
    element.querySelector<HTMLButtonElement>('.cloche__notification')!.click();
    fixture.detectChanges();

    expect(service.marquerLue).toHaveBeenCalledWith('n1');
    expect(navigation).toHaveBeenCalledWith('/alertes?statut=NOUVELLE');
    expect(element.querySelector('.cloche__compte')).toBeNull();
  });

  it('marque tout comme lu', () => {
    const { fixture, element, service } = rendre();
    element.querySelector<HTMLButtonElement>('.cloche__bouton')!.click();
    fixture.detectChanges();
    Array.from(element.querySelectorAll<HTMLButtonElement>('button'))
      .find((b) => b.textContent?.includes('Tout marquer'))!
      .click();
    fixture.detectChanges();
    expect(service.toutMarquerLu).toHaveBeenCalled();
    expect(element.querySelector('.cloche__compte')).toBeNull();
  });
});
