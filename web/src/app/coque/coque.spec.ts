import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { SessionService } from '../auth/session.service';
import { Coque } from './coque';

function menu(permissions: string[]): string[] {
  TestBed.configureTestingModule({
    imports: [Coque],
    providers: [
      provideRouter([]),
      {
        provide: SessionService,
        useValue: {
          possede: (p: string) => permissions.includes(p),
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

  it("affiche les initiales de l'agent connecté", () => {
    menu([]);
    const fixture = TestBed.createComponent(Coque);
    fixture.detectChanges();

    expect(
      (fixture.nativeElement as HTMLElement).querySelector('.compte__avatar')?.textContent?.trim(),
    ).toBe('MK');
  });
});
