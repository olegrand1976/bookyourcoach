import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import PrestationReportsPanel from '../../components/payroll/PrestationReportsPanel.vue'
import PrestationReportsReceived from '../../components/teacher/PrestationReportsReceived.vue'
import {
  chunkIds,
  prestationFileName,
  prestationSendStatus,
  splitPrestationRecipients,
  type PrestationTeacherRow,
} from '../../utils/payrollPrestationReports'

/**
 * Rapports de prestations à contrôler : écran « Paie » du club (téléchargement, envoi avec
 * confirmation) et espace enseignant (rapports reçus). Données fictives.
 */
const sent = {
  id: 11,
  teacher_id: 7,
  year: 2026,
  month: 11,
  version: 'validated' as const,
  status: 'sent' as const,
  recipient_email: 'ens.un@example.test',
  deadline: '2026-12-20',
  total_a_payer: 30,
  file_name: 'prestations_2026-11_ens-un.xlsx',
  error_message: null,
  sent_by_name: 'Gérant Fictif',
  created_at: '2026-12-05T13:03:00+00:00',
  sent_at: '2026-12-05T13:03:00+00:00',
}

const rows: PrestationTeacherRow[] = [
  { teacher_id: 7, name: 'Ens Un', total_a_payer: 30, email: 'ens.un@example.test', email_valid: true, sends_count: 1, last_send: sent, last_sent: sent },
  { teacher_id: 8, name: 'Ens Deux', total_a_payer: 45, email: 'ens.deux@example.test', email_valid: true, sends_count: 0, last_send: null, last_sent: null },
  { teacher_id: 9, name: 'Ens Sans Adresse', total_a_payer: 15, email: null, email_valid: false, sends_count: 0, last_send: null, last_sent: null },
]

describe('payrollPrestationReports (utilitaires)', () => {
  it('libellé d’envoi : jamais, envoyé, échec, en cours', () => {
    expect(prestationSendStatus({ last_send: null, last_sent: null }).label).toBe('Jamais envoyé')
    expect(prestationSendStatus({ last_send: sent, last_sent: sent }).label).toBe('Envoyé le 05/12/2026 à 14:03 (mois validé)')
    const failed = { ...sent, id: 12, status: 'failed' as const }
    expect(prestationSendStatus({ last_send: failed, last_sent: sent })).toEqual({
      label: "Échec de l'envoi (dernier envoi réussi le 05/12/2026 à 14:03)",
      tone: 'error',
    })
    expect(prestationSendStatus({ last_send: { ...sent, status: 'pending' }, last_sent: null }).tone).toBe('pending')
  })

  it('destinataires : sélection ou tous, sans adresse valide à part', () => {
    const all = splitPrestationRecipients(rows, [])
    expect(all.recipients.map((r) => r.teacher_id)).toEqual([7, 8])
    expect(all.withoutEmail.map((r) => r.teacher_id)).toEqual([9])
    const some = splitPrestationRecipients(rows, [8, 9])
    expect(some.recipients.map((r) => r.teacher_id)).toEqual([8])
    expect(some.withoutEmail.map((r) => r.teacher_id)).toEqual([9])
  })

  it('lots d’envoi et nom de fichier identique au serveur', () => {
    expect(chunkIds([1, 2, 3, 4, 5, 6, 7], 3)).toEqual([[1, 2, 3], [4, 5, 6], [7]])
    expect(prestationFileName(2026, 3, 'Élodie Dupont-Fictif')).toBe('prestations_2026-03_elodie-dupont-fictif.xlsx')
  })
})

