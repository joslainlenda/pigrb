import { commenceParZeros, resoudreDefi, sha256 } from './defi';

const hex = (octets: Uint8Array) =>
  Array.from(octets, (o) => o.toString(16).padStart(2, '0')).join('');

describe('défi anti-robot', () => {
  it('calcule SHA-256 comme la norme (vecteurs FIPS 180-2)', () => {
    expect(hex(sha256('abc'))).toBe(
      'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad',
    );
    expect(hex(sha256(''))).toBe(
      'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
    );
    expect(hex(sha256('é'.repeat(40)))).toHaveLength(64);
  });

  it('compte les bits nuls en tête', () => {
    expect(commenceParZeros(new Uint8Array([0, 0x0f, 0xff]), 12)).toBe(true);
    expect(commenceParZeros(new Uint8Array([0, 0x1f, 0xff]), 12)).toBe(false);
  });

  it('trouve une solution vérifiable', async () => {
    const solution = await resoudreDefi('abc.123.sig', 10, 500);
    expect(commenceParZeros(sha256(`abc.123.sig:${solution}`), 10)).toBe(true);
  });
});
