/** Mois civil strictement postérieur au mois en cours (côté navigateur). */
export function isPayrollPeriodInFuture(year: number, month: number, now: Date = new Date()): boolean {
  const currentYear = now.getFullYear()
  const currentMonth = now.getMonth() + 1
  return year > currentYear || (year === currentYear && month > currentMonth)
}

export function filterReportsNotInFuture<T extends { year: number; month: number }>(
  items: T[],
  now: Date = new Date(),
): T[] {
  return items.filter((r) => !isPayrollPeriodInFuture(r.year, r.month, now))
}

/** Dernier mois autorisé pour une année (0 si année future). */
export function maxAllowedPayrollMonthForYear(year: number, now: Date = new Date()): number {
  const currentYear = now.getFullYear()
  if (year > currentYear) return 0
  if (year < currentYear) return 12
  return now.getMonth() + 1
}

export type PayrollReportTeacherRow = {
  nom_enseignant?: string
  total_duree_cours_minutes?: number
  total_heures_cours?: number
  total_duree_attente_minutes?: number
}

/** Minutes de cours prestées (VH) pour le tri du détail rapport. */
export function payrollTeacherWorkedMinutes(row: PayrollReportTeacherRow): number {
  const minutes = Number(row.total_duree_cours_minutes ?? 0)
  if (minutes > 0) return minutes
  const hours = Number(row.total_heures_cours ?? 0)
  return Number.isFinite(hours) && hours > 0 ? Math.round(hours * 60) : 0
}

/** Entrées [teacherId, row] triées par heures prestées décroissantes, puis nom. */
export function sortPayrollReportTeachersEntries<T extends PayrollReportTeacherRow>(
  report: Record<string, T>,
): [string, T][] {
  return Object.entries(report).sort(([, a], [, b]) => {
    const diff = payrollTeacherWorkedMinutes(b) - payrollTeacherWorkedMinutes(a)
    if (diff !== 0) return diff
    return String(a.nom_enseignant ?? '').localeCompare(String(b.nom_enseignant ?? ''), 'fr')
  })
}

export function payrollTeacherWaitingMinutes(row: PayrollReportTeacherRow): number {
  const n = Number(row.total_duree_attente_minutes ?? 0)
  return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0
}

/** Temps total presté = VH cours + attente payée. */
export function payrollTeacherTotalPrestedMinutes(row: PayrollReportTeacherRow): number {
  return payrollTeacherWorkedMinutes(row) + payrollTeacherWaitingMinutes(row)
}

/** Part attente / total presté (0–100), ou null si aucun temps presté. */
export function payrollTeacherWaitingSharePercent(row: PayrollReportTeacherRow): number | null {
  const total = payrollTeacherTotalPrestedMinutes(row)
  const waiting = payrollTeacherWaitingMinutes(row)
  if (total <= 0) return waiting > 0 ? 100 : null
  if (waiting <= 0) return 0
  return Math.round((waiting / total) * 1000) / 10
}

export function formatPayrollWaitingSharePercent(row: PayrollReportTeacherRow): string {
  const pct = payrollTeacherWaitingSharePercent(row)
  if (pct === null) return '—'
  return formatPercentValue(pct)
}

function formatPercentValue(pct: number): string {
  return `${pct.toLocaleString('fr-FR', { minimumFractionDigits: 0, maximumFractionDigits: 1 })} %`
}

export function waitingSharePercentFromMinutes(lessonMinutes: number, waitingMinutes: number): number | null {
  const lesson = Math.max(0, Math.floor(lessonMinutes) || 0)
  const waiting = Math.max(0, Math.floor(waitingMinutes) || 0)
  const total = lesson + waiting
  if (total <= 0) return waiting > 0 ? 100 : null
  if (waiting <= 0) return 0
  return Math.round((waiting / total) * 1000) / 10
}

export function formatDayWaitingSharePercent(lessonMinutes: number, waitingMinutes: number): string {
  const pct = waitingSharePercentFromMinutes(lessonMinutes, waitingMinutes)
  if (pct === null) return '—'
  return formatPercentValue(pct)
}

export type UnassignedSubscriptionPayment = {
  subscription_instance_id: number
  formule?: string
  students?: string
  date_paiement?: string | null
  montant?: number
}

/** Nombre d'abonnements du mois comptés dans la paie d'aucun enseignant (statistique du rapport). */
export function unassignedSubscriptionsCount(statistics: { abonnements_sans_enseignant?: number } | null | undefined): number {
  const n = Number(statistics?.abonnements_sans_enseignant ?? 0)
  return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0
}

/** Bandeau d'avertissement du mois, ou null si rien à signaler. */
export function unassignedSubscriptionsWarning(count: number): string | null {
  if (!Number.isFinite(count) || count <= 0) return null
  return count === 1
    ? "1 abonnement n'est compté dans la paie d'aucun enseignant : attribuez-lui un enseignant."
    : `${count} abonnements ne sont comptés dans la paie d'aucun enseignant : attribuez-leur un enseignant.`
}

