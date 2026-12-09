<template>
  <!--
    Boîte e-mail commune du club, en lecture (messagerie miroir, lot 1, docs/SPEC_MESSAGERIE_MIROIR.md).
    Copie de la boîte de réception, synchronisée depuis la boîte (OVH, IMAP). Ouvrir un e-mail le marque
    lu dans activibe seulement, jamais dans la boîte. Corps dans un cadre isolé sans script, images
    distantes bloquées jusqu'à « Afficher les images », pièces jointes lues dans la boîte à la demande.
  -->
  <div class="max-w-7xl mx-auto px-4 py-6">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-6">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Boîte e-mail</h1>
        <p class="text-sm text-gray-600 mt-1">
          <template v-if="mailbox">Les e-mails de <strong>{{ mailbox.email_address }}</strong>, tels qu'ils sont dans la boîte.</template>
          <template v-else>La boîte e-mail commune du club, en lecture.</template>
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button
          v-if="mailbox"
          type="button"
          class="px-3 py-2 text-sm rounded-lg border border-gray-300 bg-white hover:bg-gray-50 disabled:opacity-50"
          :disabled="syncing"
          data-testid="mailbox-sync"
          @click="syncNow"
        >
          {{ syncing ? 'Synchronisation…' : 'Synchroniser' }}
        </button>
        <NuxtLink to="/club/mailbox/settings" class="px-3 py-2 text-sm rounded-lg border border-gray-300 bg-white hover:bg-gray-50" data-testid="mailbox-settings-link">
          Réglages de la boîte
        </NuxtLink>
      </div>
    </div>

    <div v-if="loading" class="text-sm text-gray-500 py-8">Chargement…</div>
    <div v-else-if="error" class="text-sm text-red-700 bg-red-50 rounded-lg p-4" role="alert" data-testid="mailbox-error">{{ error }}</div>

    <div v-else-if="!mailbox" class="bg-white rounded-lg border border-gray-200 p-6 text-sm text-gray-700" data-testid="mailbox-none">
      Aucune boîte connectée. Connectez la boîte commune du club dans
      <NuxtLink to="/club/mailbox/settings" class="text-blue-700 underline">Réglages de la boîte</NuxtLink> :
      ses e-mails apparaîtront ici après la première synchronisation.
    </div>

    <template v-else>
      <p v-if="mailbox.status === 'error'" class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="status" data-testid="mailbox-status-error">
        {{ mailbox.last_error || 'La dernière synchronisation a échoué.' }} Les e-mails affichés peuvent ne pas être à jour.
        <NuxtLink to="/club/mailbox/settings" class="underline">Vérifier la boîte</NuxtLink>
      </p>
      <p v-else-if="mailbox.status === 'never_synced'" class="mb-4 rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900" role="status" data-testid="mailbox-status-first">
        Pas encore synchronisée : les e-mails des derniers jours arriveront au prochain passage, ou tout de suite avec « Synchroniser ».
      </p>
      <p v-if="notice" class="mb-4 text-sm text-gray-700" role="status" data-testid="mailbox-notice">{{ notice }}</p>

      <div class="mb-4 flex flex-wrap items-end gap-3">
        <form class="flex grow flex-wrap items-end gap-2" role="search" @submit.prevent="search">
          <label class="block grow min-w-56">
            <span class="block text-xs font-medium text-gray-600 mb-1">Rechercher</span>
            <input
              v-model="searchInput"
              type="search"
              maxlength="200"
              placeholder="Expéditeur, sujet, début du message"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
              data-testid="mailbox-search"
            >
          </label>
          <button type="submit" class="px-3 py-2 text-sm rounded-lg border border-gray-300 bg-white hover:bg-gray-50">Rechercher</button>
        </form>
        <label class="inline-flex items-center gap-2 text-sm text-gray-700 pb-2">
          <input type="checkbox" :checked="unreadOnly" data-testid="mailbox-unread" @change="toggleUnread">
          Non lus seulement<span v-if="unreadCount"> ({{ unreadCount }})</span>
        </label>
      </div>

      <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        <section class="min-w-0 rounded-lg border border-gray-200 bg-white" :class="{ 'hidden lg:block': openId }" aria-label="E-mails">
          <p v-if="!messages.length" class="m-0 p-4 text-sm text-gray-500" data-testid="mailbox-empty">
            {{ listLoading ? 'Chargement…' : (query || unreadOnly ? 'Aucun e-mail ne correspond.' : 'Aucun e-mail dans cette boîte.') }}
          </p>
          <ul v-else class="divide-y divide-gray-100" data-testid="mailbox-list">
            <li v-for="m in messages" :key="m.id">
              <button
                type="button"
                class="w-full text-left px-4 py-3 hover:bg-gray-50 focus:bg-gray-50 focus:outline-none"
                :class="{ 'bg-sky-50': m.id === openId }"
                :aria-current="m.id === openId ? 'true' : undefined"
                data-testid="mailbox-row"
                @click="open(m)"
              >
                <span class="flex items-baseline justify-between gap-3">
                  <span class="truncate text-sm" :class="m.read ? 'text-gray-700' : 'font-semibold text-gray-900'">
                    <span v-if="!m.read" class="sr-only">Non lu : </span>{{ mailSenderName(m.from) }}
                  </span>
                  <span class="shrink-0 text-xs text-gray-500">{{ shortMailDate(m.received_at) }}</span>
                </span>
                <span class="mt-0.5 flex items-center gap-1 text-sm" :class="m.read ? 'text-gray-700' : 'font-semibold text-gray-900'">
                  <span class="truncate">{{ m.subject || '(sans objet)' }}</span>
                  <span v-if="m.has_attachments" class="ml-auto text-gray-500" title="Pièces jointes" aria-label="Pièces jointes">📎</span>
                </span>
                <span class="mt-0.5 block truncate text-xs text-gray-500">{{ m.snippet }}</span>
              </button>
            </li>
          </ul>
          <div v-if="pages > 1" class="flex items-center justify-between px-4 py-3 border-t border-gray-100 text-sm">
            <button type="button" class="px-2 py-1 rounded border border-gray-300 disabled:opacity-40" :disabled="page <= 1" @click="goTo(page - 1)">Précédent</button>
            <span class="text-gray-600">Page {{ page }} / {{ pages }}</span>
            <button type="button" class="px-2 py-1 rounded border border-gray-300 disabled:opacity-40" :disabled="page >= pages" @click="goTo(page + 1)">Suivant</button>
          </div>
        </section>

        <section class="min-w-0 rounded-lg border border-gray-200 bg-white" :class="{ 'hidden lg:block': !openId }" aria-label="Lecture" data-testid="mailbox-reader">
          <p v-if="!openId" class="m-0 p-6 text-sm text-gray-500">Choisissez un e-mail pour le lire.</p>
          <p v-else-if="detailLoading" class="m-0 p-6 text-sm text-gray-500">Ouverture de l'e-mail…</p>
          <div v-else-if="detail" class="p-4 space-y-3">
            <button type="button" class="lg:hidden text-sm text-blue-700" @click="close">← Retour à la liste</button>
            <h2 class="text-lg font-semibold text-gray-900 break-words" data-testid="mailbox-subject">{{ detail.subject || '(sans objet)' }}</h2>
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm">
              <dt class="text-gray-500">De</dt><dd class="break-words">{{ mailAddressLabel(detail.from) }}</dd>
              <dt class="text-gray-500">À</dt><dd class="break-words">{{ mailAddressList(detail.to) || '—' }}</dd>
              <template v-if="detail.cc.length"><dt class="text-gray-500">Cc</dt><dd class="break-words">{{ mailAddressList(detail.cc) }}</dd></template>
              <dt class="text-gray-500">Reçu le</dt><dd>{{ longMailDate(detail.received_at) }}</dd>
            </dl>
            <ul v-if="detail.attachments.length" class="flex flex-wrap gap-2" data-testid="mailbox-attachments">
              <li v-for="a in detail.attachments" :key="a.index">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-2 py-1 text-sm hover:bg-gray-50 disabled:opacity-50"
                  :disabled="downloading === a.index"
                  data-testid="mailbox-attachment"
                  @click="download(a)"
                >
                  📎 {{ a.name }} <span class="text-xs text-gray-500">{{ formatMailSize(a.size) }}</span>
                </button>
              </li>
            </ul>
            <p v-if="detail.has_remote_images && !showImages" class="text-xs text-gray-600" data-testid="mailbox-images-blocked">
              Images distantes masquées pour ne pas signaler votre lecture à l'expéditeur.
              <button type="button" class="underline" data-testid="mailbox-show-images" @click="showImages = true">Afficher les images</button>
            </p>
            <p v-if="detail.body_truncated" class="text-xs text-amber-700">E-mail très long : la fin n'est visible que dans la boîte.</p>
            <iframe
              :srcdoc="srcdoc"
              sandbox="allow-popups allow-popups-to-escape-sandbox"
              referrerpolicy="no-referrer"
              class="w-full rounded-lg border border-gray-200 bg-white"
              style="min-height: 420px"
              title="Contenu de l'e-mail"
              data-testid="mailbox-body"
            />
            <p class="text-xs text-gray-500">Lecture seule : répondre, transférer, classer et marquer comme lu dans la boîte arrivent dans les prochains lots.</p>
          </div>
        </section>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  buildMailSrcdoc,
  formatMailSize,
  longMailDate,
  mailAddressLabel,
  mailAddressList,
  mailboxErrorMessage,
  mailSenderName,
  shortMailDate,
  type ClubMailbox,
  type MailAttachment,
  type MailDetail,
  type MailSummary,
} from '~/composables/useClubMailbox'

