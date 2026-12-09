import { describe, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import PayrollMonthConfirmModal from '~/components/payroll/PayrollMonthConfirmModal.vue'
import EditPaymentsModal from '~/components/payroll/EditPaymentsModal.vue'
import {
  buildPayrollConfirmationPayload,
  formatSignedEuro,
  isPayrollPeriodValidatable,
  payrollComparisonSummary,
  payrollRevocationLine,
  payrollValidationBadge,
  type PayrollValidation,
} from '../../utils/payrollPeriod'

const nbsp = (s: string) => s.replace(/[  ]/g, ' ')

const validation = (over: Partial<PayrollValidation> = {}): PayrollValidation => ({
  id: 1,
  year: 2025,
  month: 11,
  status: 'validated',
  calculation_version: '2026-12-09',
  total_a_payer: 30,
  validated_at: '2025-12-05T13:03:00+00:00',
  validated_by_name: 'Gérant Fictif',
  ...over,
})

describe('paie : mois validé (instantané figé)', () => {
  it('ne rend validable qu’un mois terminé (mois en cours provisoire, mois futurs refusés)', () => {
    const now = new Date(2026, 11, 9) // 9 décembre 2026
    expect(isPayrollPeriodValidatable(2026, 11, now)).toBe(true)
    expect(isPayrollPeriodValidatable(2025, 12, now)).toBe(true)
    expect(isPayrollPeriodValidatable(2026, 12, now)).toBe(false)
    expect(isPayrollPeriodValidatable(2027, 1, now)).toBe(false)
  })

  it('affiche le badge « Validé le … par … » à l’heure de Bruxelles', () => {
    expect(payrollValidationBadge(validation())).toBe('Validé le 05/12/2025 à 14:03 par Gérant Fictif')
    expect(payrollValidationBadge(null)).toBeNull()
    expect(payrollValidationBadge(validation({ status: 'revoked' }))).toBeNull()
  })

  it('décrit une validation retirée avec son motif et le total d’avant', () => {
    const line = nbsp(payrollRevocationLine(validation({
      status: 'revoked',
      revoked_at: '2025-12-10T09:00:00+00:00',
      revoked_by_name: 'Gérant Fictif',
      revocation_reason: 'Tarif corrigé',
    })))
    expect(line).toContain('(total 30,00 €)')
    expect(line).toContain('retirée le 10/12/2025 à 10:00 par Gérant Fictif : Tarif corrigé')
  })

  it('construit la confirmation forte, avec le motif seulement pour dévalider', () => {
    expect(buildPayrollConfirmationPayload({ method: 'password', password: 'secret' })).toEqual({
      confirmation_method: 'password',
      password: 'secret',
    })
    expect(buildPayrollConfirmationPayload({ method: 'totp', code: '123 456' }, '  Erreur de tarif ')).toEqual({
      confirmation_method: 'totp',
      code: '123456',
      reason: 'Erreur de tarif',
    })
  })

  it('résume l’écart avec le calcul du jour', () => {
    expect(nbsp(payrollComparisonSummary({ total_valide: 30, total_actuel: 50, ecart_total: 20, has_differences: true })))
      .toBe("Le calcul du jour paierait 20,00 € de plus (50,00 € au lieu de 30,00 €). Le mois validé n'est pas modifié.")
    expect(nbsp(payrollComparisonSummary({ total_valide: 30, total_actuel: 25, ecart_total: -5, has_differences: true })))
      .toContain('5,00 € de moins')
    expect(payrollComparisonSummary({ total_valide: 30, total_actuel: 30, ecart_total: 0, has_differences: false }))
      .toBe('Aucun écart : le calcul du jour donne les mêmes montants que le mois validé.')
    expect(nbsp(formatSignedEuro(20))).toBe('+20,00 €')
    expect(nbsp(formatSignedEuro(-5.5))).toBe('−5,50 €')
  })
})

describe('PayrollMonthConfirmModal — confirmation forte', () => {
  const props = {
    show: true,
    title: 'Dévalider le mois',
    periodLabel: 'novembre 2025',
    message: 'Le mois sera recalculé.',
  }

  it('exige un motif d’au moins 5 caractères pour dévalider', async () => {
    const w = mount(PayrollMonthConfirmModal, { props: { ...props, requireReason: true } })
    const submit = w.find('button[type="submit"]')

    await w.find('input[type="password"]').setValue('secret')
    expect(submit.attributes('disabled')).toBeDefined()

    await w.find('textarea').setValue('Tarif corrigé')
    expect(submit.attributes('disabled')).toBeUndefined()

    await w.find('form').trigger('submit')
    expect(w.emitted('confirm')?.[0]).toEqual([{ method: 'password', password: 'secret' }, 'Tarif corrigé'])
  })

  it('valide par code 2FA à 6 chiffres, sans motif', async () => {
    const w = mount(PayrollMonthConfirmModal, { props: { ...props, title: 'Valider le mois' } })
    expect(w.find('textarea').exists()).toBe(false)

    await w.findAll('button').find((b) => b.text() === 'Code 2FA')!.trigger('click')
    const code = w.find('input[autocomplete="one-time-code"]')
    await code.setValue('12345')
    expect(w.find('button[type="submit"]').attributes('disabled')).toBeDefined()
    await code.setValue('123456')
    await w.find('form').trigger('submit')
    expect(w.emitted('confirm')?.[0]).toEqual([{ method: 'totp', code: '123456' }, undefined])
  })
})

describe('EditPaymentsModal — mois validé en lecture seule', () => {
  const payments = (readOnly: boolean) => ({
    data: {
      success: true,
      data: {
        teacher_id: 7,
        period: { year: 2025, month: 11, month_name: 'novembre' },
        lessons: [{
          id: 1, type: 'lesson', date: '2025-11-10', time: '10:00', course_type: 'Cours', student_name: 'Élève',
          price: 25, montant: null, commission: 30, est_legacy: false, date_paiement: null, counted_in_payroll: true,
        }],
        subscriptions: [],
        totals: { total_lessons: 30, total_subscriptions: 0, total_attente: 0, total_commissions_dcl: 30, total_commissions_ndcl: 0, total_a_payer: 30 },
        read_only: readOnly,
        validation: readOnly ? validation() : null,
      },
    },
  })

  async function open(readOnly: boolean) {
    const api = { get: vi.fn().mockResolvedValue(payments(readOnly)), put: vi.fn(), post: vi.fn() }
    ;(globalThis as any).useNuxtApp = () => ({ $api: api })
    const w = mount(EditPaymentsModal, {
      props: { show: false, year: 2025, month: 11, teacherId: 7, teacherName: 'Ens Un' },
    })
    await w.setProps({ show: true })
    await flushPromises()
    return { w, api }
  }

  it('masque toute action de modification sur un mois validé', async () => {
    const { w } = await open(true)
    expect(w.find('[data-testid="payments-read-only"]').text()).toContain('Validé le 05/12/2025 à 14:03 par Gérant Fictif')
    expect(w.text()).toContain('Paiements du mois validé')
    expect(w.find('input[type="checkbox"]').exists()).toBe(false)
    expect(w.text()).not.toContain('Marquer comme payé')
    expect(w.text()).not.toContain('Recharger (réinitialiser)')
    expect(w.find('button[title="Valider le paiement"]').exists()).toBe(false)
  })

  it('garde les actions sur un mois non validé', async () => {
    const { w } = await open(false)
    expect(w.find('[data-testid="payments-read-only"]').exists()).toBe(false)
    expect(w.text()).toContain('Marquer comme payé')
    expect(w.find('button[title="Valider le paiement"]').exists()).toBe(true)
  })
})
