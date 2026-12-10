import { Injector, runInInjectionContext } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Observable, of, throwError } from 'rxjs';
import { rxResource } from './ressource';

describe('rxResource sûr', () => {
  function creer<T>(flux: () => Observable<T>) {
    return runInInjectionContext(TestBed.inject(Injector), () => rxResource({ stream: flux }));
  }

  /** Laisse la ressource charger (effets, puis promesse interne). */
  async function charger(): Promise<void> {
    TestBed.tick();
    await new Promise((r) => setTimeout(r));
    TestBed.tick();
  }

  it('rend undefined au lieu de lever une exception quand la ressource est en erreur', async () => {
    const ressource = creer(() => throwError(() => new Error('409')));
    await charger();

    expect(ressource.error()).toBeTruthy();
    expect(() => ressource.value()).not.toThrow();
    expect(ressource.value()).toBeUndefined();
    expect(ressource.hasValue()).toBe(false);
  });

  it('rend la valeur reçue et accepte une valeur posée', async () => {
    const ressource = creer(() => of(3));
    await charger();
    expect(ressource.value()).toBe(3);

    ressource.set(5);
    expect(ressource.value()).toBe(5);
    expect(ressource.hasValue()).toBe(true);
  });

  it('suit les rechargements', async () => {
    let n = 0;
    const ressource = creer(() => of(++n));
    await charger();
    expect(ressource.value()).toBe(1);
    ressource.reload();
    await charger();
    expect(ressource.value()).toBe(2);
  });
});
