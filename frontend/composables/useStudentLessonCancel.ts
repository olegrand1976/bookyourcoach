/**
 * Règles côté élève/parent pour proposer l'annulation d'un cours (planning, tableau de bord).
 * Le serveur reste juge (Api\Student\DashboardController::cancelBooking, délai via cancellation-policy) ; ici on n'affiche le bouton
 * que lorsque l'annulation a une chance d'aboutir.
 */

type CancellableLesson = {
  status?: string | null
  start_time?: string | null
  /** Événement du planning (StudentCalendar) : la date de début y s'appelle `start`. */
  start?: string | null
  is_on_closure_day?: boolean | null
  type?: string | null
}

export function canStudentCancelLesson(lesson: CancellableLesson | null | undefined, now: Date = new Date()): boolean {
  const startTime = lesson?.start_time ?? lesson?.start
  if (!lesson || !startTime) return false
  if (lesson.type && lesson.type !== 'lesson') return false
  if (!['confirmed', 'pending'].includes(String(lesson.status))) return false
  if (lesson.is_on_closure_day) return false
  const start = new Date(startTime)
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

/** Délai par défaut côté serveur quand ni l'abonnement ni le club n'en fixent un. */
export const DEFAULT_CANCELLATION_DEADLINE_HOURS = 8

/**
 * Délai d'annulation à appliquer : celui renvoyé par le serveur (abonnement, sinon club),
 * jamais un 8 h supposé — sinon l'écran n'envoie pas la raison que le serveur exige.
 */
export function resolveDeadlineHours(policy: { cancellation_deadline_hours?: number | null } | null | undefined): number {
  const raw = policy?.cancellation_deadline_hours
  const h = raw === null || raw === undefined ? NaN : Number(raw)
  return Number.isFinite(h) && h > 0 ? h : DEFAULT_CANCELLATION_DEADLINE_HOURS
}

export function isLateCancellation(hoursUntilStart: number, deadlineHours: number): boolean {
  return hoursUntilStart < deadlineHours
}

type ApiError = {
  response?: {
    status?: number
    data?: {
      message?: string
      errors?: Record<string, string[] | undefined>
    }
  }
}

/**
 * Message à montrer à l'élève quand l'annulation échoue : celui du serveur s'il est rédigé pour lui
 * (délai, cours passé, déjà annulé…), sinon une explication selon le statut — jamais une erreur muette.
 */
export function cancellationErrorMessage(err: unknown): string {
  const response = (err as ApiError)?.response
  if (!response) {
    return 'Connexion impossible avec le serveur. Vérifiez votre connexion internet puis réessayez.'
  }
  const status = response.status ?? 0
  const data = response.data || {}
  const serverMessage = typeof data.message === 'string' ? data.message.trim() : ''
  const isTechnical = (msg: string) =>
    /^(No query results|The .+ field|Server Error|Unauthenticated|Unauthorized|CSRF|This action)/i.test(msg)
  const firstFieldError = Object.values(data.errors || {})
    .find((v) => Array.isArray(v) && v.length > 0)?.[0]

  if (status === 401 || status === 419) {
    return 'Votre session a expiré. Reconnectez-vous puis réessayez l\'annulation.'
  }
  if (status === 403) {
    return 'Ce compte n\'a pas accès à l\'annulation de ce cours. Contactez le club.'
  }
  if (status >= 500) {
    return 'L\'annulation n\'a pas pu être enregistrée (erreur du serveur). Réessayez dans un instant ou contactez le club.'
  }
  if (serverMessage && !isTechnical(serverMessage)) {
    return serverMessage
  }
  if (firstFieldError && !isTechnical(firstFieldError)) {
    return firstFieldError
  }
  if (status === 404) {
    return 'Ce cours ne figure plus parmi vos cours (il a peut-être été déplacé ou supprimé par le club). Rechargez la page.'
  }
  return 'L\'annulation a été refusée. Vérifiez les informations saisies ou contactez le club.'
}