definePageMeta({
  middleware: ['auth'],
})

const mailbox = ref<ClubMailbox | null>(null)
const loading = ref(true)
const error = ref('')
const notice = ref('')
const syncing = ref(false)

const messages = ref<MailSummary[]>([])
const total = ref(0)
const perPage = ref(25)
const unreadCount = ref(0)
const page = ref(1)
const query = ref('')
const searchInput = ref('')
const unreadOnly = ref(false)
const listLoading = ref(false)

const openId = ref<number | null>(null)
const detail = ref<MailDetail | null>(null)
const detailLoading = ref(false)
const showImages = ref(false)
const downloading = ref<number | null>(null)

const pages = computed(() => Math.max(1, Math.ceil(total.value / perPage.value)))
const srcdoc = computed(() => (detail.value ? buildMailSrcdoc(detail.value, showImages.value) : ''))

function api() {
  return useNuxtApp().$api
}

async function loadMailbox() {
  const res = await api().get('/club/mailbox')
  mailbox.value = res.data?.data?.mailbox ?? null
}

async function loadMessages() {
  listLoading.value = true
  try {
    const params: Record<string, string | number> = { page: page.value }
    if (query.value) params.q = query.value
    if (unreadOnly.value) params.unread = 1
    const res = await api().get('/club/mailbox/messages', { params })
    const data = res.data?.data ?? {}
    messages.value = data.messages ?? []
    total.value = data.total ?? 0
    perPage.value = data.per_page ?? 25
    unreadCount.value = data.unread_count ?? 0
  } catch (e: any) {
    error.value = mailboxErrorMessage(e, 'Impossible de charger les e-mails.')
  } finally {
    listLoading.value = false
  }
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    await loadMailbox()
    if (mailbox.value) await loadMessages()
  } catch (e: any) {
    error.value = mailboxErrorMessage(e, 'Impossible de charger la boîte e-mail.')
  } finally {
    loading.value = false
  }
}

