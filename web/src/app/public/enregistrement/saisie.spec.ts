import { normaliserTelephone } from './saisie';

describe('normaliserTelephone', () => {
  it.each([
    ['0812 345 678', '+243812345678'],
    ['+243 812-345-678', '+243812345678'],
    ['00243812345678', '+243812345678'],
    ['243812345678', '+243812345678'],
    ['812345678', '+243812345678'],
  ])('reconnaît %s', (saisie, attendu) => {
    expect(normaliserTelephone(saisie)).toBe(attendu);
  });

  it.each(['+33 6 12 34 56 78', '0012345678', '12345'])('refuse %s', (saisie) => {
    expect(normaliserTelephone(saisie)).toBeNull();
  });
});
