import { EMPTY, Observable, expand, map, reduce } from 'rxjs';

/** Page renvoyée par les listes de l'API (meta.total, meta.par_page). */
interface PageApi<T> {
  donnees: T[];
  meta: { page?: number; par_page?: number; total?: number };
}

/** Plafond de lignes exportées depuis une liste paginée (100 par page, 50 pages). */
export const LIGNES_EXPORT_MAX = 5000;

/**
 * Charge toutes les pages d'une liste filtrée (100 lignes par requête, maximum admis par l'API)
 * et renvoie toutes les lignes, dans l'ordre.
 */
export function toutesLesPages<T>(page: (n: number) => Observable<PageApi<T>>): Observable<T[]> {
  return page(1).pipe(
    expand((p) => {
      const { page: n = 1, par_page: taille = p.donnees.length, total = 0 } = p.meta;
      return p.donnees.length && n * taille < Math.min(total, LIGNES_EXPORT_MAX)
        ? page(n + 1)
        : EMPTY;
    }),
    map((p) => p.donnees),
    reduce((tout, lignes) => [...tout, ...lignes], [] as T[]),
  );
}
