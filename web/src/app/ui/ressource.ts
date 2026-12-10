import { ResourceRef, computed } from '@angular/core';
import { RxResourceOptions, rxResource as rxResourceAngular } from '@angular/core/rxjs-interop';

/**
 * rxResource dont value() ne lève jamais d'exception.
 *
 * Avec Angular, lire value() d'une ressource en erreur lève une exception : dans un gabarit, une
 * seule ressource secondaire en échec (photo en quarantaine, doublons hors périmètre…) interrompt
 * alors le rendu de tout l'écran, et les boutons semblent ne plus rien faire. Ici, value() rend
 * undefined en cas d'erreur ; error() reste disponible pour afficher le message adapté.
 */
export function rxResource<T, R>(options: RxResourceOptions<T, R>): ResourceRef<T | undefined> {
  const ressource = rxResourceAngular(options);
  const brute = ressource.value;
  const sure = computed(() => {
    try {
      return brute();
    } catch {
      return undefined;
    }
  });
  Object.defineProperty(ressource, 'value', {
    value: Object.assign(sure, {
      set: brute.set.bind(brute),
      update: brute.update.bind(brute),
      asReadonly: () => sure,
    }),
  });
  return ressource;
}
