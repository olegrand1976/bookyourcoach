import { describe, it, expect, beforeEach, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { ref, computed, onMounted, reactive } from 'vue'
import MailboxPage from '../../pages/club/mailbox/index.vue'
import MailboxSettingsPage from '../../pages/club/mailbox/settings.vue'
import {
  buildMailSrcdoc,
  formatMailSize,
  mailboxConfirmationFields,
  isMailboxConfirmationComplete,
} from '../../composables/useClubMailbox'

const mailbox = {
  id: 1,
  email_address: 'info@example.test',
  imap_host: 'ssl0.ovh.net',
  imap_port: 993,
  username: 'info@example.test',
  status: 'connected',
  status_label: 'Connectée',
  last_error: null,
  last_synced_at: '2026-12-09T10:00:00+01:00',
  connected_at: '2026-12-09T09:00:00+01:00',
  messages_count: 2,
  unread_count: 1,
}

const detail = {
  id: 7,
  from: { email: 'parent@example.test', name: 'Un parent' },
  subject: 'Inscription au stage',
  snippet: 'Bonjour',
  received_at: '2026-12-09T09:30:00+01:00',
  read: true,
  has_attachments: true,
  to: [{ email: 'info@example.test', name: null }],
  cc: [],
  html: '<p>Bonjour <img src="https://tracker.example.test/p.gif"></p>',
  text: null,
  has_remote_images: true,
  body_truncated: false,
  attachments: [{ index: 0, name: 'certificat.pdf', type: 'application/pdf', size: 2048 }],
}

const apiGet = vi.fn()
const apiPost = vi.fn()

beforeEach(() => {
  Object.assign(globalThis, { ref, computed, onMounted, reactive })
  global.useNuxtApp = vi.fn(() => ({ $api: { get: apiGet, post: apiPost } }))
  apiGet.mockReset()
  apiPost.mockReset()
})

const stubs = { NuxtLink: { template: '<a><slot /></a>' } }

describe('Boîte e-mail du club : fonctions d\'affichage', () => {
  it('bloque les images distantes et tout script dans le cadre isolé', () => {
    const blocked = buildMailSrcdoc({ html: '<p>x</p>', text: null }, false)
    expect(blocked).toContain("default-src 'none'")
    expect(blocked).toContain('img-src data:;')
    expect(blocked).not.toContain('img-src https:')
    expect(blocked).not.toContain('script-src')

    expect(buildMailSrcdoc({ html: '<p>x</p>', text: null }, true)).toContain('img-src https: data:;')
  })

  it('échappe un e-mail en texte brut', () => {
    const doc = buildMailSrcdoc({ html: null, text: '<script>alert(1)</script>' }, false)
    expect(doc).not.toContain('<script>')
    expect(doc).toContain('&lt;script&gt;')
  })

  it('prépare la confirmation forte', () => {
    expect(mailboxConfirmationFields({ method: 'totp', code: '123 456' })).toEqual({ confirmation_method: 'totp', code: '123456' })
    expect(isMailboxConfirmationComplete({ method: 'totp', code: '12345' })).toBe(false)
    expect(isMailboxConfirmationComplete({ method: 'password', password: 'x' })).toBe(true)
    expect(formatMailSize(2048)).toBe('2 Ko')
    expect(formatMailSize(3 * 1024 * 1024)).toBe('3,0 Mo')
  })
})

describe('Page « Boîte e-mail »', () => {
  const mountPage = async () => {
    const wrapper = mount(MailboxPage, { global: { stubs } })
    await flushPromises()
    return wrapper
  }

  it('invite à connecter la boîte quand il n\'y en a pas', async () => {
    apiGet.mockResolvedValueOnce({ data: { success: true, data: { mailbox: null, defaults: {} } } })

    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="mailbox-none"]').exists()).toBe(true)
    expect(apiGet).toHaveBeenCalledTimes(1)
  })

  it('liste les e-mails, ouvre le message dans un cadre sans script et images bloquées', async () => {
    apiGet.mockImplementation((url: string) => {
      if (url === '/club/mailbox') return Promise.resolve({ data: { data: { mailbox } } })
      if (url === '/club/mailbox/messages') {
        return Promise.resolve({ data: { data: {
          messages: [{ ...detail, read: false }],
          total: 1, page: 1, per_page: 25, unread_count: 1,
        } } })
      }
      return Promise.resolve({ data: { data: detail } })
    })

    const wrapper = await mountPage()
    const rows = wrapper.findAll('[data-testid="mailbox-row"]')
    expect(rows).toHaveLength(1)
    expect(rows[0].text()).toContain('Un parent')
    expect(rows[0].text()).toContain('Non lu')

    await rows[0].trigger('click')
    await flushPromises()

    expect(apiGet).toHaveBeenCalledWith('/club/mailbox/messages/7')
    expect(wrapper.find('[data-testid="mailbox-subject"]').text()).toBe('Inscription au stage')

    const iframe = wrapper.find('[data-testid="mailbox-body"]')
    expect(iframe.attributes('sandbox')).toBe('allow-popups allow-popups-to-escape-sandbox')
    expect(iframe.attributes('sandbox')).not.toContain('allow-scripts')
    expect(iframe.attributes('srcdoc')).toContain('img-src data:;')

    expect(wrapper.find('[data-testid="mailbox-images-blocked"]').exists()).toBe(true)
    await wrapper.find('[data-testid="mailbox-show-images"]').trigger('click')
    expect(wrapper.find('[data-testid="mailbox-body"]').attributes('srcdoc')).toContain('img-src https: data:;')

    expect(wrapper.find('[data-testid="mailbox-attachment"]').text()).toContain('certificat.pdf')
    expect(rows[0].text()).not.toContain('Non lu')
  })

  it('affiche l\'erreur lisible d\'une boîte en échec', async () => {
    apiGet.mockImplementation((url: string) => url === '/club/mailbox'
      ? Promise.resolve({ data: { data: { mailbox: { ...mailbox, status: 'error', status_label: 'Erreur', last_error: 'Identifiant ou mot de passe refusé par le serveur de la boîte.' } } } })
      : Promise.resolve({ data: { data: { messages: [], total: 0, page: 1, per_page: 25, unread_count: 0 } } }))

    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="mailbox-status-error"]').text()).toContain('Identifiant ou mot de passe refusé')
    expect(wrapper.find('[data-testid="mailbox-empty"]').text()).toContain('Aucun e-mail')
  })

  it('montre le refus réservé aux responsables', async () => {
    apiGet.mockRejectedValueOnce({ response: { status: 403, data: { message: 'La boîte e-mail du club est réservée à ses responsables.' } } })

    const wrapper = await mountPage()

    expect(wrapper.find('[data-testid="mailbox-error"]').text()).toContain('réservée à ses responsables')
  })
})

