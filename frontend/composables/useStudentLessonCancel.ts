/**
 * Règles côté élève/parent pour proposer l'annulation d'un cours (planning, tableau de bord).
 * Le serveur reste juge (StudentDashboardController::cancelBooking) ; ici on n'affiche le bouton
 * que lorsque l'annulation a une chance d'aboutir.
 */

type CancellableLesson = {
  status?: string | null
  start_time?: string | null
  is_on_closure_day?: boolean | null
  type?: string | null
}

export function canStudentCancelLesson(lesson: CancellableLesson | null | undefined, now: Date = new Date()): boolean {
  if (!lesson || !lesson.start_time) return false
  if (lesson.type && lesson.type !== 'lesson') return false
  if (!['confirmed', 'pending'].includes(String(lesson.status))) return false
  if (lesson.is_on_closure_day) return false
  const start = new Date(lesson.start_time)
  return !Number.isNaN(start.getTime()) && start > now
}

type HouseholdLesson = {
  student_id?: number | null
  household_student_ids?: number[] | null
}

/**
 * Élève du foyer au nom duquel annuler (envoyé en active_student_id).
 * Le cours peut avoir pour élève principal quelqu'un hors du foyer (cours collectif) :
 * on prend alors l'enfant du foyer réellement concerné.
 */
export function resolveCancellingStudentId(lesson: HouseholdLesson | null | undefined): number | null {
  if (!lesson) return null
  const household = (lesson.household_student_ids || []).map(Number).filter(Boolean)
  const main = lesson.student_id ? Number(lesson.student_id) : null
  if (household.length === 0) return main
  if (main !== null && household.includes(main)) return main
  return household[0]
}
