<template>
  <!--
    Boîte e-mail commune du club (messagerie miroir, lots 1 à 4, docs/SPEC_MESSAGERIE_MIROIR.md).
    Copie de la boîte de réception, synchronisée depuis la boîte (OVH, IMAP). Ouvrir un e-mail le marque
    lu dans activibe seulement ; « Marquer lu / non lu », archiver, déplacer et supprimer (vers la
    corbeille, avec confirmation) s'écrivent dans la boîte. Suivi (statut, responsable, note, élève,
    cours) dans activibe seulement. Réponses envoyées par la boîte (SMTP du même fournisseur).
    Corps dans un cadre isolé sans script, images distantes bloquées jusqu'à « Afficher les images ».
  -->
  <div class="max-w-7xl mx-auto px-4 py-6">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-6">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Boîte e-mail</h1>
        <p class="text-sm text-gray-600 mt-1">
          <template v-if="mailbox">Les e-mails de <strong>{{ mailbox.email_address }}</strong>, tels qu'ils sont dans la boîte.</template>
          <template v-else>La boîte e-mail commune du club.</template>
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button
          v-if="mailbox?.can_send"
          type="button"
          class="px-3 py-2 text-sm font-medium text-white rounded-lg bg-blue-600 hover:bg-blue-700"
          data-testid="mailbox-new"
          @click="compose('new')"
        >
          Nouveau message
        </button>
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

      <div v-if="counters" class="mb-3 flex flex-wrap gap-2 text-xs" data-testid="mailbox-counters">
        <button
          v-for="chip in counterChips"
          :key="chip.key"
          type="button"
          class="rounded-full border px-3 py-1"
          :class="chip.active ? 'border-blue-600 bg-blue-50 text-blue-800' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'"
          :data-testid="`mailbox-chip-${chip.key}`"
          @click="chip.apply()"
        >
          {{ chip.label }} <strong>{{ chip.count }}</strong>
        </button>
      </div>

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
        <label class="block">
          <span class="block text-xs font-medium text-gray-600 mb-1">Statut</span>
          <select v-model="statusFilter" class="rounded-lg border border-gray-300 px-2 py-2 text-sm" data-testid="mailbox-status-filter" @change="applyFilters">
            <option value="">Tous</option>
            <option value="open">À traiter ou en cours</option>
            <option v-for="o in MAIL_STATUS_OPTIONS" :key="o.value" :value="o.value">{{ o.label }}</option>
          </select>
        </label>
        <label class="block">
          <span class="block text-xs font-medium text-gray-600 mb-1">Responsable</span>
          <select v-model="assignedFilter" class="rounded-lg border border-gray-300 px-2 py-2 text-sm" data-testid="mailbox-assigned-filter" @change="applyFilters">
            <option value="">Tous</option>
            <option value="me">Moi</option>
            <option value="none">Personne</option>
          </select>
        </label>
        <label class="inline-flex items-center gap-2 text-sm text-gray-700 pb-2">
          <input type="checkbox" :checked="unreadOnly" data-testid="mailbox-unread" @change="toggleUnread">
          Non lus seulement<span v-if="unreadCount"> ({{ unreadCount }})</span>
        </label>
        <label class="inline-flex items-center gap-2 text-sm text-gray-700 pb-2">
          <input v-model="linkedOnly" type="checkbox" data-testid="mailbox-linked" @change="applyFilters">
          Liés à un élève ou un cours
        </label>
      </div>

      <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        <section class="min-w-0 rounded-lg border border-gray-200 bg-white" :class="{ 'hidden lg:block': openId }" aria-label="E-mails">
          <p v-if="!messages.length" class="m-0 p-4 text-sm text-gray-500" data-testid="mailbox-empty">
            {{ listLoading ? 'Chargement…' : (hasFilters ? 'Aucun e-mail ne correspond.' : 'Aucun e-mail dans cette boîte.') }}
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
                <span class="mt-1 flex flex-wrap items-center gap-1 text-xs">
                  <span class="rounded-full px-2 py-0.5" :class="statusClass(m.status)" data-testid="mailbox-row-status">{{ m.status_label || mailStatusLabel(m.status) }}</span>
                  <span v-if="m.assigned_user" class="text-gray-600">→ {{ m.assigned_user.name }}</span>
                  <span v-if="m.student" class="text-sky-800">· {{ m.student.name }}</span>
                  <span v-if="m.answered" class="text-emerald-700" title="Réponse envoyée">· répondu</span>
                  <span v-if="m.has_note" class="text-gray-500" title="Note interne">· note</span>
                </span>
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
            <div class="flex flex-wrap gap-2" data-testid="mailbox-actions">
              <template v-if="mailbox.can_send">
                <button type="button" class="px-3 py-1 text-sm rounded-lg border border-gray-300 hover:bg-gray-50" data-testid="mailbox-reply" @click="compose('reply')">Répondre</button>
                <button type="button" class="px-3 py-1 text-sm rounded-lg border border-gray-300 hover:bg-gray-50" data-testid="mailbox-reply-all" @click="compose('reply_all')">Répondre à tous</button>
                <button type="button" class="px-3 py-1 text-sm rounded-lg border border-gray-300 hover:bg-gray-50" data-testid="mailbox-forward" @click="compose('forward')">Transférer</button>
              </template>
              <button type="button" class="px-3 py-1 text-sm rounded-lg border border-gray-300 hover:bg-gray-50 disabled:opacity-50" :disabled="acting" data-testid="mailbox-seen-toggle" @click="markSeen(!detail.read)">
                {{ detail.read ? 'Marquer non lu' : 'Marquer lu' }}
              </button>
              <button type="button" class="px-3 py-1 text-sm rounded-lg border border-gray-300 hover:bg-gray-50 disabled:opacity-50" :disabled="acting" data-testid="mailbox-archive" @click="moveMessage('archive')">Archiver</button>
              <button type="button" class="px-3 py-1 text-sm rounded-lg border border-gray-300 hover:bg-gray-50 disabled:opacity-50" :disabled="acting" data-testid="mailbox-move-open" @click="openMove">Déplacer…</button>
              <button type="button" class="px-3 py-1 text-sm rounded-lg border border-red-300 text-red-700 hover:bg-red-50 disabled:opacity-50" :disabled="acting" data-testid="mailbox-trash" @click="askTrash">Supprimer</button>
            </div>
            <div v-if="confirmTrash" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900" role="alertdialog" aria-label="Confirmer la suppression" data-testid="mailbox-trash-confirm">
              L'e-mail sera placé dans la corbeille de la boîte (récupérable depuis le webmail) et retiré d'activibe.
              <div class="mt-2 flex gap-2">
                <button type="button" class="px-3 py-1 text-sm rounded-lg bg-red-600 text-white hover:bg-red-700 disabled:opacity-50" :disabled="acting" data-testid="mailbox-trash-yes" @click="moveMessage('trash')">Mettre à la corbeille</button>
                <button type="button" class="px-3 py-1 text-sm rounded-lg border border-gray-300 bg-white" @click="confirmTrash = false">Annuler</button>
              </div>
            </div>
            <div v-if="moveOpen" class="flex flex-wrap items-center gap-2 text-sm" data-testid="mailbox-move">
              <select v-model="moveTarget" class="rounded-lg border border-gray-300 px-2 py-1 text-sm" data-testid="mailbox-move-folder">
                <option value="" disabled>{{ foldersLoading ? 'Chargement des dossiers…' : 'Choisir un dossier' }}</option>
                <option v-for="f in movableFolders" :key="f.path" :value="f.path">{{ f.name }}</option>
              </select>
              <button type="button" class="px-3 py-1 rounded-lg border border-gray-300 hover:bg-gray-50 disabled:opacity-50" :disabled="!moveTarget || acting" data-testid="mailbox-move-go" @click="moveMessage('move')">Déplacer</button>
              <button type="button" class="text-gray-600 underline" @click="moveOpen = false">Annuler</button>
            </div>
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
            <MailboxWorkflowPanel :key="detail.id" :message="detail" @updated="onWorkflowUpdated" />
            <section v-if="detail.sent?.length" class="text-sm" data-testid="mailbox-sent-log">
              <h3 class="font-semibold text-gray-800 mb-1">Envoyé depuis activibe</h3>
              <ul class="space-y-1 text-gray-700">
                <li v-for="s in detail.sent" :key="s.id">
                  {{ s.kind_label }} à {{ mailAddressList(s.to) }} — {{ longMailDate(s.sent_at) }}<template v-if="s.sent_by">, par {{ s.sent_by.name }}</template>
                  <span v-if="!s.copied_to_sent" class="text-amber-700"> (copie dans « Envoyés » non déposée)</span>
                </li>
              </ul>
            </section>
          </div>
        </section>
      </div>
    </template>

    <MailboxComposer
      v-if="composer && mailbox"
      :kind="composer.kind"
      :source-id="composer.sourceId"
      :from-address="mailbox.email_address"
      :signature-html="mailbox.signature_html"
      @close="composer = null"
      @sent="onSent"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import MailboxComposer from '~/components/club/MailboxComposer.vue'
