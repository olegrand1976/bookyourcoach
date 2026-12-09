import { describe, expect, it } from 'vitest'
import {
  formatYmdFr,
  unassignedSubscriptionLink,
  unassignedSubscriptionsCount,
  unassignedSubscriptionsWarning,
} from '../../utils/payrollPeriod'

describe('paie : abonnements comptés dans la paie d’aucun enseignant', () => {
  it('lit le nombre dans les statistiques du rapport', () => {
    expect(unassignedSubscriptionsCount({ abonnements_sans_enseignant: 3 })).toBe(3)
    expect(unassignedSubscriptionsCount({ abonnements_sans_enseignant: 0 })).toBe(0)
    expect(unassignedSubscriptionsCount({})).toBe(0)
    expect(unassignedSubscriptionsCount(null)).toBe(0)
  })

  it('n’affiche aucun bandeau sans abonnement à signaler', () => {
    expect(unassignedSubscriptionsWarning(0)).toBeNull()
    expect(unassignedSubscriptionsWarning(Number.NaN)).toBeNull()
  })

  it('accorde le bandeau au singulier et au pluriel', () => {
    expect(unassignedSubscriptionsWarning(1)).toBe(
      "1 abonnement n'est compté dans la paie d'aucun enseignant : attribuez-lui un enseignant.",
    )
    expect(unassignedSubscriptionsWarning(4)).toBe(
      "4 abonnements ne sont comptés dans la paie d'aucun enseignant : attribuez-leur un enseignant.",
    )
  })

  it('renvoie vers la fiche de l’abonnement dans l’écran Abonnements', () => {
    expect(unassignedSubscriptionLink({ subscription_instance_id: 42 })).toBe('/club/subscriptions?instance=42')
  })

  it('affiche la date de paiement sans décalage de fuseau', () => {
    expect(formatYmdFr('2025-11-04')).toBe('04/11/2025')
    expect(formatYmdFr(null)).toBe('—')
  })
})
