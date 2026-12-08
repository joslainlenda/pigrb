/** Pastilles d'initiales : teinte stable tirée du nom, contraste suffisant avec le texte blanc. */
const TEINTES = [
  '#0e7490',
  '#7c3aed',
  '#b45309',
  '#15803d',
  '#be185d',
  '#1d4ed8',
  '#4d7c0f',
  '#9a3412',
];

export function initiales(nom: string | null | undefined): string {
  return (nom ?? '')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((mot) => mot[0])
    .join('')
    .toUpperCase();
}

export function teinte(cle: string | null | undefined): string {
  let somme = 0;
  for (const c of cle ?? '') {
    somme = (somme * 31 + c.charCodeAt(0)) >>> 0;
  }
  return TEINTES[somme % TEINTES.length];
}
