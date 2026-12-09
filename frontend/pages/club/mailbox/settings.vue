<template>
  <!--
    Réglages de la boîte e-mail commune du club (messagerie miroir, lot 1, docs/SPEC_MESSAGERIE_MIROIR.md).
    Connexion : la connexion est testée avant d'être enregistrée ; le mot de passe de la boîte est chiffré
    et n'est jamais réaffiché. Connecter et déconnecter demandent le mot de passe du compte ou un code 2FA.
    Déconnecter efface la copie des e-mails dans activibe (pas dans la boîte).
  -->
  <div class="max-w-3xl mx-auto px-4 py-6">
    <NuxtLink to="/club/mailbox" class="text-sm text-blue-600 hover:text-blue-800">← Boîte e-mail</NuxtLink>
    <h1 class="text-2xl font-bold text-gray-900 mt-1">Réglages de la boîte e-mail</h1>
    <p class="text-sm text-gray-600 mt-1 mb-6">
      La boîte commune du club (par exemple info@…) est recopiée en lecture dans activibe. Réservé aux responsables du club.
    </p>

    <div v-if="loading" class="text-sm text-gray-500 py-8">Chargement…</div>
    <div v-else-if="loadError" class="text-sm text-red-700 bg-red-50 rounded-lg p-4" role="alert" data-testid="mailbox-settings-error">{{ loadError }}</div>

    <template v-else>
      <p v-if="success" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900" role="status" data-testid="mailbox-settings-success">{{ success }}</p>

      <section v-if="mailbox" class="mb-6 rounded-lg border border-gray-200 bg-white p-5" data-testid="mailbox-current">
        <h2 class="text-base font-semibold text-gray-900 mb-3">Boîte connectée</h2>
        <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 text-sm">
          <dt class="text-gray-500">Adresse</dt><dd class="break-words">{{ mailbox.email_address }}</dd>
          <dt class="text-gray-500">Serveur</dt><dd>{{ mailbox.imap_host }}:{{ mailbox.imap_port }} (IMAP, SSL/TLS)</dd>
          <dt class="text-gray-500">État</dt>
          <dd>
            <span class="inline-block w-2 h-2 rounded-full mr-1" :class="statusDot" aria-hidden="true" />
            <span data-testid="mailbox-status">{{ mailbox.status_label }}</span>
          </dd>
          <template v-if="mailbox.status === 'error' && mailbox.last_error">
            <dt class="text-gray-500">Dernière erreur</dt><dd class="text-amber-800" data-testid="mailbox-last-error">{{ mailbox.last_error }}</dd>
          </template>
          <dt class="text-gray-500">Dernière synchro</dt><dd>{{ longMailDate(mailbox.last_synced_at) }}</dd>
          <dt v-if="mailbox.messages_count != null" class="text-gray-500">E-mails copiés</dt><dd v-if="mailbox.messages_count != null">{{ mailbox.messages_count }}</dd>
        </dl>
      </section>

      <form class="mb-6 rounded-lg border border-gray-200 bg-white p-5 space-y-4" data-testid="mailbox-connect-form" @submit.prevent="connect">
        <h2 class="text-base font-semibold text-gray-900">{{ mailbox ? 'Modifier la connexion' : 'Connecter la boîte commune' }}</h2>
        <p class="text-xs text-gray-600">
          Boîte OVH : l'identifiant est l'adresse complète et le mot de passe celui de la boîte. La connexion est vérifiée avant
          d'être enregistrée. Changer d'adresse efface la copie de l'ancienne boîte.
        </p>
        <label class="block">
          <span class="block text-sm text-gray-700 mb-1">Adresse de la boîte</span>
          <input v-model="form.email_address" type="email" required maxlength="320" autocomplete="off" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" data-testid="mailbox-email">
        </label>
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem]">
          <label class="block">
            <span class="block text-sm text-gray-700 mb-1">Serveur IMAP</span>
            <select v-model="form.imap_host" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" data-testid="mailbox-host">
              <option v-for="h in allowedHosts" :key="h" :value="h">{{ h }}</option>
            </select>
          </label>
          <label class="block">
            <span class="block text-sm text-gray-700 mb-1">Port</span>
            <input v-model.number="form.imap_port" type="number" min="1" max="65535" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" data-testid="mailbox-port">
          </label>
        </div>
        <label class="block">
          <span class="block text-sm text-gray-700 mb-1">Identifiant <span class="text-gray-500">(vide : l'adresse de la boîte)</span></span>
          <input v-model="form.username" type="text" maxlength="320" autocomplete="off" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" data-testid="mailbox-username">
        </label>
        <label class="block">
          <span class="block text-sm text-gray-700 mb-1">Mot de passe de la boîte</span>
          <input v-model="form.mailbox_password" type="password" required maxlength="255" autocomplete="new-password" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" data-testid="mailbox-password">
          <span class="block text-xs text-gray-500 mt-1">Chiffré dans activibe et jamais réaffiché.</span>
        </label>

        <MailboxConfirmFields v-model="connectConfirmation" id-prefix="mailbox-connect" :disabled="connecting" />

        <p v-if="connectError" class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2" role="alert" data-testid="mailbox-connect-error">{{ connectError }}</p>

        <div class="flex justify-end">
          <button
            type="submit"
            class="px-4 py-2 text-sm font-medium text-white rounded-lg bg-blue-600 hover:bg-blue-700 disabled:opacity-50"
            :disabled="!canConnect || connecting"
            data-testid="mailbox-connect"
          >
            {{ connecting ? 'Vérification de la connexion…' : (mailbox ? 'Tester et enregistrer' : 'Tester et connecter') }}
          </button>
        </div>
      </form>

      <section v-if="mailbox" class="mb-6 rounded-lg border border-red-200 bg-white p-5 space-y-4" data-testid="mailbox-disconnect-section">
        <h2 class="text-base font-semibold text-gray-900">Déconnecter la boîte</h2>
        <p class="text-sm text-gray-700">
          La copie des e-mails est effacée d'activibe et le mot de passe oublié. Les e-mails restent dans la boîte.
        </p>
        <MailboxConfirmFields v-model="disconnectConfirmation" id-prefix="mailbox-disconnect" :disabled="disconnecting" />
        <p v-if="disconnectError" class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2" role="alert" data-testid="mailbox-disconnect-error">{{ disconnectError }}</p>
        <div class="flex justify-end">
          <button
            type="button"
            class="px-4 py-2 text-sm font-medium text-white rounded-lg bg-red-600 hover:bg-red-700 disabled:opacity-50"
            :disabled="!canDisconnect || disconnecting"
            data-testid="mailbox-disconnect"
            @click="disconnect"
          >
            {{ disconnecting ? 'Déconnexion…' : 'Déconnecter et effacer la copie' }}
          </button>
        </div>
      </section>

      <section class="rounded-lg border border-gray-200 bg-gray-50 p-5 text-xs text-gray-600 space-y-1" data-testid="mailbox-privacy">
        <h2 class="text-sm font-semibold text-gray-800">Données personnelles</h2>
        <p>Seuls les responsables du club voient la boîte. Première synchronisation : les e-mails des {{ defaults.initial_days }} derniers jours.</p>
        <p>
          La copie ne garde que les e-mails des {{ defaults.retention_days }} derniers jours ; un e-mail supprimé ou déplacé dans la boîte
          disparaît aussi de la copie. Les pièces jointes ne sont pas copiées : elles sont lues dans la boîte à chaque téléchargement.
        </p>
      </section>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import MailboxConfirmFields from '~/components/club/MailboxConfirmFields.vue'
import {
  isMailboxConfirmationComplete,
  longMailDate,
  mailboxConfirmationFields,
  mailboxErrorMessage,
  type ClubMailbox,
  type MailboxConfirmation,
  type MailboxDefaults,
} from '~/composables/useClubMailbox'

definePageMeta({
  middleware: ['auth'],
})

const loading = ref(true)
const loadError = ref('')
const success = ref('')
const mailbox = ref<ClubMailbox | null>(null)
const defaults = ref<MailboxDefaults>({
  imap_host: 'ssl0.ovh.net',
  imap_port: 993,
  allowed_hosts: ['ssl0.ovh.net'],
  initial_days: 30,
  retention_days: 90,
})

const form = reactive({ email_address: '', imap_host: 'ssl0.ovh.net', imap_port: 993, username: '', mailbox_password: '' })
const connectConfirmation = ref<MailboxConfirmation>({ method: 'password', password: '' })
const disconnectConfirmation = ref<MailboxConfirmation>({ method: 'password', password: '' })
const connecting = ref(false)
const disconnecting = ref(false)
const connectError = ref('')
const disconnectError = ref('')

const allowedHosts = computed(() => (defaults.value.allowed_hosts.length ? defaults.value.allowed_hosts : [defaults.value.imap_host]))
const canConnect = computed(() =>
  form.email_address.trim() !== '' && form.mailbox_password !== '' && isMailboxConfirmationComplete(connectConfirmation.value))
const canDisconnect = computed(() => isMailboxConfirmationComplete(disconnectConfirmation.value))
const statusDot = computed(() => ({
  connected: 'bg-emerald-600',
  error: 'bg-amber-500',
  never_synced: 'bg-gray-400',
}[mailbox.value?.status ?? 'never_synced']))

function api() {
  return useNuxtApp().$api
}

function fillForm() {
  form.email_address = mailbox.value?.email_address ?? ''
  form.imap_host = mailbox.value?.imap_host ?? defaults.value.imap_host
  form.imap_port = mailbox.value?.imap_port ?? defaults.value.imap_port
  form.username = mailbox.value && mailbox.value.username !== mailbox.value.email_address ? mailbox.value.username : ''
  form.mailbox_password = ''
}

// Rechargement après une action : sans repasser par « Chargement… », le formulaire reste en place.
async function load(initial = false) {
  if (initial) loading.value = true
  loadError.value = ''
  try {
    const res = await api().get('/club/mailbox')
    mailbox.value = res.data?.data?.mailbox ?? null
    if (res.data?.data?.defaults) defaults.value = res.data.data.defaults
    fillForm()
  } catch (e: any) {
    loadError.value = mailboxErrorMessage(e, 'Impossible de charger les réglages de la boîte.')
  } finally {
    loading.value = false
  }
}

async function connect() {
  if (!canConnect.value || connecting.value) return
  connecting.value = true
  connectError.value = ''
  success.value = ''
  try {
    const res = await api().post('/club/mailbox', {
      email_address: form.email_address.trim(),
      imap_host: form.imap_host,
      imap_port: form.imap_port,
      username: form.username.trim() || null,
      mailbox_password: form.mailbox_password,
      ...mailboxConfirmationFields(connectConfirmation.value),
    })
    success.value = res.data?.message ?? 'Boîte connectée.'
    await load()
  } catch (e: any) {
    connectError.value = mailboxErrorMessage(e, 'La connexion à la boîte a échoué.')
  } finally {
    // Les secrets ne survivent pas à la tentative, réussie ou non.
    form.mailbox_password = ''
    connectConfirmation.value = connectConfirmation.value.method === 'password'
      ? { method: 'password', password: '' }
      : { method: 'totp', code: '' }
    connecting.value = false
  }
}

async function disconnect() {
  if (!canDisconnect.value || disconnecting.value) return
  disconnecting.value = true
  disconnectError.value = ''
  success.value = ''
  try {
    const res = await api().post('/club/mailbox/disconnect', mailboxConfirmationFields(disconnectConfirmation.value))
    success.value = res.data?.message ?? 'Boîte déconnectée.'
    await load()
  } catch (e: any) {
    disconnectError.value = mailboxErrorMessage(e, 'La déconnexion a échoué.')
  } finally {
    disconnectConfirmation.value = disconnectConfirmation.value.method === 'password'
      ? { method: 'password', password: '' }
      : { method: 'totp', code: '' }
    disconnecting.value = false
  }
}

onMounted(() => load(true))
</script>