import MailboxWorkflowPanel from '~/components/club/MailboxWorkflowPanel.vue'
import {
  MAIL_STATUS_OPTIONS,
  buildMailSrcdoc,
  formatMailSize,
  longMailDate,
  mailAddressLabel,
  mailAddressList,
  mailboxErrorMessage,
  mailSenderName,
  mailStatusLabel,
  refreshMailboxCounters,
  shortMailDate,
  type ClubMailbox,
  type ComposeKind,
  type MailboxCounters,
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
const statusFilter = ref('')
const assignedFilter = ref('')
const linkedOnly = ref(false)
const counters = ref<MailboxCounters | null>(null)
const listLoading = ref(false)

const acting = ref(false)
const confirmTrash = ref(false)
const moveOpen = ref(false)
const moveTarget = ref('')
const folders = ref<{ path: string; name: string; role: string | null }[]>([])
const foldersLoading = ref(false)
const composer = ref<{ kind: ComposeKind; sourceId: number | null } | null>(null)

const openId = ref<number | null>(null)
const detail = ref<MailDetail | null>(null)
const detailLoading = ref(false)
const showImages = ref(false)
const downloading = ref<number | null>(null)

const hasFilters = computed(() => !!(query.value || unreadOnly.value || statusFilter.value || assignedFilter.value || linkedOnly.value))
const movableFolders = computed(() => folders.value.filter(f => f.path.toUpperCase() !== 'INBOX'))
const counterChips = computed(() => {
  const c = counters.value
  if (!c) return []
  const chip = (key: string, label: string, count: number, active: boolean, apply: () => void) => ({ key, label, count, active, apply })
  return [
    chip('todo', 'À traiter', c.todo, statusFilter.value === 'todo' && !assignedFilter.value, () => setFilter({ status: 'todo' })),
    chip('in_progress', 'En cours', c.in_progress, statusFilter.value === 'in_progress', () => setFilter({ status: 'in_progress' })),
    chip('mine', 'Pour moi', c.assigned_to_me, assignedFilter.value === 'me', () => setFilter({ assigned: 'me', status: 'open' })),
    chip('unread', 'Non lus', c.unread, unreadOnly.value, () => setFilter({ unread: true })),
  ]
})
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
    if (statusFilter.value) params.status = statusFilter.value
    if (assignedFilter.value) params.assigned = assignedFilter.value
    if (linkedOnly.value) params.linked = 1
    const res = await api().get('/club/mailbox/messages', { params })
    const data = res.data?.data ?? {}
    messages.value = data.messages ?? []
    total.value = data.total ?? 0
    perPage.value = data.per_page ?? 25
    unreadCount.value = data.unread_count ?? 0
    counters.value = data.counters ?? null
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
    if (mailbox.value) {
      await loadMessages()
      // Lien d'une notification (« un e-mail vous est attribué ») : ouvre l'e-mail visé.
      const target = Number(useRoute().query.message)
      if (Number.isInteger(target) && target > 0) {
        open(messages.value.find(m => m.id === target) ?? ({ id: target, read: true } as MailSummary))
      }
    }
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

function applyFilters() {
  page.value = 1
  close()
  loadMessages()
}

/** Raccourci depuis une pastille : remplace les filtres, un second clic les retire. */
function setFilter(f: { status?: string; assigned?: string; unread?: boolean }) {
  const same = (f.status ?? '') === statusFilter.value && (f.assigned ?? '') === assignedFilter.value && !!f.unread === unreadOnly.value
  statusFilter.value = same ? '' : (f.status ?? '')
  assignedFilter.value = same ? '' : (f.assigned ?? '')
  unreadOnly.value = same ? false : !!f.unread
  linkedOnly.value = false
  applyFilters()
}

function statusClass(status?: string) {
  return ({
    todo: 'bg-amber-100 text-amber-900',
    in_progress: 'bg-sky-100 text-sky-900',
    done: 'bg-emerald-100 text-emerald-900',
  } as Record<string, string>)[status ?? 'todo'] ?? 'bg-gray-100 text-gray-700'
}

function summaryOf(id: number) {
  return messages.value.find(m => m.id === id)
}

function onWorkflowUpdated(updated: MailDetail) {
  detail.value = updated
  const row = summaryOf(updated.id)
  if (row) {
    Object.assign(row, {
      status: updated.status,
      status_label: updated.status_label,
      assigned_user: updated.assigned_user,
      has_note: updated.has_note,
      student: updated.student,
      lesson: updated.lesson,
      answered: updated.answered,
      read: updated.read,
    })
  }
  refreshCounters()
}

async function refreshCounters() {
  try {
    const res = await api().get('/club/mailbox/counters')
    const fresh = res.data?.data?.counters
    if (fresh) {
      counters.value = fresh
      unreadCount.value = fresh.unread
    }
  } catch { /* la pastille se remettra à jour au prochain passage */ }
  refreshMailboxCounters()
}

async function markSeen(seen: boolean) {
  if (!detail.value || acting.value) return
  acting.value = true
  notice.value = ''
  try {
    const res = await api().post(`/club/mailbox/messages/${detail.value.id}/seen`, { seen })
    detail.value.read = !!res.data?.data?.read
    const row = summaryOf(detail.value.id)
    if (row) row.read = detail.value.read
    notice.value = res.data?.message ?? ''
    await refreshCounters()
  } catch (e: any) {
    await actionFailed(e, 'La boîte n\'a pas pu être mise à jour.')
  } finally {
    acting.value = false
  }
}

function askTrash() {
  confirmTrash.value = true
  moveOpen.value = false
}

async function openMove() {
  moveOpen.value = true
  confirmTrash.value = false
  moveTarget.value = ''
  if (folders.value.length) return
  foldersLoading.value = true
  try {
    const res = await api().get('/club/mailbox/folders')
    folders.value = res.data?.data?.folders ?? []
  } catch (e: any) {
    notice.value = mailboxErrorMessage(e, 'Les dossiers de la boîte n\'ont pas pu être lus.')
    moveOpen.value = false
  } finally {
    foldersLoading.value = false
  }
}

async function moveMessage(action: 'archive' | 'trash' | 'move') {
  if (!detail.value || acting.value) return
  const id = detail.value.id
  acting.value = true
  notice.value = ''
  try {
    const body = action === 'move' ? { folder: moveTarget.value } : {}
    const res = await api().post(`/club/mailbox/messages/${id}/${action}`, body)
    notice.value = res.data?.message ?? 'E-mail déplacé.'
    removeFromList(id)
    await refreshCounters()
  } catch (e: any) {
    await actionFailed(e, 'L\'e-mail n\'a pas pu être déplacé.')
  } finally {
    acting.value = false
    confirmTrash.value = false
    moveOpen.value = false
  }
}

function removeFromList(id: number) {
  messages.value = messages.value.filter(m => m.id !== id)
  total.value = Math.max(0, total.value - 1)
  if (openId.value === id) close()
}

/** 404 : l'e-mail n'est plus dans la boîte, sa copie vient d'être retirée par le serveur. */
async function actionFailed(e: any, fallback: string) {
  notice.value = mailboxErrorMessage(e, fallback)
  if (e?.response?.status === 404 && detail.value) {
    removeFromList(detail.value.id)
    await refreshCounters()
  }
}

function compose(kind: ComposeKind) {
  composer.value = { kind, sourceId: kind === 'new' ? null : (detail.value?.id ?? null) }
}

async function onSent(payload: { message: string }) {
  const sourceId = composer.value?.sourceId ?? null
  composer.value = null
  notice.value = payload.message
  if (sourceId && openId.value === sourceId) {
    try {
      const res = await api().get(`/club/mailbox/messages/${sourceId}`)
      if (res.data?.data) onWorkflowUpdated(res.data.data)
    } catch { /* envoi réussi : la vue se mettra à jour au rechargement */ }
  } else {
    await refreshCounters()
  }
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
  confirmTrash.value = false
  moveOpen.value = false
  showImages.value = false
  detailLoading.value = true
  try {
    const res = await api().get(`/club/mailbox/messages/${m.id}`)
    detail.value = res.data?.data ?? null
    if (!m.read) {
      m.read = true
      unreadCount.value = Math.max(0, unreadCount.value - 1)
      if (counters.value) counters.value.unread = Math.max(0, counters.value.unread - 1)
      refreshMailboxCounters()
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
  confirmTrash.value = false
  moveOpen.value = false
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
