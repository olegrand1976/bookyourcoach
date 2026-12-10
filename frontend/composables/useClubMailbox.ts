/**
 * Boîte e-mail commune du club (messagerie miroir, lots 1 à 4 et notifications).
 * Fonctions pures partagées par les écrans « Boîte e-mail » et « Réglages de la boîte »,
 * et compteurs partagés de la pastille (menu, tableau de bord).
 * Voir docs/SPEC_MESSAGERIE_MIROIR.md.
 */
import { ref } from 'vue'

export type MailAddress = { email: string; name?: string | null }

export type ClubMailbox = {
  id: number
  email_address: string
  imap_host: string
  imap_port: number
  username: string
  status: 'never_synced' | 'connected' | 'error'
  status_label: string
  last_error: string | null
  last_synced_at: string | null
  connected_at: string | null
  messages_count?: number
  unread_count?: number
  can_send?: boolean
  smtp_host?: string | null
  signature_html?: string | null
  folders?: { sent: string | null; trash: string | null; archive: string | null }
}

export type MailStatus = 'todo' | 'in_progress' | 'done'

export const MAIL_STATUS_OPTIONS: { value: MailStatus; label: string }[] = [
  { value: 'todo', label: 'À traiter' },
  { value: 'in_progress', label: 'En cours' },
  { value: 'done', label: 'Traité' },
]

export type MailboxCounters = {
  total: number
  unread: number
  todo: number
  in_progress: number
  done: number
  open: number
  assigned_to_me: number
  linked: number
}

export type MailSentEntry = {
  id: number
  kind: 'new' | 'reply' | 'reply_all' | 'forward'
  kind_label: string
  subject: string | null
  to: MailAddress[]
  cc: MailAddress[]
  attachments_count: number
  copied_to_sent: boolean
  sent_at: string | null
  sent_by: { id: number; name: string } | null
}

export type ComposeKind = 'new' | 'reply' | 'reply_all' | 'forward'

export type MailboxNotificationSettings = {
  in_app: boolean
  email_frequency: 'never' | 'immediate' | 'daily'
}

export type MailboxDefaults = {
  imap_host: string
  imap_port: number
  allowed_hosts: string[]
  initial_days: number
  retention_days: number
}

export type MailSummary = {
  id: number
  from: MailAddress | null
  subject: string | null
  snippet: string | null
  received_at: string | null
  read: boolean
  has_attachments: boolean
  status?: MailStatus
  status_label?: string
  assigned_user?: { id: number; name: string } | null
  has_note?: boolean
  student?: { id: number; name: string } | null
  lesson?: { id: number; start_time: string | null; label?: string } | null
  answered?: boolean
}

export type MailAttachment = { index: number; name: string; type: string; size: number | null }

export type MailDetail = MailSummary & {
  to: MailAddress[]
  cc: MailAddress[]
  html: string | null
  text: string | null
  has_remote_images: boolean
  body_truncated: boolean
  attachments: MailAttachment[]
  reply_to?: MailAddress[]
  note?: string | null
  sent?: MailSentEntry[]
  suggested_students?: { id: number; name: string }[]
}

export type MailboxConfirmation =
  | { method: 'password'; password: string }
  | { method: 'totp'; code: string }

export function mailboxConfirmationFields(confirmation: MailboxConfirmation) {
  return confirmation.method === 'password'
    ? { confirmation_method: 'password' as const, password: confirmation.password }
    : { confirmation_method: 'totp' as const, code: confirmation.code.replace(/\s+/g, '') }
}

export function isMailboxConfirmationComplete(confirmation: MailboxConfirmation): boolean {
  return confirmation.method === 'password'
    ? confirmation.password.length > 0
    : /^\d{6}$/.test(confirmation.code.replace(/\s+/g, ''))
}

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
}

/**
 * Document affiché dans le cadre isolé (iframe sandbox sans allow-scripts).
 * Le HTML est déjà assaini par le serveur ; la règle de sécurité du document ajoute
 * une seconde barrière : aucun script, aucune requête, et images distantes bloquées
 * (pixels de suivi) tant que l'utilisateur ne choisit pas « Afficher les images ».
 * Un e-mail sans HTML est affiché en texte brut échappé.
 */
export function buildMailSrcdoc(mail: Pick<MailDetail, 'html' | 'text'>, showRemoteImages: boolean): string {
  const img = showRemoteImages ? 'img-src https: data:;' : 'img-src data:;'
  const body = mail.html
    ?? `<pre style="white-space:pre-wrap;font-family:inherit;margin:0">${escapeHtml(mail.text ?? '')}</pre>`

  return '<!doctype html><html><head><meta charset="utf-8">'
    + `<meta http-equiv="Content-Security-Policy" content="default-src 'none'; ${img} style-src 'unsafe-inline'; font-src data:">`
    + '<base target="_blank">'
    + '<style>body{font-family:system-ui,sans-serif;font-size:14px;margin:12px;word-wrap:break-word;color:#111}img{max-width:100%;height:auto}</style>'
    + `</head><body>${body}</body></html>`
}

export function mailAddressLabel(address: MailAddress | null | undefined): string {
  if (!address) return '(sans expéditeur)'
  return address.name ? `${address.name} <${address.email}>` : address.email
}

export function mailSenderName(address: MailAddress | null | undefined): string {
  if (!address) return '(sans expéditeur)'
  return address.name || address.email
}