async function syncNow() {
  syncing.value = true
  notice.value = ''
  try {
    const res = await api().post('/club/mailbox/sync')
    mailbox.value = res.data?.data?.mailbox ?? mailbox.value
    notice.value = res.data?.message ?? ''
    await loadMessages()
  } catch (e: any) {
    const updated = e?.response?.data?.data?.mailbox
    if (updated) mailbox.value = updated
    notice.value = mailboxErrorMessage(e, 'La synchronisation a échoué.')
  } finally {
    syncing.value = false
  }
}

function search() {
  query.value = searchInput.value.trim()
  page.value = 1
  close()
  loadMessages()
}

function toggleUnread() {
  unreadOnly.value = !unreadOnly.value
  page.value = 1
  close()
  loadMessages()
}

function goTo(target: number) {
  page.value = Math.min(Math.max(1, target), pages.value)
  loadMessages()
}

async function open(m: MailSummary) {
  openId.value = m.id
  detail.value = null
  showImages.value = false
  detailLoading.value = true
  try {
    const res = await api().get(`/club/mailbox/messages/${m.id}`)
    detail.value = res.data?.data ?? null
    if (!m.read) {
      m.read = true
      unreadCount.value = Math.max(0, unreadCount.value - 1)
    }
  } catch (e: any) {
    notice.value = mailboxErrorMessage(e, 'Impossible d\'ouvrir cet e-mail.')
    openId.value = null
  } finally {
    detailLoading.value = false
  }
}

function close() {
  openId.value = null
  detail.value = null
  showImages.value = false
}

async function download(a: MailAttachment) {
  if (!openId.value) return
  downloading.value = a.index
  try {
    const res = await api().get(`/club/mailbox/messages/${openId.value}/attachments/${a.index}`, { responseType: 'blob' })
    const url = URL.createObjectURL(res.data)
    const link = document.createElement('a')
    link.href = url
    link.download = a.name
    link.rel = 'noopener'
    document.body.appendChild(link)
    link.click()
    link.remove()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
  } catch (e: any) {
    let message = 'Cette pièce jointe n\'a pas pu être téléchargée.'
    const blob = e?.response?.data
    if (blob instanceof Blob) {
      try { message = JSON.parse(await blob.text())?.message || message } catch { /* réponse non JSON */ }
    }
    notice.value = message
  } finally {
    downloading.value = null
  }
}

onMounted(load)
</script>
