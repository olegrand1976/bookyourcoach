import { describe, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import CancelLessonModal from '~/components/CancelLessonModal.vue'

const inHours = (h: number) => new Date(Date.now() + h * 3600 * 1000).toISOString()

// Cours collectif : élève principal hors foyer (300), enfant du foyer concerné (125)
const lesson = (over: Record<string, unknown> = {}) => ({
  id: 42,
  status: 'confirmed',
  start_time: inHours(10),
  end_time: inHours(11),
  student_id: 300,
  household_student_ids: [125],
  ...over,
})

function mountWithApi(api: Record<string, unknown>, props = { lesson: lesson() }) {
  ;(globalThis as any).useNuxtApp = () => ({ $api: api })
  return mount(CancelLessonModal, { props })
}

const policy = (over: Record<string, unknown> = {}) => ({
  data: {
    success: true,
    data: {
      lesson_id: 42,
      student_id: 125,
      can_cancel: true,
      refusal_message: null,
      cancellation_deadline_hours: 24,
      is_late: true,
      is_collective_withdrawal: false,
      ...over,
    },
  },
})

describe('CancelLessonModal — délai réel du club et message clair', () => {
  it('applique le délai du club (24 h) : demande la raison 10 h avant et l’envoie pour l’enfant du foyer', async () => {
    const get = vi.fn().mockResolvedValue(policy())
    const put = vi.fn().mockResolvedValue({ data: { success: true, message: 'ok' } })
    const w = mountWithApi({ get, put, post: vi.fn() })
    await flushPromises()

    expect(get).toHaveBeenCalledWith('/student/bookings/42/cancellation-policy', expect.objectContaining({ params: { active_student_id: 125 } }))
    expect(w.text()).toContain('moins de 24 h')
    const select = w.find('select')
    expect(select.exists()).toBe(true)
    await select.setValue('other')
    await w.findAll('button').find((b) => b.text().includes('Confirmer'))!.trigger('click')
    await flushPromises()

    expect(put).toHaveBeenCalledWith('/student/bookings/42/cancel', expect.objectContaining({
      cancellation_reason: 'other',
      active_student_id: 125,
    }))
  })

  it('confirme l’annulation dans la fenêtre, puis recharge la liste à la fermeture', async () => {
    const get = vi.fn().mockResolvedValue(policy({ is_late: false, cancellation_deadline_hours: 8 }))
    const put = vi.fn().mockResolvedValue({ data: { success: true, message: 'Réservation annulée avec succès.' } })
    const w = mountWithApi({ get, put, post: vi.fn() })
    await flushPromises()

    await w.find('[data-testid="cancel-confirm"]').trigger('click')
    await flushPromises()

    expect(w.find('[data-testid="cancel-done"]').text()).toContain('Réservation annulée')
    expect(w.find('[data-testid="cancel-confirm"]').exists()).toBe(false)
    expect(w.emitted('success')).toBeFalsy()

    await w.findAll('button').find((b) => b.text() === 'Fermer')!.trigger('click')
    expect(w.emitted('success')).toBeTruthy()
    expect(w.emitted('close')).toBeTruthy()
  })

  it('ne bloque pas la confirmation pendant la lecture des conditions (réseau lent)', async () => {
    const get = vi.fn(() => new Promise(() => {}))
    const put = vi.fn().mockResolvedValue({ data: { success: true, message: 'ok' } })
    const w = mountWithApi({ get, put, post: vi.fn() }, { lesson: lesson({ start_time: inHours(30) }) })
    await flushPromises()

    const confirm = w.find('[data-testid="cancel-confirm"]')
    expect(confirm.attributes('disabled')).toBeUndefined()
    await confirm.trigger('click')
    await flushPromises()
    expect(put).toHaveBeenCalled()
  })

  it('ne demande pas de raison quand le délai du club est court (4 h) et le cours dans 6 h', async () => {
    const get = vi.fn().mockResolvedValue(policy({ cancellation_deadline_hours: 4, is_late: false }))
    const w = mountWithApi({ get, put: vi.fn(), post: vi.fn() }, { lesson: lesson({ start_time: inHours(6) }) })
    await flushPromises()

    expect(w.find('select').exists()).toBe(false)
    expect(w.text()).toContain('plus de 4 h avant le cours')
  })

  it('bascule sur la raison si le serveur l’exige (conditions indisponibles), avec un message en français', async () => {
    const get = vi.fn().mockRejectedValue({ response: { status: 500, data: {} } })
    const put = vi.fn().mockRejectedValue({
      response: {
        status: 422,
        data: {
          success: false,
          code: 'late_cancellation_reason_required',
          cancellation_deadline_hours: 48,
          message: 'Ce cours commence dans moins de 48 h : indiquez la raison de l\'annulation (médicale ou autre).',
        },
      },
    })
    const w = mountWithApi({ get, put, post: vi.fn() })
    await flushPromises()
    expect(w.find('select').exists()).toBe(false)

    await w.findAll('button').find((b) => b.text().includes('Confirmer'))!.trigger('click')
    await flushPromises()

    expect(w.find('[data-testid="cancel-error"]').text()).toContain('moins de 48 h')
    expect(w.find('select').exists()).toBe(true)
  })

  it('explique un refus (cours commencé) et bloque la confirmation', async () => {
    const get = vi.fn().mockResolvedValue(policy({ can_cancel: false, refusal_message: 'Impossible d\'annuler un cours qui a déjà commencé.' }))
    const w = mountWithApi({ get, put: vi.fn(), post: vi.fn() })
    await flushPromises()

    expect(w.find('[data-testid="cancel-refusal"]').text()).toContain('déjà commencé')
    const confirm = w.findAll('button').find((b) => b.text().includes('Confirmer'))!
    expect(confirm.attributes('disabled')).toBeDefined()
  })

  it('remplace un 404 technique par une explication', async () => {
    const get = vi.fn().mockResolvedValue(policy({ is_late: false, cancellation_deadline_hours: 8 }))
    const put = vi.fn().mockRejectedValue({ response: { status: 404, data: { message: 'No query results for model [App\\Models\\Lesson] 42' } } })
    const w = mountWithApi({ get, put, post: vi.fn() })
    await flushPromises()

    await w.findAll('button').find((b) => b.text().includes('Confirmer'))!.trigger('click')
    await flushPromises()

    const error = w.find('[data-testid="cancel-error"]').text()
    expect(error).toContain('ne figure plus parmi vos cours')
    expect(error).not.toContain('No query results')
  })
})
