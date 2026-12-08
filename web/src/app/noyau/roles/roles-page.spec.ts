import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
import { RolesPage } from './roles-page';
import { RolesService } from './roles.service';

describe('RolesPage', () => {
  it('croise les rôles et les permissions par module', async () => {
    TestBed.configureTestingModule({
      imports: [RolesPage],
      providers: [
        {
          provide: RolesService,
          useValue: {
            roles: () =>
              of([
                { code: 'AUDITEUR', libelle: 'Auditeur', permissions: ['noyau.audit.consulter'] },
                {
                  code: 'GEST_UTILISATEURS',
                  libelle: 'Gestionnaire des utilisateurs',
                  permissions: ['noyau.compte.consulter', 'noyau.compte.gerer'],
                },
              ]),
            permissions: () =>
              of([
                {
                  code: 'noyau.compte.consulter',
                  module: 'NOYAU',
                  libelle: 'Consulter les comptes',
                },
                { code: 'noyau.compte.gerer', module: 'NOYAU', libelle: 'Gérer les comptes' },
                {
                  code: 'noyau.audit.consulter',
                  module: 'NOYAU',
                  libelle: "Consulter le journal d'audit",
                  sensible: true,
                },
              ]),
          },
        },
      ],
    });
    const fixture = TestBed.createComponent(RolesPage);
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();
    const element = fixture.nativeElement as HTMLElement;

    const entetes = Array.from(element.querySelectorAll('thead th')).map((th) =>
      th.textContent?.trim(),
    );
    expect(entetes).toEqual(['Permission', 'Auditeur', 'Gestionnaire des utilisateurs']);
    expect(element.querySelector('tr.module')?.textContent).toContain('NOYAU');

    const cases = (ligne: number) =>
      Array.from(
        element.querySelectorAll('tbody tr:not(.module)')[ligne].querySelectorAll('td'),
      ).map((td) => td.textContent?.trim());
    expect(cases(0)).toEqual(['non accordée', '✓accordée']);
    expect(cases(2)).toEqual(['✓accordée', 'non accordée']);
    expect(element.querySelectorAll('tbody tr:not(.module)')[2].textContent).toContain('sensible');
  });
});
