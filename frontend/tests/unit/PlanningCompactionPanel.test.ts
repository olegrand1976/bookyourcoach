import { describe, expect, it, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import PlanningCompactionPanel from '~/components/planning/PlanningCompactionPanel.vue'

// Bandeau du planning : signale la proposition du jour et mène à sa page de validation. Données fictives.
const proposal = (groups: number) => ({
  saving_minutes: 40,
  groups: Array.from({ length: groups }, (_, i) => ({ id: i + 1, changes: [{ lesson_id: i + 1 }] })),
})

describe('PlanningCompactionPanel — bandeau de la proposition de planning', () => {
  const get = vi.fn()

  beforeEach(() => {
    get.mockReset()
    ;(globalThis as any).useNuxtApp = () => ({ $api: { get } })
  })

  const mountPanel = async () => {
    const w = mount(PlanningCompactionPanel, {
      props: { date: '2099-11-14' },
      global: { stubs: { NuxtLink: { props: ['to'], template: '<a :data-to="JSON.stringify(to)"><slot /></a>' } } },
    })
    await flushPromises()
    return w
  }

  it('annonce l’attente en moins et mène à la page de validation du jour', async () => {
    get.mockResolvedValue({ data: { success: true, data: proposal(2) } })
    const w = await mountPanel()
    expect(get).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14')
    expect(w.text()).toContain('40 min d’attente payée en moins')
    expect(w.text()).toContain('2 cours changent de moniteur')
    expect(w.text()).toContain('chiffre d’affaires inchangé')
    const link = w.find('[data-testid="compaction-open"]')
    expect(JSON.parse(link.attributes('data-to') as string)).toEqual({ path: '/club/proposition-planning', query: { date: '2099-11-14' } })
  })

  it('reste masqué sans changement proposé ou si l’API échoue', async () => {
    get.mockResolvedValue({ data: { success: true, data: proposal(0) } })
    expect((await mountPanel()).find('[data-testid="planning-compaction-panel"]').exists()).toBe(false)
    get.mockRejectedValue(new Error('réseau'))
    expect((await mountPanel()).find('[data-testid="planning-compaction-panel"]').exists()).toBe(false)
  })
})
