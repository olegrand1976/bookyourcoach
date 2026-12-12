import { describe, expect, it, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import PlanningProposalReview from '~/components/planning/PlanningProposalReview.vue'

// Page de validation de la proposition de planning : un changement à la fois, impact financier. Données fictives.
const side = (total: number, wait: number) => ({ lessons_amount: total - wait, wait_minutes: wait ? 40 : 0, wait_amount: wait, total_amount: total, margin_amount: 144 - total })
const group = (id: number, over: Record<string, unknown> = {}) => ({
  id,
  saving: 16,
  wait_delta: -14,
  lessons_delta: -2,
  wait_minutes_delta: -40,
  starts_at: '2099-11-14 09:40',
  can_apply: true,
  changes: [{ lesson_id: id, time: '09:40–10:00', students: `Élève ${id}`, from_teacher: 'Moniteur A', to_teacher: 'Moniteur B' }],
  ...over,
})
const proposal = (over: Record<string, unknown> = {}) => ({
  date: '2099-11-14',
  status: 'proposed',
  max_changes: 3,
  lessons_count: 8,
  revenue_amount: 144,
  current: side(84, 28),
  proposed: side(52, 0),
  saving_minutes: 80,
  saving_amount: 32,
  groups: [group(3), group(7)],
  teachers: [{ teacher_id: 1, name: 'Moniteur A', before: { lessons: 2, from: '09:00', to: '10:00', wait_minutes: 20, cost: 24 }, after: { lessons: 1, from: '09:00', to: '09:20', wait_minutes: 0, cost: 8 } }],
  applied_count: 0,
  rejected_count: 0,
  ...over,
})

describe('PlanningProposalReview — validation un par un', () => {
  const get = vi.fn()
  const post = vi.fn()
  const toast = { success: vi.fn(), error: vi.fn() }

  beforeEach(() => {
    get.mockReset()
    post.mockReset()
    toast.success.mockReset()
    toast.error.mockReset()
    get.mockResolvedValue({ data: { success: true, data: proposal(), max_changes: 3 } })
    post.mockResolvedValue({ data: { success: true, data: proposal({ groups: [group(7)], applied_count: 1 }), message: 'Le cours a changé de moniteur.' } })
    ;(globalThis as any).useNuxtApp = () => ({ $api: { get, post } })
    ;(globalThis as any).useToast = () => toast
  })

  const mountReview = async () => {
    const w = mount(PlanningProposalReview, { props: { date: '2099-11-14' } })
    await flushPromises()
    return w
  }

  it('met en avant l’attente en moins, puis le chiffre d’affaires inchangé, le coût et la marge pour information', async () => {
    const w = await mountReview()
    expect(w.find('[data-testid="proposal-minutes"]').text()).toContain('1 h 20 en moins')
    expect(w.find('[data-testid="proposal-group-3"]').text()).toContain('40 min d’attente en moins')
    expect(w.text()).toContain('ne tient compte que des minutes d’attente')
    expect(get).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14')
    const money = w.find('[data-testid="proposal-money"]').text()
    expect(money).toContain('inchangé')
    expect(money).toMatch(/144,00\s€/)
    expect(money).toMatch(/84,00\s€/)
    expect(money).toMatch(/52,00\s€/)
    expect(w.find('[data-testid="proposal-margin"]').text()).toMatch(/\+32,00\s€/)
    expect(w.text()).toContain('Moniteur A')
  })

  it('valide un seul changement à la fois puis affiche la proposition recalculée', async () => {
    const w = await mountReview()
    await w.find('[data-testid="proposal-apply-3"]').trigger('click')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14/apply', { groups: [3] })
    expect(toast.success).toHaveBeenCalledWith('Le cours a changé de moniteur.')
    expect(w.find('[data-testid="proposal-group-3"]').exists()).toBe(false)
    expect(w.find('[data-testid="proposal-group-7"]').exists()).toBe(true)
    expect(w.emitted('changed')).toHaveLength(1)
  })

  it('refuse un changement', async () => {
    const w = await mountReview()
    await w.find('[data-testid="proposal-reject-7"]').trigger('click')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14/reject', { group: 7 })
  })

  it('« Tout valider » envoie seulement les changements encore modifiables', async () => {
    get.mockResolvedValue({ data: { success: true, data: proposal({ groups: [group(3), group(7), group(9, { can_apply: false })] }) } })
    const w = await mountReview()
    expect(w.find('[data-testid="proposal-apply-9"]').exists()).toBe(false)
    await w.find('[data-testid="proposal-apply-all"]').trigger('click')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14/apply', { groups: [3, 7] })
  })

  it('proposition périmée (409) : message et rechargement', async () => {
    post.mockRejectedValue({ response: { status: 409, data: { message: 'Le planning a changé depuis la proposition.' } } })
    const w = await mountReview()
    await w.find('[data-testid="proposal-apply-3"]').trigger('click')
    await flushPromises()
    expect(toast.error).toHaveBeenCalledWith('Le planning a changé depuis la proposition.')
    expect(get).toHaveBeenCalledTimes(2)
  })

  it('recalcule avec un nouveau plafond', async () => {
    const w = await mountReview()
    await w.find('#proposal-max-changes').setValue(1)
    await w.find('[data-testid="proposal-recompute"]').trigger('click')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/club/planning-proposals/2099-11-14/recompute', { max_changes: 1 })
  })
})
