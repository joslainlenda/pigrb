import {
  crc32,
  lireTableau,
  nombreFrancais,
  nomFichier,
  versCsv,
  versXlsx,
  zipStocke,
} from './classeur';

function tableau(html: string): HTMLTableElement {
  const div = document.createElement('div');
  div.innerHTML = html;
  return div.querySelector('table')!;
}

describe('export des tableaux', () => {
  it('reconnaît les nombres écrits à la française', () => {
    expect(nombreFrancais('168 000')).toBe(168000);
    expect(nombreFrancais('5,69')).toBe(5.69);
    expect(nombreFrancais('-3,2')).toBe(-3.2);
    expect(nombreFrancais('RB-2026-0001')).toBeNull();
    expect(nombreFrancais('12 %')).toBeNull();
    expect(nombreFrancais('15/10/2026')).toBeNull();
  });

  it('lit un tableau affiché sans le texte masqué ni les colonnes sans en-tête', () => {
    const t = lireTableau(
      tableau(`<table>
        <thead><tr><th>Variable</th><th>2025</th><th><span class="visuellement-masque">Détail</span></th></tr></thead>
        <tbody>
          <tr><th>PIB <span class="visuellement-masque">nominal</span></th><td>178 000<sup data-export-ignorer>e</sup></td><td><a>Ouvrir</a></td></tr>
          <tr data-export-ignorer><td colspan="3">détail déplié</td></tr>
          <tr><th>Dette</th><td>—</td><td></td></tr>
          <tr><th>Solde</th><td data-export="n.c.">?</td><td></td></tr>
        </tbody></table>`),
      'Essai',
    );
    expect(t.colonnes).toEqual(['Variable', '2025']);
    expect(t.lignes).toEqual([
      ['PIB', 178000],
      ['Dette', null],
      ['Solde', 'n.c.'],
    ]);
  });

  it('écrit un CSV pour Excel en français', async () => {
    const blob = versCsv({
      titre: 'x',
      colonnes: ['Nom', 'Valeur'],
      lignes: [
        ['Dette; publique', 5.69],
        ['Citation "x"', null],
      ],
    });
    // Blob.text() retire le BOM au décodage : on lit les octets.
    const octets = new Uint8Array(await blob.arrayBuffer());
    expect(Array.from(octets.slice(0, 3))).toEqual([0xef, 0xbb, 0xbf]);
    expect(new TextDecoder('utf-8', { ignoreBOM: true }).decode(octets).slice(1)).toBe(
      'Nom;Valeur\r\n"Dette; publique";5,69\r\n"Citation ""x""";\r\n',
    );
  });

  it('calcule le CRC-32 du format zip', () => {
    expect(crc32(new TextEncoder().encode('123456789'))).toBe(0xcbf43926);
  });

  it('produit un zip valide (signatures et répertoire central)', () => {
    const zip = zipStocke([
      ['a.txt', 'bonjour'],
      ['dossier/é.xml', '<x/>'],
    ]);
    const vue = new DataView(zip.buffer);
    expect(vue.getUint32(0, true)).toBe(0x04034b50);
    const fin = zip.length - 22;
    expect(vue.getUint32(fin, true)).toBe(0x06054b50);
    expect(vue.getUint16(fin + 10, true)).toBe(2);
    const debutCentral = vue.getUint32(fin + 16, true);
    expect(vue.getUint32(debutCentral, true)).toBe(0x02014b50);
  });

  it('produit un classeur xlsx avec nombres et textes échappés', async () => {
    const blob = versXlsx({
      titre: 'Registre [test]',
      colonnes: ['Référence', 'Montant'],
      lignes: [['RB <1> & co', 1250.5]],
    });
    expect(blob.type).toContain('spreadsheetml');
    const texte = new TextDecoder().decode(new Uint8Array(await blob.arrayBuffer()));
    expect(texte).toContain('<sheet name="Registre  test"');
    expect(texte).toContain('<v>1250.5</v>');
    expect(texte).toContain('RB &lt;1&gt; &amp; co');
  });

  it('nomme les fichiers sans accents, datés', () => {
    expect(nomFichier('Matrice de criticité', 'xlsx')).toMatch(
      /^matrice-de-criticite-\d{4}-\d{2}-\d{2}\.xlsx$/,
    );
  });
});
