import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { DrbFormulaire } from './drb-formulaire';
import { DrbService } from './drb.service';
import { drbFictive } from './drb.fictifs';

function rendre(uuid?: string) {
  const service = {
    lire: vi.fn(() => of(drbFictive())),
    creer: vi.fn(() => of(drbFictive())),
    modifier: vi.fn(() => of(drbFictive())),
  };
  TestBed.configureTestingModule({
    imports: [DrbFormulaire],
    providers: [provideRouter([]), { provide: DrbService, useValue: service }],
  });
  const fixture = TestBed.createComponent(DrbFormulaire);
  if (uuid) {
    fixture.componentRef.setInput('uuid', uuid);
  }
  fixture.detectChanges();
  const router = TestBed.inject(Router);
  const naviguer = vi.spyOn(router, 'navigate').mockResolvedValue(true);
  return { fixture, element: fixture.nativeElement as HTMLElement, service, naviguer };
}

function saisir(element: HTMLElement, selecteur: string, valeur: string): void {
  const champ = element.querySelector<HTMLInputElement | HTMLTextAreaElement>(selecteur)!;
  champ.value = valeur;
  champ.dispatchEvent(new Event('input'));
}

describe('DrbFormulaire', () => {
  it('crée une déclaration puis ouvre sa fiche', () => {
    const { fixture, element, service, naviguer } = rendre();
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    fixture.detectChanges();
    expect(service.creer).not.toHaveBeenCalled();
    expect(element.textContent).toContain('intitulé est obligatoire');

    saisir(element, '#d-exercice', '2027');
    saisir(element, '#d-intitule', 'Déclaration fictive 2027');
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    expect(service.creer).toHaveBeenCalledWith({
      exercice: 2027,
      intitule: 'Déclaration fictive 2027',
      synthese: null,
    });
    expect(naviguer).toHaveBeenCalledWith(['/drb', 'd1']);
  });

  it('modifie le texte sans toucher à l’exercice', () => {
    const { fixture, element, service } = rendre('d1');
    fixture.detectChanges();
    expect(element.querySelector<HTMLInputElement>('#d-exercice')!.disabled).toBe(true);
    saisir(element, '#d-synthese', 'Nouvelle synthèse');
    element.querySelector<HTMLButtonElement>('button[type="submit"]')!.click();
    expect(service.modifier).toHaveBeenCalledWith(expect.objectContaining({ uuid: 'd1' }), {
      intitule: 'Déclaration fictive 2027',
      synthese: 'Nouvelle synthèse',
    });
  });
});
