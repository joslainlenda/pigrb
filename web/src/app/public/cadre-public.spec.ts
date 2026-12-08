import { TestBed } from '@angular/core/testing';
import { CadrePublic } from './cadre-public';

describe('CadrePublic', () => {
  it('affiche le logo officiel avec un texte de remplacement', () => {
    TestBed.configureTestingModule({ imports: [CadrePublic] });
    const fixture = TestBed.createComponent(CadrePublic);
    fixture.detectChanges();
    const logo = (fixture.nativeElement as HTMLElement).querySelector('img')!;

    expect(logo.getAttribute('src')).toBe('images/logo-ministere-budget.png');
    expect(logo.getAttribute('alt')).toBe('République Démocratique du Congo, Ministère du Budget');
  });
});
