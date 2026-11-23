import { describe, expect, it } from 'vitest'
import {
  addMonthsToDate,
  expiresAtAfterStartChange,
  localDateString,
  toLocalDateInput,
} from '~/utils/subscriptionDates'

describe('addMonthsToDate', () => {
  it('ne perd pas de jour au passage à l\'heure d\'été (début en hiver, fin en été)', () => {
    // Cas réels : 29/11/2026 → 28/03/2027 et 04/12/2026 → 03/04/2027 avec l'ancien calcul toISOString()
    expect(addMonthsToDate('2026-11-29', 4)).toBe('2027-03-29')
    expect(addMonthsToDate('2026-12-04', 4)).toBe('2027-04-04')
    expect(addMonthsToDate('2027-01-07', 4)).toBe('2027-05-07')
    expect(addMonthsToDate('2026-03-15', 4)).toBe('2026-07-15')
  })

  it('reste juste dans l\'autre sens et sans changement d\'heure', () => {
    expect(addMonthsToDate('2026-08-29', 4)).toBe('2026-12-29')
    expect(addMonthsToDate('2026-09-09', 4)).toBe('2027-01-09')
    expect(addMonthsToDate('2026-01-15', 12)).toBe('2027-01-15')
  })

  it('déborde en fin de mois comme Carbon::addMonths côté API', () => {
    expect(addMonthsToDate('2026-10-31', 4)).toBe('2027-03-03')
  })

  it('renvoie une chaîne vide pour une date absente ou invalide', () => {
    expect(addMonthsToDate('', 4)).toBe('')
    expect(addMonthsToDate('abc', 4)).toBe('')
  })
})

describe('toLocalDateInput', () => {
  it('lit la date API (minuit local sérialisé en UTC) dans le fuseau du navigateur', () => {
    // Minuit local du 09/09 : en Belgique, l'API envoie 2026-09-08T22:00:00Z
    const midnightLocal = new Date(2026, 8, 9).toISOString()
    expect(toLocalDateInput(midnightLocal)).toBe('2026-09-09')
  })

  it('garde une date AAAA-MM-JJ telle quelle et ignore une valeur vide', () => {
    expect(toLocalDateInput('2026-09-09')).toBe('2026-09-09')
    expect(toLocalDateInput(null)).toBe('')
    expect(toLocalDateInput('')).toBe('')
  })

  it('relire puis réenregistrer ne décale plus la date', () => {
    let value = new Date(2026, 8, 9).toISOString()
    for (let i = 0; i < 3; i++) {
      const input = toLocalDateInput(value)
      const [y, m, d] = input.split('-').map(Number)
      value = new Date(y, m - 1, d).toISOString() // ce que l'API renvoie après enregistrement
    }
    expect(toLocalDateInput(value)).toBe('2026-09-09')
  })
})

describe('localDateString', () => {
  it('donne la date locale, pas la date UTC (00h30 locale reste le jour même)', () => {
    expect(localDateString(new Date(2026, 10, 21, 0, 30))).toBe('2026-11-21')
  })
})

describe('expiresAtAfterStartChange', () => {
  it('ne touche pas la date de fin au chargement du formulaire (prolongation manuelle conservée)', () => {
    expect(expiresAtAfterStartChange('2026-09-09', '', 4)).toBeNull()
    expect(expiresAtAfterStartChange('2026-09-09', undefined, 4)).toBeNull()
  })

  it('recalcule la date de fin quand le club change la date de début', () => {
    expect(expiresAtAfterStartChange('2026-11-29', '2026-11-20', 4)).toBe('2027-03-29')
  })

  it('ne recalcule pas sans durée de validité, sans nouvelle date ou si la date est inchangée', () => {
    expect(expiresAtAfterStartChange('2026-11-29', '2026-11-20', null)).toBeNull()
    expect(expiresAtAfterStartChange('', '2026-11-20', 4)).toBeNull()
    expect(expiresAtAfterStartChange('2026-11-29', '2026-11-29', 4)).toBeNull()
  })
})
