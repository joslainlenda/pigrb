import { aujourdhuiKinshasa, veilleKinshasa } from './dates';

describe('dates de Kinshasa', () => {
  it('change de jour à minuit à Kinshasa (UTC+1), pas à minuit UTC', () => {
    const tardUtc = new Date('2026-12-08T23:30:00Z'); // 00 h 30 le 9 à Kinshasa

    expect(aujourdhuiKinshasa(tardUtc)).toBe('2026-12-09');
    expect(veilleKinshasa(tardUtc)).toBe('2026-12-08');
  });
});