export function mailAddressList(addresses: MailAddress[] | null | undefined): string {
  return (addresses ?? []).map(mailAddressLabel).join(', ')
}

export function formatMailSize(bytes: number | null | undefined): string {
  if (bytes == null) return ''
  if (bytes >= 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} Mo`
  return `${Math.max(1, Math.round(bytes / 1024))} Ko`
}

/** Heure si l'e-mail est du jour, sinon date courte (heure de Bruxelles). */
export function shortMailDate(iso: string | null | undefined, now: Date = new Date()): string {
  if (!iso) return ''
  const date = new Date(iso)
  const day = (d: Date) => d.toLocaleDateString('fr-BE', { timeZone: 'Europe/Brussels' })
  return day(date) === day(now)
    ? date.toLocaleTimeString('fr-BE', { timeZone: 'Europe/Brussels', hour: '2-digit', minute: '2-digit' })
    : date.toLocaleDateString('fr-BE', { timeZone: 'Europe/Brussels', day: '2-digit', month: '2-digit', year: '2-digit' })
}

export function longMailDate(iso: string | null | undefined): string {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('fr-BE', {
    timeZone: 'Europe/Brussels', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
  })
}

export function mailboxErrorMessage(error: any, fallback: string): string {
  const data = error?.response?.data
  const firstValidation = data?.errors ? Object.values(data.errors).flat()[0] : null
  return (typeof firstValidation === 'string' && firstValidation) || data?.message || fallback
}

export function mailStatusLabel(status: MailStatus | string | null | undefined): string {
  return MAIL_STATUS_OPTIONS.find(o => o.value === status)?.label ?? 'À traiter'
}

/** Liste d'adresses saisie (virgules, points-virgules, espaces ou retours) → adresses uniques. */
export function parseRecipients(value: string): string[] {
  const seen = new Set<string>()
  const out: string[] = []
  for (const raw of value.split(/[,;\s]+/)) {
    const email = raw.trim().replace(/^<|>$/g, '')
    if (!email) continue
    const key = email.toLowerCase()
    if (seen.has(key)) continue
    seen.add(key)
    out.push(email)
  }
  return out
}

export function invalidRecipients(emails: string[]): string[] {
  return emails.filter(e => !/^[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+$/.test(e))
}

export function recipientsToText(addresses: MailAddress[] | null | undefined): string {
  return (addresses ?? []).map(a => a.email).join(', ')
}

/** Libellé court de la pastille : non lus d'abord, sinon à traiter. */
export function mailboxBadgeText(counters: Pick<MailboxCounters, 'unread' | 'open'> | null | undefined): string {
  if (!counters) return ''
  const n = counters.unread > 0 ? counters.unread : counters.open
  if (n <= 0) return ''
  return n > 99 ? '99+' : String(n)
}

export function mailboxBadgeTitle(counters: Pick<MailboxCounters, 'unread' | 'open' | 'assigned_to_me'> | null | undefined): string {
  if (!counters) return ''
  const parts = [`${counters.unread} non lu${counters.unread > 1 ? 's' : ''}`, `${counters.open} à traiter`]
  if (counters.assigned_to_me) parts.push(`${counters.assigned_to_me} pour vous`)
  return parts.join(' · ')
}

// ---------------------------------------------------------------------------------------
// Pastille partagée (menu « Boîte e-mail », tableau de bord) : un seul relevé léger par
// minute pour toute l'application, arrêté si le compte n'a pas accès à la boîte (403) ou
// après des erreurs répétées. Les écrans qui changent l'état appellent refreshMailboxCounters().
// ---------------------------------------------------------------------------------------

export const MAILBOX_COUNTERS_INTERVAL_MS = 60_000

const sharedCounters = ref<MailboxCounters | null>(null)
const sharedConnected = ref(false)
let pollTimer: ReturnType<typeof setInterval> | null = null
let subscribers = 0
let failures = 0
let forbidden = false

export async function refreshMailboxCounters(): Promise<void> {
  if (forbidden) return
  try {
    const res = await useNuxtApp().$api.get('/club/mailbox/counters')
    const data = res?.data?.data ?? {}
    sharedConnected.value = !!data.connected
    sharedCounters.value = data.counters ?? null
    failures = 0
  } catch (e: any) {
    const status = e?.response?.status
    if (status === 403 || status === 401) {
      forbidden = true
      sharedCounters.value = null
      stopPolling()
      return
    }
    failures++
    if (failures >= 3) stopPolling()
  }
}

function stopPolling() {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
}

/** À appeler dans onMounted ; la fonction renvoyée s'appelle dans onUnmounted. */
export function startMailboxCounters(): () => void {
  subscribers++
  if (!pollTimer && !forbidden) {
    failures = 0
    refreshMailboxCounters()
    pollTimer = setInterval(refreshMailboxCounters, MAILBOX_COUNTERS_INTERVAL_MS)
  }
  return () => {
    subscribers = Math.max(0, subscribers - 1)
    if (subscribers === 0) stopPolling()
  }
}

export function useMailboxCounters() {
  return { counters: sharedCounters, connected: sharedConnected, refresh: refreshMailboxCounters }
}

/** Remise à zéro (changement de compte, tests). */
export function resetMailboxCounters(): void {
  stopPolling()
  subscribers = 0
  failures = 0
  forbidden = false
  sharedCounters.value = null
  sharedConnected.value = false
}