describe('Page « Réglages de la boîte e-mail »', () => {
  const defaults = { imap_host: 'ssl0.ovh.net', imap_port: 993, allowed_hosts: ['ssl0.ovh.net', 'imap.mail.ovh.net'], initial_days: 30, retention_days: 90 }

  const mountSettings = async (current: any = null) => {
    apiGet.mockResolvedValue({ data: { data: { mailbox: current, defaults } } })
    const wrapper = mount(MailboxSettingsPage, { global: { stubs } })
    await flushPromises()
    return wrapper
  }

  it('n\'envoie la connexion qu\'avec la confirmation forte, puis oublie les secrets', async () => {
    const wrapper = await mountSettings()
    const submit = wrapper.find('[data-testid="mailbox-connect"]')

    await wrapper.find('[data-testid="mailbox-email"]').setValue('info@example.test')
    await wrapper.find('[data-testid="mailbox-password"]').setValue('secret-boite')
    expect(submit.attributes('disabled')).toBeDefined()

    await wrapper.find('#mailbox-connect-password').setValue('mon-mot-de-passe')
    expect(submit.attributes('disabled')).toBeUndefined()

    apiPost.mockResolvedValueOnce({ data: { success: true, message: 'Boîte connectée.' } })
    await wrapper.find('[data-testid="mailbox-connect-form"]').trigger('submit')
    await flushPromises()

    expect(apiPost).toHaveBeenCalledWith('/club/mailbox', {
      email_address: 'info@example.test',
      imap_host: 'ssl0.ovh.net',
      imap_port: 993,
      username: null,
      mailbox_password: 'secret-boite',
      confirmation_method: 'password',
      password: 'mon-mot-de-passe',
    })
    expect((wrapper.find('[data-testid="mailbox-password"]').element as HTMLInputElement).value).toBe('')
    expect(wrapper.find('[data-testid="mailbox-settings-success"]').text()).toContain('Boîte connectée')
  })

  it('affiche le refus du serveur sans rien garder', async () => {
    const wrapper = await mountSettings()
    await wrapper.find('[data-testid="mailbox-email"]').setValue('info@example.test')
    await wrapper.find('[data-testid="mailbox-password"]').setValue('mauvais')
    await wrapper.find('#mailbox-connect-password').setValue('mon-mot-de-passe')

    apiPost.mockRejectedValueOnce({ response: { status: 422, data: { success: false, message: 'Identifiant ou mot de passe refusé par le serveur de la boîte.' } } })
    await wrapper.find('[data-testid="mailbox-connect-form"]').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[data-testid="mailbox-connect-error"]').text()).toContain('refusé par le serveur')
    expect((wrapper.find('[data-testid="mailbox-password"]').element as HTMLInputElement).value).toBe('')
  })

  it('déconnecte avec un code 2FA et annonce l\'effacement de la copie', async () => {
    const wrapper = await mountSettings(mailbox)
    expect(wrapper.find('[data-testid="mailbox-current"]').text()).toContain('info@example.test')
    expect(wrapper.text()).not.toContain('secret')

    const section = wrapper.find('[data-testid="mailbox-disconnect-section"]')
    expect(section.text()).toContain('copie des e-mails est effacée')
    await section.findAll('button').find(b => b.text() === 'Code 2FA')!.trigger('click')
    await wrapper.find('#mailbox-disconnect-code').setValue('123 456')

    apiPost.mockResolvedValueOnce({ data: { success: true, message: 'Boîte déconnectée.' } })
    await wrapper.find('[data-testid="mailbox-disconnect"]').trigger('click')
    await flushPromises()

    expect(apiPost).toHaveBeenCalledWith('/club/mailbox/disconnect', { confirmation_method: 'totp', code: '123456' })
  })
})
