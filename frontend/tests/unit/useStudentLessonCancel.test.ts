import { describe, expect, it } from 'vitest'
import { canStudentCancelLesson, resolveCancellingStudentId } from '~/composables/useStudentLessonCancel'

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
