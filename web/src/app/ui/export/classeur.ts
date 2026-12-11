/**
 * Export des tableaux en CSV ou en classeur Excel (.xlsx), produits dans le navigateur, sans
 * dépendance : le classeur est un zip « stocké » (sans compression) des quelques fichiers XML
 * exigés par le format Office Open XML.
 */

export type CelluleExport = string | number | null;

export interface TableauExport {
  /** Titre (nom de la feuille Excel, tronqué à 31 caractères). */
  titre: string;
  colonnes: string[];
  lignes: CelluleExport[][];
}

/** Nombre écrit à la française (« 168 000 », « 5,69 », « -3,2 »), sinon null. */
export function nombreFrancais(texte: string): number | null {
  const t = texte.replace(/[\s  ]/g, '');
  if (!/^[-−]?\d+(,\d+)?$/.test(t)) {
    return null;
  }
  return Number(t.replace('−', '-').replace(',', '.'));
}

/** Texte lisible d'une cellule : sans le texte réservé aux lecteurs d'écran ni les éléments exclus. */
function texteCellule(cellule: Element): string {
  const explicite = cellule.getAttribute('data-export');
  if (explicite !== null) {
    return explicite;
  }
  const copie = cellule.cloneNode(true) as Element;
  copie
    .querySelectorAll('.visuellement-masque, [data-export-ignorer], button[aria-label]')
    .forEach((e) => e.remove());
  return (copie.textContent ?? '').replace(/\s+/g, ' ').trim();
}

/**
 * Lit un tableau HTML affiché. Les colonnes dont l'en-tête n'a pas de texte visible (bouton
 * « Ouvrir », case à cocher…) sont écartées, comme les lignes marquées data-export-ignorer.
 * Les nombres écrits à la française deviennent des nombres.
 */
export function lireTableau(table: HTMLTableElement, titre: string): TableauExport {
  const entete = table.tHead?.rows.item(table.tHead.rows.length - 1);
  const enTetes = entete ? Array.from(entete.cells).map(texteCellule) : [];
  const gardees = enTetes.map((t, i) => (t ? i : -1)).filter((i) => i >= 0);
  const lignes: CelluleExport[][] = [];
  for (const corps of Array.from(table.tBodies)) {
    for (const ligne of Array.from(corps.rows)) {
      if (ligne.hasAttribute('data-export-ignorer') || ligne.cells.length < gardees.length) {
        continue;
      }
      const cellules = Array.from(ligne.cells).map(texteCellule);
      const indices = enTetes.length ? gardees : cellules.map((_, i) => i);
      lignes.push(
        indices.map((i) => {
          const t = cellules[i] ?? '';
          return t === '' || t === '—' ? null : (nombreFrancais(t) ?? t);
        }),
      );
    }
  }
  return { titre, colonnes: gardees.map((i) => enTetes[i]), lignes };
}

// --- CSV ---

/** CSV pour Excel en français : BOM UTF-8, séparateur « ; », virgule décimale. */
export function versCsv(t: TableauExport): Blob {
  const champ = (v: CelluleExport): string => {
    if (v === null) {
      return '';
    }
    const s = typeof v === 'number' ? String(v).replace('.', ',') : v;
    return /[";\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
  };
  const texte = [t.colonnes, ...t.lignes].map((l) => l.map(champ).join(';')).join('\r\n');
  return new Blob(['﻿' + texte + '\r\n'], { type: 'text/csv;charset=utf-8' });
}

// --- XLSX ---

function xml(s: string): string {
  return s
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g, '');
}

function colonne(n: number): string {
  let s = '';
  for (let i = n + 1; i > 0; i = Math.floor((i - 1) / 26)) {
    s = String.fromCharCode(65 + ((i - 1) % 26)) + s;
  }
  return s;
}

function feuille(t: TableauExport): string {
  const largeurs = t.colonnes.map((c, i) =>
    Math.min(60, Math.max(8, c.length, ...t.lignes.map((l) => String(l[i] ?? '').length)) + 2),
  );
  const cellule = (v: CelluleExport, ref: string, style: number): string => {
    if (v === null) {
      return '';
    }
    if (typeof v === 'number' && Number.isFinite(v)) {
      return `<c r="${ref}"${style ? ` s="${style}"` : ''}><v>${v}</v></c>`;
    }
    return `<c r="${ref}" t="inlineStr"${style ? ` s="${style}"` : ''}><is><t xml:space="preserve">${xml(String(v))}</t></is></c>`;
  };
  const lignes = [t.colonnes, ...t.lignes]
    .map(
      (l, r) =>
        `<row r="${r + 1}">${l.map((v, c) => cellule(v, colonne(c) + (r + 1), r === 0 ? 1 : 0)).join('')}</row>`,
    )
    .join('');
  return (
    '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
    '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
    '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' +
    `<cols>${largeurs.map((w, i) => `<col min="${i + 1}" max="${i + 1}" width="${w}" customWidth="1"/>`).join('')}</cols>` +
    `<sheetData>${lignes}</sheetData></worksheet>`
  );
}

