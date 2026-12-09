/**
 * Boîte e-mail commune du club (messagerie miroir, lot 1 : lecture).
 * Fonctions pures partagées par les écrans « Boîte e-mail » et « Réglages de la boîte ».
 * Voir docs/SPEC_MESSAGERIE_MIROIR.md.
 */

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
