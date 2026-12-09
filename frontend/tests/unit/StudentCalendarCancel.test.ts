import { describe, expect, it, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import StudentCalendar from '~/components/StudentCalendar.vue'

/**
 * Planning élève sur téléphone (390 px) : le bouton « Annuler ce cours » doit apparaître
 * dans la fiche d'un cours à venir. Les événements du calendrier portent `start`/`end`
 * (pas `start_time`) : la règle d'affichage ne trouvait pas la date et masquait le bouton.
 */
// Cours dans deux jours à 10 h (heure locale) : la vue « Jour » n'affiche que 8 h à 21 h, et un départ
// « maintenant + 48 h » tombait hors de la grille quand la suite tournait le soir (CI du 09/12 à 22:30).
const inHours = (h: number) => {
  const d = new Date()
  d.setDate(d.getDate() + 2)
  d.setHours(10, 0, 0, 0)
  return new Date(d.getTime() + (h - 48) * 3600 * 1000).toISOString()
}

describe('StudentCalendar — annulation depuis le planning (mobile)', () => {
  beforeEach(() => {
    Object.defineProperty(window, 'innerWidth', { configurable: true, value: 390 })
    ;(globalThis as any).useStudentScopeStore = () => ({ apiScopeParam: 'all' })
  })

  it('affiche « Annuler ce cours » pour un cours à venir et ouvre la fenêtre d’annulation', async () => {
    const start = inHours(48)
    const booking = {
      id: 42,
      status: 'confirmed',
      start_time: start,
      end_time: inHours(49),
      student_id: 300,
      household_student_ids: [125],
      household_students: [{ id: 125, name: 'Enfant' }],
      course_type: { id: 1, name: 'Cours' },
      participants: [],
      is_on_closure_day: false,
    }
    const get = vi.fn((url: string) => {
      if (url === '/student/bookings') return Promise.resolve({ data: { success: true, data: [booking] } })
      return Promise.resolve({ data: { success: true, data: [] } })
    })
    ;(globalThis as any).useNuxtApp = () => ({ $api: { get, put: vi.fn(), post: vi.fn() } })

    const w = mount(StudentCalendar, {
      props: { studentId: 125 },
      global: { stubs: { CancelLessonModal: { name: 'CancelLessonModal', props: ['lesson'], template: '<div data-testid="cancel-modal" />' } } },
    })
    await flushPromises()

    // Passer en vue « Jour » sur la date du cours (vue la plus utilisée sur téléphone)
    const dayButton = w.findAll('button').find((b) => b.text() === 'Jour')!
    await dayButton.trigger('click')
    await flushPromises()
    const vm = w.vm as any
    vm.$.setupState.currentDate = new Date(start)
    await flushPromises()

    const card = w.findAll('.calendar-day [class*="cursor-pointer"]')
    expect(card.length).toBeGreaterThan(0)
    await card[0].trigger('click')

    const cancelButton = w.find('[data-testid="calendar-cancel-lesson"]')
    expect(cancelButton.exists()).toBe(true)
    await cancelButton.trigger('click')

    const modal = w.findComponent({ name: 'CancelLessonModal' })
    expect(modal.exists()).toBe(true)
    expect(modal.props('lesson')).toMatchObject({ id: 42, start_time: start, student_id: 125 })
  })
})