function nomFeuille(titre: string): string {
  return (titre.replace(/[[\]:*?/\\]/g, ' ').trim() || 'Données').slice(0, 31);
}

export function versXlsx(t: TableauExport): Blob {
  const fichiers: [string, string][] = [
    [
      '[Content_Types].xml',
      '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
    ],
    [
      '_rels/.rels',
      '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
    ],
    [
      'xl/workbook.xml',
      `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="${xml(nomFeuille(t.titre))}" sheetId="1" r:id="rId1"/></sheets></workbook>`,
    ],
    [
      'xl/_rels/workbook.xml.rels',
      '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
    ],
    [
      'xl/styles.xml',
      '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>',
    ],
    ['xl/worksheets/sheet1.xml', feuille(t)],
  ];
  return new Blob([zipStocke(fichiers)], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  });
}

// --- Zip sans compression ---

const TABLE_CRC = (() => {
  const table = new Uint32Array(256);
  for (let n = 0; n < 256; n++) {
    let c = n;
    for (let k = 0; k < 8; k++) {
      c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    }
    table[n] = c >>> 0;
  }
  return table;
})();

export function crc32(octets: Uint8Array): number {
  let c = 0xffffffff;
  for (const o of octets) {
    c = TABLE_CRC[(c ^ o) & 0xff] ^ (c >>> 8);
  }
  return (c ^ 0xffffffff) >>> 0;
}

export function zipStocke(fichiers: [string, string][]): Uint8Array<ArrayBuffer> {
  const encodeur = new TextEncoder();
  const morceaux: Uint8Array[] = [];
  const central: Uint8Array[] = [];
  let position = 0;
  const maintenant = new Date();
  const heure =
    (maintenant.getHours() << 11) | (maintenant.getMinutes() << 5) | (maintenant.getSeconds() >> 1);
  const jour =
    ((maintenant.getFullYear() - 1980) << 9) |
    ((maintenant.getMonth() + 1) << 5) |
    maintenant.getDate();

  for (const [nom, contenu] of fichiers) {
    const n = encodeur.encode(nom);
    const d = encodeur.encode(contenu);
    const crc = crc32(d);
    const local = new DataView(new ArrayBuffer(30));
    local.setUint32(0, 0x04034b50, true);
    local.setUint16(4, 20, true);
    local.setUint16(6, 0x0800, true); // noms en UTF-8
    local.setUint16(8, 0, true); // stocké
    local.setUint16(10, heure, true);
    local.setUint16(12, jour, true);
    local.setUint32(14, crc, true);
    local.setUint32(18, d.length, true);
    local.setUint32(22, d.length, true);
    local.setUint16(26, n.length, true);
    local.setUint16(28, 0, true);
    morceaux.push(new Uint8Array(local.buffer), n, d);

    const entree = new DataView(new ArrayBuffer(46));
    entree.setUint32(0, 0x02014b50, true);
    entree.setUint16(4, 20, true);
    entree.setUint16(6, 20, true);
    entree.setUint16(8, 0x0800, true);
    entree.setUint16(10, 0, true);
    entree.setUint16(12, heure, true);
    entree.setUint16(14, jour, true);
    entree.setUint32(16, crc, true);
    entree.setUint32(20, d.length, true);
    entree.setUint32(24, d.length, true);
    entree.setUint16(28, n.length, true);
    entree.setUint32(42, position, true);
    central.push(new Uint8Array(entree.buffer), n);
    position += 30 + n.length + d.length;
  }
  const tailleCentral = central.reduce((s, m) => s + m.length, 0);
  const fin = new DataView(new ArrayBuffer(22));
  fin.setUint32(0, 0x06054b50, true);
  fin.setUint16(8, fichiers.length, true);
  fin.setUint16(10, fichiers.length, true);
  fin.setUint32(12, tailleCentral, true);
  fin.setUint32(16, position, true);
  const tout = [...morceaux, ...central, new Uint8Array(fin.buffer)];
  const resultat = new Uint8Array(tout.reduce((s, m) => s + m.length, 0));
  let o = 0;
  for (const m of tout) {
    resultat.set(m, o);
    o += m.length;
  }
  return resultat;
}

// --- Fichiers ---

/** Date du jour à Kinshasa, au format AAAA-MM-JJ, pour nommer les fichiers. */
export function dateDuJour(): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Kinshasa' }).format(new Date());
}

/** Nom de fichier sûr : minuscules sans accents, tirets. */
export function nomFichier(base: string, extension: string): string {
  const propre = base
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '');
  return `${propre || 'export'}-${dateDuJour()}.${extension}`;
}

export function enregistrer(fichier: Blob, nom: string): void {
  const url = URL.createObjectURL(fichier);
  const lien = document.createElement('a');
  lien.href = url;
  lien.download = nom;
  lien.click();
  setTimeout(() => URL.revokeObjectURL(url), 0);
}
