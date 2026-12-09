import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { ref, computed, onMounted, reactive } from 'vue'
import MailboxPage from '../../pages/club/mailbox/index.vue'
import MailboxSettingsPage from '../../pages/club/mailbox/settings.vue'
import MailboxComposer from '../../components/club/MailboxComposer.vue'
import ClubNotificationBell from '../../components/club/ClubNotificationBell.vue'
import {
  invalidRecipients,
  mailboxBadgeText,
  mailboxBadgeTitle,
  parseRecipients,
  resetMailboxCounters,
  startMailboxCounters,
  useMailboxCounters,
} from '../../composables/useClubMailbox'

// Données fictives uniquement (dépôt public).
const mailbox = {
  id: 1,
  email_address: 'info@example.test',
  imap_host: 'pro1.mail.ovh.net',
  imap_port: 993,
  username: 'info@example.test',
  status: 'connected',
  status_label: 'Connectée',
  last_error: null,
  last_synced_at: '2026-12-09T10:00:00+01:00',
  connected_at: '2026-12-09T09:00:00+01:00',
  can_send: true,
  smtp_host: 'pro1.mail.ovh.net',
  signature_html: '<p>Le secrétariat</p>',
}

const counters = { total: 3, unread: 2, todo: 2, in_progress: 1, done: 0, open: 3, assigned_to_me: 1, linked: 0 }

const summary = {
  id: 7,
  from: { email: 'parent@example.test', name: 'Un parent' },
  subject: 'Inscription au stage',
  snippet: 'Bonjour',
  received_at: '2026-12-09T09:30:00+01:00',
  read: false,
  has_attachments: false,
  status: 'todo',
  status_label: 'À traiter',
  assigned_user: null,
  has_note: false,
  student: null,
  lesson: null,
  answered: false,
}

const detail = {
  ...summary,
  read: true,
  to: [{ email: 'info@example.test', name: null }],
  cc: [],
  reply_to: [],
  html: '<p>Bonjour</p>',
  text: null,
  has_remote_images: false,
  body_truncated: false,
  attachments: [],
  note: null,
  sent: [],
  suggested_students: [{ id: 40, name: 'Alex Exemple' }],
}

const apiGet = vi.fn()
const apiPost = vi.fn()
const apiPatch = vi.fn()
const apiPut = vi.fn()

beforeEach(() => {
  Object.assign(globalThis, { ref, computed, onMounted, reactive })
  global.useNuxtApp = vi.fn(() => ({ $api: { get: apiGet, post: apiPost, patch: apiPatch, put: apiPut } }))
  for (const f of [apiGet, apiPost, apiPatch, apiPut]) f.mockReset()
  resetMailboxCounters()
})

afterEach(() => {
  resetMailboxCounters()
  vi.useRealTimers()
})

const stubs = { NuxtLink: { template: '<a><slot /></a>' } }

function routeApi(overrides: Record<string, any> = {}) {
  apiGet.mockImplementation((url: string) => {
    if (url in overrides) return Promise.resolve({ data: { data: overrides[url] } })
    if (url === '/club/mailbox') return Promise.resolve({ data: { data: { mailbox } } })
    if (url === '/club/mailbox/messages') {
      return Promise.resolve({ data: { data: { messages: [{ ...summary }], total: 1, page: 1, per_page: 25, unread_count: 2, counters } } })
    }
    if (url === '/club/mailbox/counters') return Promise.resolve({ data: { data: { connected: true, counters } } })
    if (url === '/club/mailbox/assignees') return Promise.resolve({ data: { data: [{ id: 3, name: 'Responsable A', is_me: true }] } })
    if (url === '/club/mailbox/link/lessons') return Promise.resolve({ data: { data: [] } })
    if (url === '/club/mailbox/messages/7/draft') {
      return Promise.resolve({ data: { data: { to: [{ email: 'parent@example.test', name: 'Un parent' }], cc: [], subject: 'RE : Inscription au stage', has_attachments: false } } })
    }
    if (url === '/club/mailbox/messages/7') return Promise.resolve({ data: { data: { ...detail } } })
    return Promise.resolve({ data: { data: {} } })
  })
}

async function openFirst() {
  const wrapper = mount(MailboxPage, { global: { stubs } })
  await flushPromises()
  await wrapper.find('[data-testid="mailbox-row"]').trigger('click')
  await flushPromises()
  return wrapper
}