describe('Écran « Paie » : rapports de prestations à contrôler', () => {
  const apiGet = vi.fn()
  const apiPost = vi.fn()

  beforeEach(() => {
    global.useNuxtApp = vi.fn(() => ({ $api: { get: apiGet, post: apiPost } }))
    apiGet.mockReset()
    apiPost.mockReset()
    apiGet.mockImplementation((url: string) => {
      if (url.endsWith('/xlsx') || url.endsWith('/zip')) return Promise.resolve({ data: new Blob(['x']) })
      return Promise.resolve({
        data: { success: true, data: { version: 'provisional', is_current_month: true, teachers: rows } },
      })
    })
    URL.createObjectURL = vi.fn(() => 'blob:fictif')
    URL.revokeObjectURL = vi.fn()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  const mountPanel = async () => {
    const wrapper = mount(PrestationReportsPanel, {
      props: { year: 2026, month: 11, periodLabel: 'novembre 2026' },
    })
    await flushPromises()
    return wrapper
  }

  it('liste les enseignants du mois, « Envoyé le … » et l’absence d’adresse', async () => {
    const w = await mountPanel()
    expect(apiGet).toHaveBeenCalledWith('/club/payroll/reports/2026/11/prestations')
    expect(w.findAll('[data-testid="prestation-row"]')).toHaveLength(3)
    const statuses = w.findAll('[data-testid="prestation-status"]').map((s) => s.text())
    expect(statuses[0]).toBe('Envoyé le 05/12/2026 à 14:03 (mois validé)')
    expect(statuses[1]).toBe('Jamais envoyé')
    expect(w.findAll('[data-testid="prestation-no-email"]')).toHaveLength(1)
    expect(w.text()).toContain('Mois en cours')
  })

  it('télécharge le fichier d’un enseignant et le zip du mois', async () => {
    const w = await mountPanel()
    await w.findAll('[data-testid="prestation-download"]')[1].trigger('click')
    await flushPromises()
    expect(apiGet).toHaveBeenCalledWith('/club/payroll/reports/2026/11/prestations/8/xlsx', { responseType: 'blob' })

    await w.find('[data-testid="prestation-download-all"]').trigger('click')
    await flushPromises()
    expect(apiGet).toHaveBeenCalledWith('/club/payroll/reports/2026/11/prestations/zip', { responseType: 'blob' })
    expect(apiPost).not.toHaveBeenCalled()
  })

  it('confirme avant envoi (destinataires, sans adresse), envoie avec la date limite puis recharge', async () => {
    apiPost.mockResolvedValue({ data: { success: true, data: { sends: [{ status: 'sent' }, { status: 'sent' }], skipped: [] } } })
    const w = await mountPanel()

    await w.find('[data-testid="prestation-send-open"]').trigger('click')
    const modal = w.find('[data-testid="prestation-send-confirm"]')
    expect(modal.exists()).toBe(true)
    expect(modal.find('[data-testid="prestation-recipients"]').text()).toContain('Ens Un')
    expect(modal.find('[data-testid="prestation-recipients"]').text()).toContain('ens.deux@example.test')
    expect(modal.find('[data-testid="prestation-without-email"]').text()).toContain('Ens Sans Adresse')
    expect(modal.text()).toContain('provisoire')
    expect(apiPost).not.toHaveBeenCalled()

    // Date limite toujours future : le champ refuse une date passée (min = aujourd'hui).
    const future = new Date(Date.now() + 7 * 24 * 3600 * 1000)
    const deadline = `${future.getFullYear()}-${String(future.getMonth() + 1).padStart(2, '0')}-${String(future.getDate()).padStart(2, '0')}`
    await modal.find('input[type="date"]').setValue(deadline)
    await modal.find('form').trigger('submit')
    await flushPromises()

    expect(apiPost).toHaveBeenCalledTimes(1)
    expect(apiPost).toHaveBeenCalledWith('/club/payroll/reports/2026/11/prestations/send', {
      teacher_ids: [7, 8],
      deadline,
    })
    expect(w.find('[data-testid="prestation-send-confirm"]').exists()).toBe(false)
    expect(apiGet.mock.calls.filter(([url]) => url === '/club/payroll/reports/2026/11/prestations')).toHaveLength(2)
  })

  it('renvoi d’un seul enseignant sans date limite', async () => {
    apiPost.mockResolvedValue({ data: { success: true, data: { sends: [{ status: 'sent' }], skipped: [] } } })
    const w = await mountPanel()
    const resend = w.findAll('button').find((b) => b.text() === 'Renvoyer')
    await resend!.trigger('click')
    expect(w.find('[data-testid="prestation-recipients"]').findAll('li')).toHaveLength(1)
    await w.find('[data-testid="prestation-send-confirm"] form').trigger('submit')
    await flushPromises()
    expect(apiPost).toHaveBeenCalledWith('/club/payroll/reports/2026/11/prestations/send', { teacher_ids: [7], deadline: null })
  })
})

describe('Espace enseignant : rapports reçus', () => {
  const apiGet = vi.fn()

  beforeEach(() => {
    global.useNuxtApp = vi.fn(() => ({ $api: { get: apiGet } }))
    apiGet.mockReset()
    apiGet.mockImplementation((url: string) => {
      if (url.endsWith('/download')) return Promise.resolve({ data: new Blob(['x']) })
      return Promise.resolve({
        data: {
          success: true,
          data: [{ id: 11, club_name: 'Club Fictif A', year: 2026, month: 11, version: 'provisional', deadline: '2026-12-20', total_a_payer: 30, file_name: 'prestations_2026-11_ens-un.xlsx', sent_at: '2026-12-05T13:03:00+00:00' }],
        },
      })
    })
    URL.createObjectURL = vi.fn(() => 'blob:fictif')
    URL.revokeObjectURL = vi.fn()
  })

  it('liste les rapports reçus et télécharge le fichier envoyé', async () => {
    const w = mount(PrestationReportsReceived)
    await flushPromises()
    const item = w.find('[data-testid="teacher-prestation-report"]')
    expect(item.text()).toContain('Novembre 2026 — Club Fictif A')
    expect(item.text()).toContain('provisoire')
    expect(item.text()).toContain('à contrôler avant le 20/12/2026')

    await item.find('button').trigger('click')
    await flushPromises()
    expect(apiGet).toHaveBeenCalledWith('/teacher/prestation-reports/11/download', { responseType: 'blob' })
  })
})