/** Lien vers la fiche de l'abonnement dans l'écran Abonnements du club. */
export function unassignedSubscriptionLink(row: Pick<UnassignedSubscriptionPayment, 'subscription_instance_id'>): string {
  return `/club/subscriptions?instance=${encodeURIComponent(String(row.subscription_instance_id))}`
}

/** « 2025-11-03 » → « 03/11/2025 » (sans conversion de fuseau). */
export function formatYmdFr(ymd: string | null | undefined): string {
  if (!ymd) return '—'
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(ymd)
  return m ? `${m[3]}/${m[2]}/${m[1]}` : String(ymd)
}

// ---------------------------------------------------------------------------
// Mois validé (Q378 = b) : instantané figé à la validation, relu tel quel.
// ---------------------------------------------------------------------------

/** Seul un mois terminé est validable : le mois en cours est provisoire, les mois futurs refusés. */
export function isPayrollPeriodValidatable(year: number, month: number, now: Date = new Date()): boolean {
  if (isPayrollPeriodInFuture(year, month, now)) return false
  return !(year === now.getFullYear() && month === now.getMonth() + 1)
}

export type PayrollValidation = {
  id: number
  year: number
  month: number
  status: 'validated' | 'revoked'
  calculation_version?: string
  total_a_payer?: number
  validated_at?: string | null
  validated_by_name?: string | null
  revoked_at?: string | null
  revoked_by_name?: string | null
  revocation_reason?: string | null
}

/** « 2026-12-05T14:03:00+01:00 » → « 05/12/2026 à 14:03 » (heure de Bruxelles). */
export function formatPayrollDateTime(iso: string | null | undefined): string {
  if (!iso) return '—'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return String(iso)
  const day = new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    timeZone: 'Europe/Brussels',
  }).format(date)
  const time = new Intl.DateTimeFormat('fr-FR', {
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Europe/Brussels',
  }).format(date)
  return `${day} à ${time}`
}

/** Badge du mois validé : « Validé le 05/12/2026 à 14:03 par Prénom Nom », ou null. */
export function payrollValidationBadge(validation: PayrollValidation | null | undefined): string | null {
  if (!validation || validation.status !== 'validated') return null
  const who = validation.validated_by_name ? ` par ${validation.validated_by_name}` : ''
  return `Validé le ${formatPayrollDateTime(validation.validated_at)}${who}`
}

/** Ligne d'historique d'une validation retirée. */
export function payrollRevocationLine(validation: PayrollValidation): string {
  const who = validation.revoked_by_name ? ` par ${validation.revoked_by_name}` : ''
  const total = formatEuro(Number(validation.total_a_payer ?? 0))
  return `Validation du ${formatPayrollDateTime(validation.validated_at)} (total ${total}) retirée le ${formatPayrollDateTime(validation.revoked_at)}${who} : ${validation.revocation_reason ?? '—'}`
}

export type PayrollConfirmation =
  | { method: 'password'; password: string }
  | { method: 'totp'; code: string }

/** Corps de la requête de validation / dévalidation (confirmation forte, motif pour dévalider). */
export function buildPayrollConfirmationPayload(confirmation: PayrollConfirmation, reason?: string) {
  const fields = confirmation.method === 'password'
    ? { confirmation_method: 'password' as const, password: confirmation.password }
    : { confirmation_method: 'totp' as const, code: confirmation.code.replace(/\s+/g, '') }
  return reason === undefined ? fields : { ...fields, reason: reason.trim() }
}

export function formatEuro(amount: number): string {
  return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR', minimumFractionDigits: 2 }).format(amount)
}

/** Écart signé : « +20,00 € », « −5,50 € », « 0,00 € ». */
export function formatSignedEuro(amount: number): string {
  const n = Math.round((Number(amount) || 0) * 100) / 100
  if (n === 0) return formatEuro(0)
  return `${n > 0 ? '+' : '−'}${formatEuro(Math.abs(n))}`
}

export type PayrollComparison = {
  total_valide: number
  total_actuel: number
  ecart_total: number
  has_differences: boolean
  calculation_version_validee?: string
  calculation_version_actuelle?: string
}

/** Phrase de synthèse de la comparaison instantané / calcul du jour. */
export function payrollComparisonSummary(comparison: PayrollComparison): string {
  if (!comparison.has_differences) {
    return 'Aucun écart : le calcul du jour donne les mêmes montants que le mois validé.'
  }
  const ecart = Math.round((Number(comparison.ecart_total) || 0) * 100) / 100
  const totals = `${formatEuro(comparison.total_actuel)} au lieu de ${formatEuro(comparison.total_valide)}`
  if (ecart === 0) {
    return `Le total est inchangé (${formatEuro(comparison.total_valide)}), mais la répartition entre enseignants ou les heures diffèrent.`
  }
  return ecart > 0
    ? `Le calcul du jour paierait ${formatEuro(ecart)} de plus (${totals}). Le mois validé n'est pas modifié.`
    : `Le calcul du jour paierait ${formatEuro(-ecart)} de moins (${totals}). Le mois validé n'est pas modifié.`
}
