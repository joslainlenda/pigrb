import { aujourdhuiKinshasa, veilleDe, veilleKinshasa } from './dates';

describe('dates de Kinshasa', () => {
  it('change de jour à minuit à Kinshasa (UTC+1), pas à minuit UTC', () => {
    const tardUtc = new Date('2026-12-08T23:30:00Z'); // 00 h 30 le 9 à Kinshasa

    expect(aujourdhuiKinshasa(tardUtc)).toBe('2026-12-09');
    expect(veilleKinshasa(tardUtc)).toBe('2026-12-08');
  });

  it('donne la veille d’une date, y compris en changeant de mois ou d’année', () => {
    expect(veilleDe('2026-12-11')).toBe('2026-12-10');
    expect(veilleDe('2026-03-01')).toBe('2026-02-28');
    expect(veilleDe('2027-01-01')).toBe('2026-12-31');
  });
});