describe('Boîte e-mail : outils partagés', () => {
  it('lit une liste de destinataires et repère les adresses invalides', () => {
    expect(parseRecipients('a@example.test; B@example.test,\n a@example.test <c@example.test>'))
      .toEqual(['a@example.test', 'B@example.test', 'c@example.test'])
    expect(invalidRecipients(['ok@example.test', 'pas-une-adresse'])).toEqual(['pas-une-adresse'])
  })

  it('affiche les non lus d\'abord dans la pastille, sinon les e-mails à traiter', () => {
    expect(mailboxBadgeText({ unread: 3, open: 8 })).toBe('3')
    expect(mailboxBadgeText({ unread: 0, open: 8 })).toBe('8')
    expect(mailboxBadgeText({ unread: 0, open: 0 })).toBe('')
    expect(mailboxBadgeText({ unread: 120, open: 0 })).toBe('99+')
    expect(mailboxBadgeTitle({ unread: 1, open: 2, assigned_to_me: 1 })).toBe('1 non lu · 2 à traiter · 1 pour vous')
  })

  it('relève les compteurs toutes les minutes et s\'arrête pour un compte sans accès', async () => {
    vi.useFakeTimers()
    apiGet.mockResolvedValue({ data: { data: { connected: true, counters } } })
    const stop = startMailboxCounters()
    await flushPromises()
    expect(useMailboxCounters().counters.value?.unread).toBe(2)
    expect(apiGet).toHaveBeenCalledTimes(1)

    await vi.advanceTimersByTimeAsync(60_000)
    expect(apiGet).toHaveBeenCalledTimes(2)

    apiGet.mockRejectedValue({ response: { status: 403 } })
    await vi.advanceTimersByTimeAsync(60_000)
    expect(useMailboxCounters().counters.value).toBeNull()
    await vi.advanceTimersByTimeAsync(180_000)
    expect(apiGet).toHaveBeenCalledTimes(3)
    stop()
  })
})

describe('Boîte e-mail : suivi, actions et réponses', () => {
  it('montre statuts et compteurs, et filtre par pastille', async () => {
    routeApi()
    const wrapper = mount(MailboxPage, { global: { stubs } })
    await flushPromises()

    expect(wrapper.find('[data-testid="mailbox-row-status"]').text()).toBe('À traiter')
    expect(wrapper.find('[data-testid="mailbox-chip-mine"]').text()).toContain('1')

    await wrapper.find('[data-testid="mailbox-chip-mine"]').trigger('click')
    await flushPromises()
    expect(apiGet).toHaveBeenCalledWith('/club/mailbox/messages', { params: { page: 1, status: 'open', assigned: 'me' } })
  })

  it('change le statut, propose l\'élève reconnu et attribue', async () => {
    routeApi()
    apiPatch.mockResolvedValue({ data: { data: { ...detail, status: 'in_progress', status_label: 'En cours' } } })
    const wrapper = await openFirst()

    await wrapper.find('[data-testid="workflow-status-in_progress"]').trigger('click')
    await flushPromises()
    expect(apiPatch).toHaveBeenCalledWith('/club/mailbox/messages/7', { status: 'in_progress' })
    expect(wrapper.find('[data-testid="mailbox-row-status"]').text()).toBe('En cours')

    expect(wrapper.find('[data-testid="workflow-suggested-student"]').text()).toContain('Alex Exemple')
    await wrapper.find('[data-testid="workflow-suggested-student"]').trigger('click')
    expect(apiPatch).toHaveBeenLastCalledWith('/club/mailbox/messages/7', { student_id: 40 })
    await flushPromises()

    await wrapper.find('[data-testid="workflow-assignee"]').setValue('3')
    await flushPromises()
    expect(apiPatch).toHaveBeenLastCalledWith('/club/mailbox/messages/7', { assigned_user_id: 3 })
  })

  it('marque non lu dans la boîte, et ne supprime qu\'après confirmation', async () => {
    routeApi()
    apiPost.mockImplementation((url: string) => Promise.resolve({
      data: url.endsWith('/seen')
        ? { data: { id: 7, read: false }, message: 'Marqué comme non lu dans la boîte.' }
        : { data: { id: 7, folder: 'Éléments supprimés' }, message: 'E-mail placé dans la corbeille de la boîte (« Éléments supprimés »).' },
    }))
    const wrapper = await openFirst()

    await wrapper.find('[data-testid="mailbox-seen-toggle"]').trigger('click')
    await flushPromises()
    expect(apiPost).toHaveBeenCalledWith('/club/mailbox/messages/7/seen', { seen: false })
    expect(wrapper.find('[data-testid="mailbox-seen-toggle"]').text()).toBe('Marquer lu')

    await wrapper.find('[data-testid="mailbox-trash"]').trigger('click')
    expect(apiPost).not.toHaveBeenCalledWith('/club/mailbox/messages/7/trash', {})
    expect(wrapper.find('[data-testid="mailbox-trash-confirm"]').text()).toContain('corbeille')

    await wrapper.find('[data-testid="mailbox-trash-yes"]').trigger('click')
    await flushPromises()
    expect(apiPost).toHaveBeenCalledWith('/club/mailbox/messages/7/trash', {})
    expect(wrapper.findAll('[data-testid="mailbox-row"]')).toHaveLength(0)
    expect(wrapper.find('[data-testid="mailbox-notice"]').text()).toContain('Éléments supprimés')
  })

  it('répond depuis la boîte avec les destinataires proposés, en multipart', async () => {
    routeApi()
    apiPost.mockResolvedValue({ data: { message: 'Message envoyé depuis info@example.test.', data: { id: 1 } } })
    const wrapper = await openFirst()

    await wrapper.find('[data-testid="mailbox-reply"]').trigger('click')
    await flushPromises()
    expect(apiGet).toHaveBeenCalledWith('/club/mailbox/messages/7/draft', { params: { kind: 'reply' } })
    const composer = wrapper.findComponent(MailboxComposer)
    expect((composer.find('[data-testid="composer-to"]').element as HTMLInputElement).value).toBe('parent@example.test')
    expect((composer.find('[data-testid="composer-subject"]').element as HTMLInputElement).value).toBe('RE : Inscription au stage')
    expect(composer.text()).toContain('signature du club')

    await composer.find('form').trigger('submit')
    await flushPromises()

    const [url, form, config] = apiPost.mock.calls[0]
    expect(url).toBe('/club/mailbox/send')
    expect(config).toEqual({ headers: { 'Content-Type': 'multipart/form-data' } })
    expect(form).toBeInstanceOf(FormData)
    expect(form.get('kind')).toBe('reply')
    expect(form.get('source_message_id')).toBe('7')
    expect(form.getAll('to[]')).toEqual(['parent@example.test'])
    expect(form.get('mark_done')).toBe('1')
    expect(wrapper.findComponent(MailboxComposer).exists()).toBe(false)
    expect(wrapper.find('[data-testid="mailbox-notice"]').text()).toContain('Message envoyé')
  })

  it('refuse une adresse invalide sans rien envoyer', async () => {
    const wrapper = mount(MailboxComposer, { props: { kind: 'new', fromAddress: 'info@example.test' } })
    await wrapper.find('[data-testid="composer-to"]').setValue('pas-une-adresse')
    await wrapper.find('[data-testid="composer-subject"]').setValue('Bonjour')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(apiPost).not.toHaveBeenCalled()
    expect(wrapper.find('[data-testid="composer-error"]').text()).toContain('pas-une-adresse')
  })
})

