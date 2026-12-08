/**
 * Résolution du défi anti-robot (GET /public/defi) : trouver « solution » telle que
 * SHA-256(« défi:solution ») commence par « difficulte » bits nuls. Calcul fait dans le
 * navigateur, par tranches, pour ne pas figer la page (≈ 260 000 essais pour 18 bits).
 */

const K = new Uint32Array([
  0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
  0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
  0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
  0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
  0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
  0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
  0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
  0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2,
]);

const encodeur = new TextEncoder();
const W = new Uint32Array(64);

/** SHA-256 d'une chaîne (UTF-8), en octets. */
export function sha256(texte: string): Uint8Array {
  const message = encodeur.encode(texte);
  const longueur = message.length;
  const blocs = Math.ceil((longueur + 9) / 64);
  const donnees = new Uint8Array(blocs * 64);
  donnees.set(message);
  donnees[longueur] = 0x80;
  const vue = new DataView(donnees.buffer);
  vue.setUint32(donnees.length - 8, Math.floor((longueur * 8) / 2 ** 32));
  vue.setUint32(donnees.length - 4, (longueur * 8) >>> 0);

  const h = new Uint32Array([
    0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19,
  ]);
  for (let bloc = 0; bloc < blocs; bloc++) {
    for (let i = 0; i < 16; i++) {
      W[i] = vue.getUint32(bloc * 64 + i * 4);
    }
    for (let i = 16; i < 64; i++) {
      const s0 = rotr(W[i - 15], 7) ^ rotr(W[i - 15], 18) ^ (W[i - 15] >>> 3);
      const s1 = rotr(W[i - 2], 17) ^ rotr(W[i - 2], 19) ^ (W[i - 2] >>> 10);
      W[i] = (W[i - 16] + s0 + W[i - 7] + s1) >>> 0;
    }
    let [a, b, c, d, e, f, g, hh] = h;
    for (let i = 0; i < 64; i++) {
      const t1 =
        (hh + (rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25)) + ((e & f) ^ (~e & g)) + K[i] + W[i]) >>> 0;
      const t2 = ((rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22)) + ((a & b) ^ (a & c) ^ (b & c))) >>> 0;
      hh = g;
      g = f;
      f = e;
      e = (d + t1) >>> 0;
      d = c;
      c = b;
      b = a;
      a = (t1 + t2) >>> 0;
    }
    h[0] += a;
    h[1] += b;
    h[2] += c;
    h[3] += d;
    h[4] += e;
    h[5] += f;
    h[6] += g;
    h[7] += hh;
  }

  const resultat = new Uint8Array(32);
  const sortie = new DataView(resultat.buffer);
  h.forEach((mot, i) => sortie.setUint32(i * 4, mot));
  return resultat;
}

function rotr(x: number, n: number): number {
  return (x >>> n) | (x << (32 - n));
}

/** Vrai si l'empreinte commence par « bits » bits nuls (même règle que l'API). */
export function commenceParZeros(empreinte: Uint8Array, bits: number): boolean {
  const octets = Math.floor(bits / 8);
  for (let i = 0; i < octets; i++) {
    if (empreinte[i] !== 0) {
      return false;
    }
  }
  const reste = bits % 8;
  return reste === 0 || empreinte[octets] >> (8 - reste) === 0;
}

/** Cherche la solution par tranches de « tranche » essais, en rendant la main entre deux. */
export async function resoudreDefi(
  defi: string,
  difficulte: number,
  tranche = 20000,
): Promise<string> {
  for (let n = 0; ; n += tranche) {
    for (let i = n; i < n + tranche; i++) {
      if (commenceParZeros(sha256(`${defi}:${i}`), difficulte)) {
        return String(i);
      }
    }
    await new Promise((suite) => setTimeout(suite, 0));
  }
}
