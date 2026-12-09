import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { ref, computed, watch, onMounted } from 'vue'
import PayrollPage from '../../pages/club/payroll.vue'

/**
 * Écran « Paie » du club : mois validé (badge, comparaison, dévalidation) et mois à valider.
 * Données fictives.
 */
const validation = {
  id: 3,
  year: 2026,
  month: 11,
  status: 'validated',
  calculation_version: '2026-12-09',
  total_a_payer: 30,
  validated_at: '2026-12-05T13:03:00+00:00',
  validated_by_name: 'Gérant Fictif',
}

const statistics = { total_a_payer: 30, total_commissions_dcl: 30, total_commissions_ndcl: 0, nombre_enseignants: 1 }
const report = { 7: { enseignant_id: 7, nom_enseignant: 'Ens Un', total_a_payer: 30, total_commissions_dcl: 30, total_commissions_ndcl: 0 } }

function details(validated: boolean) {
  return {
    data: {
      success: true,
      data: {
        report,
        statistics,
        unassigned_subscriptions: [],
        period: { year: 2026, month: 11, month_name: 'novembre' },
        source: validated ? 'snapshot' : 'live',
        validation: validated ? validation : null,
        validatable: true,
        validation_history: validated
          ? []
          : [{ ...validation, id: 2, status: 'revoked', revoked_at: '2026-12-06T08:00:00+00:00', revoked_by_name: 'Gérant Fictif', revocation_reason: 'Tarif corrigé' }],
      },
    },
  }
}

function list(validated: boolean) {
  return {
    data: {
      success: true,
      data: [{ year: 2026, month: 11, month_name: 'novembre', statistics, teachers_count: 1, validation: validated ? validation : null }],
    },
  }
}

const comparison = {
  data: {
    success: true,
    data: {
      total_valide: 30,
      total_actuel: 50,
      ecart_total: 20,
      has_differences: true,
      calculation_version_validee: '2026-12-09',
      calculation_version_actuelle: '2026-12-09',
      teachers: [{ enseignant_id: 7, nom_enseignant: 'Ens Un', total_valide: 30, total_actuel: 50, ecart: 20, minutes_cours_valide: 60, minutes_cours_actuel: 60 }],
    },
  },
}

const apiGet = vi.fn()
const apiPost = vi.fn()

function routeGet(validated: boolean) {
  apiGet.mockImplementation((url: string) => {
    if (url === '/club/payroll/reports') return Promise.resolve(list(validated))
    if (url.endsWith('/comparison')) return Promise.resolve(comparison)
    return Promise.resolve(details(validated))
  })
}

describe('Écran « Paie » : mois validé', () => {
  beforeEach(() => {
    // La page s'appuie sur les auto-imports Nuxt : on remplace les mocks non réactifs du setup.
    Object.assign(globalThis, { ref, computed, watch, onMounted })
    global.useNuxtApp = vi.fn(() => ({ $api: { get: apiGet, post: apiPost, put: vi.fn() } }))
    apiGet.mockReset()
    apiPost.mockReset()
    // L'écran filtre la liste sur l'année en cours : date figée au 9 décembre 2026.
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 11, 9, 12, 0))
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  const mountPage = async () => {
    const wrapper = mount(PayrollPage, { global: { stubs: { NuxtLink: true } } })
    await flushPromises()
    return wrapper
  }

  it('affiche « Validé le … par … », compare au calcul du jour sans rien écrire', async () => {
    routeGet(true)
    const w = await mountPage()

    expect(w.find('[data-testid="payroll-report-validated"]').text()).toContain('Validé le 05/12/2026')
    expect(w.find('[data-testid="payroll-validation-badge"]').text())
      .toContain('Validé le 05/12/2026 à 14:03 par Gérant Fictif')
    expect(w.find('[data-testid="payroll-validate"]').exists()).toBe(false)

    await w.find('[data-testid="payroll-compare"]').trigger('click')
    await flushPromises()

    expect(apiGet).toHaveBeenCalledWith('/club/payroll/reports/2026/11/comparison')
    const panel = w.find('[data-testid="payroll-comparison"]').text().replace(/[  ]/g, ' ')
    expect(panel).toContain('20,00 € de plus')
    expect(panel).toContain('+20,00 €')
    expect(apiPost).not.toHaveBeenCalled()
  })

  it('dévalide avec mot de passe et motif', async () => {
    routeGet(true)
    apiPost.mockResolvedValue({ data: { success: true, message: 'Mois dévalidé' } })
    const w = await mountPage()

    await w.find('[data-testid="payroll-unvalidate"]').trigger('click')
    const modal = w.find('[data-testid="payroll-month-confirm"]')
    await modal.find('textarea').setValue('Tarif corrigé')
    await modal.find('input[type="password"]').setValue('secret')
    await modal.find('form').trigger('submit')
    await flushPromises()

    expect(apiPost).toHaveBeenCalledWith('/club/payroll/reports/2026/11/unvalidate', {
      confirmation_method: 'password',
      password: 'secret',
      reason: 'Tarif corrigé',
    })
  })

  it('propose de valider un mois terminé et montre l’historique des validations retirées', async () => {
    routeGet(false)
    apiPost.mockRejectedValueOnce({ response: { status: 422, data: { success: false, message: 'Mot de passe incorrect.' } } })
    const w = await mountPage()

    expect(w.find('[data-testid="payroll-validation-badge"]').exists()).toBe(false)
    expect(w.text()).toContain('Validations retirées (1)')
    expect(w.text()).toContain('Tarif corrigé')

    await w.find('[data-testid="payroll-validate"]').trigger('click')
    const modal = w.find('[data-testid="payroll-month-confirm"]')
    expect(modal.find('textarea').exists()).toBe(false)
    await modal.find('input[type="password"]').setValue('mauvais')
    await modal.find('form').trigger('submit')
    await flushPromises()

    expect(apiPost).toHaveBeenCalledWith('/club/payroll/reports/2026/11/validate', {
      confirmation_method: 'password',
      password: 'mauvais',
    })
    expect(w.find('[data-testid="payroll-month-confirm"]').text()).toContain('Mot de passe incorrect.')
  })
})
