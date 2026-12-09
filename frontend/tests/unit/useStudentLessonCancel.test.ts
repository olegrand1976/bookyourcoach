import { describe, expect, it } from 'vitest'
import { cancellationErrorMessage, canStudentCancelLesson, isLateCancellation, resolveCancellingStudentId, resolveDeadlineHours } from '~/composables/useStudentLessonCancel'

const now = new Date('2026-12-02T10:00:00+01:00')
const lesson = (over: Record<string, unknown> = {}) => ({
  type: 'lesson',
  status: 'confirmed',
  start_time: '2026-12-05T10:40:00+01:00',
  is_on_closure_day: false,
  ...over,
})

describe('canStudentCancelLesson — bouton « Annuler ce cours » du planning', () => {
  it('propose l’annulation d’un cours à venir confirmé ou en attente', () => {
    expect(canStudentCancelLesson(lesson(), now)).toBe(true)
    expect(canStudentCancelLesson(lesson({ status: 'pending' }), now)).toBe(true)
  })

  it('la propose pour un événement du planning, dont la date s’appelle `start` (bouton absent depuis le 02/12)', () => {
    expect(canStudentCancelLesson({ type: 'lesson', status: 'confirmed', start: '2026-12-05T10:40:00+01:00' }, now)).toBe(true)
  })

  it('ne la propose pas pour un cours annulé, terminé, passé ou un jour de fermeture', () => {
    expect(canStudentCancelLesson(lesson({ status: 'cancelled' }), now)).toBe(false)
    expect(canStudentCancelLesson(lesson({ status: 'completed' }), now)).toBe(false)
    expect(canStudentCancelLesson(lesson({ start_time: '2026-12-01T10:40:00+01:00' }), now)).toBe(false)
    expect(canStudentCancelLesson(lesson({ is_on_closure_day: true }), now)).toBe(false)
    expect(canStudentCancelLesson(lesson({ start_time: null }), now)).toBe(false)
    expect(canStudentCancelLesson(lesson({ type: 'event' }), now)).toBe(false)
    expect(canStudentCancelLesson(null, now)).toBe(false)
  })
})

describe('resolveCancellingStudentId — élève du foyer envoyé à l’API', () => {
  it('garde l’élève principal s’il est dans le foyer', () => {
    expect(resolveCancellingStudentId({ student_id: 124, household_student_ids: [124, 125] })).toBe(124)
  })

  it('prend l’enfant du foyer quand l’élève principal est hors foyer (cours collectif)', () => {
    expect(resolveCancellingStudentId({ student_id: 300, household_student_ids: [125] })).toBe(125)
  })

  it('retombe sur l’élève principal sans contexte foyer', () => {
    expect(resolveCancellingStudentId({ student_id: 124 })).toBe(124)
    expect(resolveCancellingStudentId({ student_id: null, household_student_ids: [] })).toBeNull()
  })
})

describe('resolveDeadlineHours / isLateCancellation — délai du club, pas 8 h supposé', () => {
  it('prend le délai renvoyé par le serveur, 8 h seulement à défaut', () => {
    expect(resolveDeadlineHours({ cancellation_deadline_hours: 24 })).toBe(24)
    expect(resolveDeadlineHours({ cancellation_deadline_hours: null })).toBe(8)
    expect(resolveDeadlineHours(null)).toBe(8)
  })

  it('10 h avant un cours est tardif avec un délai de 24 h, pas avec 8 h', () => {
    expect(isLateCancellation(10, 24)).toBe(true)
    expect(isLateCancellation(10, 8)).toBe(false)
  })
})

describe('cancellationErrorMessage — jamais d’erreur muette ni technique', () => {
  it('garde le message rédigé par le serveur (délai, cours passé…)', () => {
    const err = { response: { status: 400, data: { message: 'Impossible d\'annuler un cours qui a déjà commencé.' } } }
    expect(cancellationErrorMessage(err)).toBe('Impossible d\'annuler un cours qui a déjà commencé.')
  })

  it('traduit les messages techniques et les statuts', () => {
    expect(cancellationErrorMessage({ response: { status: 404, data: { message: 'No query results for model [App\\Models\\Lesson] 1' } } }))
      .toContain('ne figure plus parmi vos cours')
    expect(cancellationErrorMessage({ response: { status: 422, data: { message: 'The cancellation reason field is required.', errors: { cancellation_reason: ['The cancellation reason field is required.'] } } } }))
      .not.toContain('The cancellation')
    expect(cancellationErrorMessage({ response: { status: 401, data: {} } })).toContain('session a expiré')
    expect(cancellationErrorMessage({ response: { status: 419, data: { message: 'CSRF token mismatch.' } } })).toContain('session a expiré')
    expect(cancellationErrorMessage({ response: { status: 500, data: { message: 'Server Error' } } })).toContain('erreur du serveur')
    expect(cancellationErrorMessage(new Error('Network Error'))).toContain('connexion internet')
  })
})
