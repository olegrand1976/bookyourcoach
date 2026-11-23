/**
 * Dates d'abonnement (AAAA-MM-JJ) sans passer par l'UTC : `toISOString()` sur une date locale
 * recule d'un jour en Belgique (minuit local = 22h/23h UTC la veille).
 */

const pad = (n: number): string => String(n).padStart(2, '0')

/** Date locale du jour (ou de `date`) au format AAAA-MM-JJ. */
export function localDateString(date: Date = new Date()): string {
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

/**
 * Date de l'API (minuit local sérialisé en UTC, ex. 2026-09-08T22:00:00Z pour le 09/09) → AAAA-MM-JJ local.
 * Un simple split('T') recule d'un jour à chaque enregistrement.
 */
export function toLocalDateInput(value: string | null | undefined): string {
  if (!value) return ''
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return value
  const d = new Date(value)
  if (isNaN(d.getTime())) return String(value).split('T')[0]
  return localDateString(d)
}

/**
 * AAAA-MM-JJ + N mois, calcul sur le calendrier (indépendant du fuseau et de l'heure d'été).
 * Dépassement de fin de mois comme Carbon::addMonths côté API : 31/10 + 4 mois = 03/03.
 */
export function addMonthsToDate(ymd: string, months: number): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(ymd || '')
  if (!m) return ''
  const d = new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1 + Number(months), Number(m[3])))
  return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`
}

/**
 * Date de fin à proposer quand la date de début change dans la fenêtre de modification.
 * null = ne rien toucher : chargement du formulaire (pas de date précédente), sans quoi une date
 * de fin prolongée à la main serait écrasée à chaque ouverture.
 */
export function expiresAtAfterStartChange(
  newStart: string | null | undefined,
  oldStart: string | null | undefined,
  validityMonths: number | null | undefined,
): string | null {
  if (!newStart || !oldStart || newStart === oldStart || !validityMonths) return null
  return addMonthsToDate(newStart, validityMonths) || null
}