describe('Réglages : signature et notifications', () => {
  it('enregistre mes notifications (cloche oui, e-mail jamais par défaut) et la signature', async () => {
    apiGet.mockImplementation((url: string) => url === '/club/mailbox/notification-settings'
      ? Promise.resolve({ data: { data: { in_app: true, email_frequency: 'never', email: 'responsable@example.test' } } })
      : Promise.resolve({ data: { data: { mailbox, defaults: { imap_host: 'ssl0.ovh.net', imap_port: 993, allowed_hosts: ['ssl0.ovh.net'], initial_days: 30, retention_days: 90 } } } }))
    apiPut.mockResolvedValue({ data: { message: 'Réglage enregistré.', data: {} } })

    const wrapper = mount(MailboxSettingsPage, { global: { stubs } })
    await flushPromises()

    expect((wrapper.find('[data-testid="notify-in-app"]').element as HTMLInputElement).checked).toBe(true)
    expect((wrapper.find('[data-testid="notify-email-never"]').element as HTMLInputElement).checked).toBe(true)
    expect(wrapper.find('[data-testid="mailbox-notifications"]').text()).toContain('jamais le contenu')

    await wrapper.find('[data-testid="notify-email-daily"]').setValue(true)
    await wrapper.find('[data-testid="notify-save"]').trigger('click')
    await flushPromises()
    expect(apiPut).toHaveBeenCalledWith('/club/mailbox/notification-settings', { in_app: true, email_frequency: 'daily' })

    apiPut.mockResolvedValueOnce({ data: { message: 'Signature enregistrée.', data: { mailbox } } })
    await wrapper.find('[data-testid="signature-save"]').trigger('click')
    await flushPromises()
    expect(apiPut).toHaveBeenLastCalledWith('/club/mailbox/signature', { signature_html: '<p>Le secrétariat</p>' })
    expect(wrapper.find('[data-testid="mailbox-settings-success"]').text()).toContain('Signature enregistrée')
  })
})

describe('Cloche : nouveaux e-mails', () => {
  it('ouvre la boîte depuis une notification de nouveaux e-mails', async () => {
    apiGet.mockImplementation((url: string) => url === '/club/notifications/unread-count'
      ? Promise.resolve({ data: { count: 1 } })
      : Promise.resolve({ data: { data: [{ id: 5, type: 'mailbox_new_messages', title: '2 nouveaux e-mails', message: 'Dans la boîte du club.', read: false, data: { url: '/club/mailbox' } }] } }))
    apiPost.mockResolvedValue({ data: { success: true } })
    const navigate = vi.fn()
    global.navigateTo = navigate

    const wrapper = mount(ClubNotificationBell)
    await flushPromises()
    await wrapper.find('button').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('📥')
    await wrapper.find('.cursor-pointer').trigger('click')
    await flushPromises()
    expect(apiPost).toHaveBeenCalledWith('/club/notifications/5/read')
    expect(navigate).toHaveBeenCalledWith('/club/mailbox')
    wrapper.unmount()
  })
})
