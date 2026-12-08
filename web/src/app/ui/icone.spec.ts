import { TestBed } from '@angular/core/testing';
import { ICONES, Icone } from './icone';

describe('Icone', () => {
  it('dessine chaque tracé, masqué aux lecteurs d’écran', () => {
    const fixture = TestBed.createComponent(Icone);
    fixture.componentRef.setInput('nom', 'recherche');
    fixture.componentRef.setInput('taille', 20);
    fixture.detectChanges();
    const svg = (fixture.nativeElement as HTMLElement).querySelector('svg')!;

    expect(svg.getAttribute('aria-hidden')).toBe('true');
    expect(svg.getAttribute('width')).toBe('20');
    expect(svg.querySelectorAll('path')).toHaveLength(ICONES.recherche.length);
  });

  it('a des tracés SVG bien formés', () => {
    for (const [nom, traces] of Object.entries(ICONES)) {
      for (const d of traces) {
        expect(d, nom).toMatch(/^[Mm][\d\s.,\-a-zA-Z]+$/);
      }
    }
  });
});
