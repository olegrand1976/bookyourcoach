import { describe, expect, it, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import PlanningCompactionPanel from '~/components/planning/PlanningCompactionPanel.vue'

// Proposition de planning de la veille (Q593, Q594) : données fictives.
const proposal = (over: Record<string, unknown> = {}) => ({
  date: '2099-11-14',
  status: 'proposed',
  max_changes: 3,
  current_gap_minutes: 40,
  current_gap_amount: 14,
  proposed_gap_minutes: 0,
  proposed_gap_amount: 0,
  gain_amount: 14,
  changes: [
    { lesson_id: 3, group: 1, time: '09:40–10:00', students: 'Élève A', from_teacher: 'Moniteur 1', to_teacher: 'Moniteur 2', applied: false },
    { lesson_id: 7, group: 5, time: '11:00–11:20', students: 'Élève B', from_teacher: 'Moniteur 5', to_teacher: 'Moniteur 6', applied: false },
  ],
  apply_deadline: '2099-11-13 21:25',
  can_apply: true,
  ...over,
})

describe('PlanningCompactionPanel — proposition de planning de la veille', () => {
  const get = vi.fn()
  const post = vi.fn()

  beforeEach(() => {
    get.mockReset()
    post.mockReset()
    get.mockResolvedValue({ data: { success: true, data: proposal(), max_changes: 3 } })
    post.mockResolvedValue({ data: { success: true, data: proposal({ status: 'applied', can_apply: false }), message: 'ok' } })
    ;(globalThis as any).useNuxtApp = () => ({ $api: { get, post } })
  })

  const mountPanel = async (openInitially = false) => {
    const w = mount(PlanningCompactionPanel, { props: { date: '2099-11-14', openInitially } })
    await flushPromises()
    return w
  }

  it('annonce le gain et le nombre de cours qui changent de moniteur', async () => {
    const w = await mountPanel()
    expect(get).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14')
    expect(w.text()).toContain('14,00 € d’attente payée en moins')
    expect(w.text()).toContain('2 cours changent de moniteur')
    expect(w.find('[data-testid="compaction-apply-all"]').exists()).toBe(false)
  })

  it('applique tout (corps vide) puis prévient le planning', async () => {
    const w = await mountPanel(true)
    await w.find('[data-testid="compaction-apply-all"]').trigger('click')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14/apply', {})
    expect(w.emitted('applied')).toHaveLength(1)
  })

  it('applique seulement les groupes cochés', async () => {
    const w = await mountPanel(true)
    await w.find('[data-testid="compaction-group-5"]').setValue(true)
    await w.find('[data-testid="compaction-apply-selected"]').trigger('click')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14/apply', { groups: [5] })
  })

  it('recalcule avec le plafond du club', async () => {
    const w = await mountPanel(true)
    await w.find('input[type="number"]').setValue(1)
    await w.find('[data-testid="compaction-recompute"]').trigger('click')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14/recompute', { max_changes: 1 })
  })

  it('ne montre rien quand il n’y a rien à gagner, ni pour un jour passé', async () => {
    get.mockResolvedValue({ data: { success: true, data: proposal({ status: 'no_gain', changes: [] }), max_changes: 3 } })
    const w = await mountPanel()
    expect(w.find('[data-testid="planning-compaction-panel"]').exists()).toBe(false)

    get.mockClear()
    const past = mount(PlanningCompactionPanel, { props: { date: '2000-01-01' } })
    await flushPromises()
    expect(get).not.toHaveBeenCalled()
    expect(past.find('[data-testid="planning-compaction-panel"]').exists()).toBe(false)
  })
})
