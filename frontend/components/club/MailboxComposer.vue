<template>
  <!--
    Rédaction par la boîte commune du club (messagerie miroir, lot 3) : nouveau message, réponse,
    réponse à tous, transfert. Envoyé depuis l'adresse de la boîte ; destinataires proposés par le
    serveur (jamais l'adresse de la boîte, aucun tiers ajouté) ; signature du club et citation de
    l'original ajoutées par le serveur ; pièces jointes bornées.
  -->
  <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/40 p-0 sm:p-4" role="dialog" aria-modal="true" :aria-label="title" data-testid="mailbox-composer">
    <form class="w-full sm:max-w-2xl max-h-[95vh] overflow-y-auto rounded-t-xl sm:rounded-xl bg-white shadow-xl p-5 space-y-3" @submit.prevent="send">
      <div class="flex items-start justify-between gap-3">
        <div>
          <h2 class="text-lg font-semibold text-gray-900">{{ title }}</h2>
          <p class="text-xs text-gray-600">Envoyé depuis <strong>{{ fromAddress }}</strong>, copie déposée dans « Envoyés » de la boîte.</p>
        </div>
        <button type="button" class="text-gray-500 hover:text-gray-800 text-xl leading-none" aria-label="Fermer" :disabled="sending" @click="$emit('close')">×</button>
      </div>

      <p v-if="loadingDraft" class="text-sm text-gray-500">Préparation…</p>

      <label class="block">
        <span class="block text-sm text-gray-700 mb-1">À</span>
        <input v-model="to" type="text" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" placeholder="adresse@exemple.be, autre@exemple.be" data-testid="composer-to">
      </label>
      <label class="block">
        <span class="block text-sm text-gray-700 mb-1">Cc <span class="text-gray-500">(facultatif)</span></span>
        <input v-model="cc" type="text" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" data-testid="composer-cc">
      </label>
      <label class="block">
        <span class="block text-sm text-gray-700 mb-1">Sujet</span>
        <input v-model="subject" type="text" required maxlength="500" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" data-testid="composer-subject">
      </label>

      <div>
        <span class="block text-sm text-gray-700 mb-1">Message</span>
        <MailboxRichEditor v-model="body" :disabled="sending" />
        <p class="text-xs text-gray-500 mt-1">
          <template v-if="signatureHtml">La signature du club est ajoutée sous votre texte. </template>
          <template v-if="kind !== 'new'">Le message d'origine est cité en dessous.</template>
        </p>
      </div>

      <div>
        <label class="block text-sm text-gray-700 mb-1" for="composer-files">Pièces jointes</label>
        <input id="composer-files" type="file" multiple class="block w-full text-sm" data-testid="composer-files" @change="onFiles">
        <ul v-if="files.length" class="mt-1 text-xs text-gray-600">
          <li v-for="f in files" :key="f.name + f.size">📎 {{ f.name }} ({{ formatMailSize(f.size) }})</li>
        </ul>
        <label v-if="kind === 'forward' && hasOriginalAttachments" class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
          <input v-model="includeAttachments" type="checkbox" data-testid="composer-include-attachments">
          Joindre les pièces de l'e-mail d'origine
        </label>
      </div>

      <label v-if="kind === 'reply' || kind === 'reply_all'" class="inline-flex items-center gap-2 text-sm text-gray-700">
        <input v-model="markDone" type="checkbox" data-testid="composer-mark-done">
        Marquer l'e-mail comme « Traité » après l'envoi
      </label>

      <p v-if="error" class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2" role="alert" data-testid="composer-error">{{ error }}</p>

      <div class="flex justify-end gap-2">
        <button type="button" class="px-4 py-2 text-sm rounded-lg border border-gray-300 bg-white hover:bg-gray-50" :disabled="sending" @click="$emit('close')">Annuler</button>
        <button type="submit" class="px-4 py-2 text-sm font-medium text-white rounded-lg bg-blue-600 hover:bg-blue-700 disabled:opacity-50" :disabled="sending || loadingDraft" data-testid="composer-send">
          {{ sending ? 'Envoi…' : 'Envoyer' }}
        </button>
      </div>
    </form>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import MailboxRichEditor from '~/components/club/MailboxRichEditor.vue'
import {
  formatMailSize,
  invalidRecipients,
  mailboxErrorMessage,
  parseRecipients,
  recipientsToText,
  type ComposeKind,
} from '~/composables/useClubMailbox'

const props = withDefaults(defineProps<{
  kind: ComposeKind
  sourceId?: number | null
  fromAddress: string
  signatureHtml?: string | null
  maxTotalBytes?: number
}>(), { sourceId: null, signatureHtml: null, maxTotalBytes: 15 * 1024 * 1024 })

const emit = defineEmits<{
  (e: 'close'): void
  (e: 'sent', payload: { message: string; data: any }): void
}>()

const to = ref('')
const cc = ref('')
const subject = ref('')
const body = ref('')
const files = ref<File[]>([])
const includeAttachments = ref(true)
const hasOriginalAttachments = ref(false)
const markDone = ref(true)
const sending = ref(false)
const loadingDraft = ref(false)
const error = ref('')

const title = computed(() => ({
  new: 'Nouveau message',
  reply: 'Répondre',
  reply_all: 'Répondre à tous',
  forward: 'Transférer',
}[props.kind]))

function api() {
  return useNuxtApp().$api
}

function onFiles(event: Event) {
  const input = event.target as HTMLInputElement
  files.value = Array.from(input.files ?? [])
}

async function loadDraft() {
  if (props.kind === 'new' || !props.sourceId) return
  loadingDraft.value = true
  try {
    const res = await api().get(`/club/mailbox/messages/${props.sourceId}/draft`, { params: { kind: props.kind } })
    const draft = res.data?.data ?? {}
    to.value = recipientsToText(draft.to)
    cc.value = recipientsToText(draft.cc)
    subject.value = draft.subject ?? ''
    hasOriginalAttachments.value = !!draft.has_attachments
  } catch (e: any) {
    error.value = mailboxErrorMessage(e, 'Impossible de préparer la réponse.')
  } finally {
    loadingDraft.value = false
  }
}

async function send() {
  if (sending.value) return
  error.value = ''
  const toList = parseRecipients(to.value)
  const ccList = parseRecipients(cc.value)
  const invalid = invalidRecipients([...toList, ...ccList])
  if (!toList.length) {
    error.value = 'Indiquez au moins un destinataire.'
    return
  }
  if (invalid.length) {
    error.value = `Adresse invalide : ${invalid.join(', ')}`
    return
  }
  const total = files.value.reduce((sum, f) => sum + f.size, 0)
  if (total > props.maxTotalBytes) {
    error.value = `Pièces jointes trop lourdes : ${Math.round(props.maxTotalBytes / 1048576)} Mo au plus par message.`
    return
  }

  const form = new FormData()
  form.append('kind', props.kind)
  if (props.sourceId) form.append('source_message_id', String(props.sourceId))
  toList.forEach(e => form.append('to[]', e))
  ccList.forEach(e => form.append('cc[]', e))
  form.append('subject', subject.value.trim())
  form.append('body_html', body.value)
  form.append('quote', '1')
  form.append('include_attachments', includeAttachments.value ? '1' : '0')
  form.append('mark_done', (props.kind === 'reply' || props.kind === 'reply_all') && markDone.value ? '1' : '0')
  files.value.forEach(f => form.append('attachments[]', f))

  sending.value = true
  try {
    // En-tête explicite : sinon le client API enverrait le formulaire en JSON (fichiers perdus).
    const res = await api().post('/club/mailbox/send', form, { headers: { 'Content-Type': 'multipart/form-data' } })
    emit('sent', { message: res.data?.message ?? 'Message envoyé.', data: res.data?.data })
  } catch (e: any) {
    error.value = mailboxErrorMessage(e, 'L\'envoi a échoué.')
  } finally {
    sending.value = false
  }
}

onMounted(loadDraft)
</script>
