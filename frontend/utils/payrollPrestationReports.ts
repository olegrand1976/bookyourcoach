// Rapports de prestations à contrôler (écran « Paie » du club, espace enseignant).
import { formatPayrollDateTime, formatYmdFr } from '@/utils/payrollPeriod'

export type PrestationVersion = 'provisional' | 'validated'

export interface PrestationReportSend {
  id: number
  teacher_id: number
  year: number
  month: number
  version: PrestationVersion
  status: 'pending' | 'sent' | 'failed'
  recipient_email: string
  deadline: string | null
  total_a_payer: number | null
  file_name: string | null
  error_message: string | null
  sent_by_name: string | null
  created_at: string | null
  sent_at: string | null
}

export interface PrestationTeacherRow {
  teacher_id: number
  name: string
  total_a_payer: number
  email: string | null
  email_valid: boolean
  sends_count: number
  last_send: PrestationReportSend | null
  last_sent: PrestationReportSend | null
}

/** Nombre d'enseignants traités par requête d'envoi (évite un délai trop long quand la file est synchrone). */
export const PRESTATION_SEND_BATCH = 3

export function prestationVersionLabel(version: PrestationVersion | null | undefined): string {
  return version === 'validated' ? 'mois validé' : 'provisoire'
}

/** « Envoyé le 05/12/2026 à 14:03 (provisoire) », « Échec … », « Envoi en cours… », « Jamais envoyé ». */
export function prestationSendStatus(row: Pick<PrestationTeacherRow, 'last_send' | 'last_sent'>): {
  label: string
  tone: 'ok' | 'error' | 'pending' | 'none'
} {
  const last = row.last_send
  if (!last) return { label: 'Jamais envoyé', tone: 'none' }
  if (last.status === 'pending') return { label: 'Envoi en cours…', tone: 'pending' }
  if (last.status === 'failed') {
    const previous = row.last_sent
      ? ` (dernier envoi réussi le ${formatPayrollDateTime(row.last_sent.sent_at)})`
      : ''
    return { label: `Échec de l'envoi${previous}`, tone: 'error' }
  }
  return {
    label: `Envoyé le ${formatPayrollDateTime(last.sent_at)} (${prestationVersionLabel(last.version)})`,
    tone: 'ok',
  }
}

/** Destinataires d'un envoi : sélection (ou tous), séparés entre adresse valide et sans adresse valide. */
export function splitPrestationRecipients(
  rows: PrestationTeacherRow[],
  selectedIds: number[]
): { recipients: PrestationTeacherRow[]; withoutEmail: PrestationTeacherRow[] } {
  const chosen = selectedIds.length ? rows.filter((r) => selectedIds.includes(r.teacher_id)) : rows
  return {
    recipients: chosen.filter((r) => r.email_valid),
    withoutEmail: chosen.filter((r) => !r.email_valid),
  }
}

export function chunkIds(ids: number[], size: number = PRESTATION_SEND_BATCH): number[][] {
  const chunks: number[][] = []
  for (let i = 0; i < ids.length; i += size) chunks.push(ids.slice(i, i + size))
  return chunks
}

/** Même nom que le serveur : prestations_2026-11_prenom-nom.xlsx. */
export function prestationFileName(year: number, month: number, name: string): string {
  const slug = (name || '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
  return `prestations_${year}-${String(month).padStart(2, '0')}_${slug || 'enseignant'}.xlsx`
}

export function prestationDeadlineLabel(deadline: string | null | undefined): string {
  return deadline ? `à contrôler avant le ${formatYmdFr(deadline)}` : ''
}

/** Déclenche le téléchargement d'un blob (réponse $api en responseType « blob »). */
export function saveBlob(data: unknown, fileName: string, mime: string): void {
  const blob = data instanceof Blob ? data : new Blob([data as BlobPart], { type: mime })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = fileName
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
  URL.revokeObjectURL(url)
}

/** Message d'erreur d'une réponse en blob (JSON du serveur) ou classique. */
export async function blobErrorMessage(err: any, fallback: string): Promise<string> {
  const data = err?.response?.data
  if (data instanceof Blob) {
    try {
      const parsed = JSON.parse(await data.text())
      if (parsed?.message) return parsed.message
    } catch (_) {
      // corps illisible : message par défaut
    }
  }
  return data?.message || err?.message || fallback
}
