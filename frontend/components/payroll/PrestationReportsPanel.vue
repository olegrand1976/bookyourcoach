<template>
  <div class="bg-white rounded-lg shadow p-4 border-l-4 border-sky-500" data-testid="prestation-reports-panel">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-0">
        <h3 class="text-base font-semibold text-gray-900">Rapports de prestations à contrôler</h3>
        <p class="text-xs text-gray-600 mt-1">
          Un fichier Excel par enseignant (cours, attentes, total du mois), à télécharger ou à envoyer par e-mail pour
          contrôle.
          <template v-if="version === 'validated'">Mois validé : les fichiers reprennent les montants figés.</template>
          <template v-else-if="isCurrentMonth">
            Mois en cours : fichiers <strong>provisoires</strong>, les cours confirmés à venir du mois sont déjà comptés.
          </template>
          <template v-else>Mois non validé : fichiers <strong>provisoires</strong>.</template>
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button
          type="button"
          class="px-3 py-2 text-sm rounded-lg border border-sky-300 text-sky-800 hover:bg-sky-50 disabled:opacity-50"
          :disabled="!rows.length || zipLoading"
          data-testid="prestation-download-all"
          @click="downloadAll"
        >
          {{ zipLoading ? 'Préparation…' : 'Tout télécharger (.zip)' }}
        </button>
        <button
          type="button"
          class="px-3 py-2 text-sm font-medium rounded-lg bg-sky-600 text-white hover:bg-sky-700 disabled:opacity-50"
          :disabled="!rows.length || sending"
          data-testid="prestation-send-open"
          @click="openConfirm(selectedIds)"
        >
          {{ selectedIds.length ? `Envoyer à la sélection (${selectedIds.length})` : 'Envoyer les rapports à contrôler' }}
        </button>
      </div>
    </div>

    <p v-if="loading" class="mt-3 text-sm text-gray-500">Chargement des enseignants…</p>
    <p v-else-if="loadError" class="mt-3 text-sm text-red-700">{{ loadError }}</p>
    <p v-else-if="!rows.length" class="mt-3 text-sm text-gray-500">Aucun enseignant payé ce mois-ci.</p>
    <div v-else class="overflow-x-auto mt-3">
      <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50">
          <tr>
            <th class="px-3 py-2 text-left">
              <input
                type="checkbox"
                :checked="allSelected"
                aria-label="Tout sélectionner"
                @change="toggleAll(($event.target as HTMLInputElement).checked)"
              />
            </th>
            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Enseignant</th>
            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">E-mail</th>
            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Envoi</th>
            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Fichier</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <tr v-for="row in rows" :key="row.teacher_id" data-testid="prestation-row">
            <td class="px-3 py-2">
              <input v-model="selectedIds" type="checkbox" :value="row.teacher_id" :aria-label="`Sélectionner ${row.name}`" />
            </td>
            <td class="px-3 py-2 text-gray-900">{{ row.name }}</td>
            <td class="px-3 py-2 text-right tabular-nums">{{ formatEuro(row.total_a_payer) }}</td>
            <td class="px-3 py-2">
              <span v-if="row.email_valid" class="text-gray-700">{{ row.email }}</span>
              <span v-else class="text-amber-700 font-medium" data-testid="prestation-no-email">Pas d'adresse valide</span>
            </td>
            <td class="px-3 py-2">
              <span
                :class="{
                  'text-emerald-700': status(row).tone === 'ok',
                  'text-red-700': status(row).tone === 'error',
                  'text-gray-500': status(row).tone === 'none' || status(row).tone === 'pending',
                }"
                :title="row.last_send?.error_message || ''"
                data-testid="prestation-status"
              >
                {{ status(row).label }}
              </span>
              <span v-if="row.last_sent?.deadline" class="block text-xs text-gray-500">
                {{ prestationDeadlineLabel(row.last_sent.deadline) }}
              </span>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              <button
                type="button"
                class="text-sky-700 hover:text-sky-900 underline disabled:opacity-50"
                :disabled="downloadingId === row.teacher_id"
                data-testid="prestation-download"
                @click="downloadOne(row)"
              >
                {{ downloadingId === row.teacher_id ? 'Préparation…' : 'Télécharger' }}
              </button>
              <button
                v-if="row.email_valid"
                type="button"
                class="ml-3 text-gray-700 hover:text-gray-900 underline"
                @click="openConfirm([row.teacher_id])"
              >
                {{ row.last_sent ? 'Renvoyer' : 'Envoyer' }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Confirmation avant envoi : destinataires, enseignants sans adresse, date limite facultative -->
    <div
      v-if="confirm"
      class="fixed inset-0 z-[60] overflow-y-auto"
      role="dialog"
      aria-modal="true"
      data-testid="prestation-send-confirm"
      @keydown.esc="closeConfirm"
    >
      <div class="flex min-h-screen items-center justify-center px-4 py-8">
        <div class="fixed inset-0 bg-black/50" aria-hidden="true" @click="closeConfirm" />
        <form class="relative w-full max-w-lg rounded-xl bg-white shadow-xl overflow-hidden" @submit.prevent="send">
          <div class="px-6 py-4 border-b bg-gradient-to-r from-sky-600 to-blue-700 text-white">
            <h2 class="text-lg font-bold">Envoyer les rapports à contrôler</h2>
            <p class="text-sm opacity-90 mt-0.5">{{ periodLabel }} — {{ prestationVersionLabel(version) }}</p>
          </div>
          <div class="p-6 space-y-4 text-sm">
            <p v-if="version !== 'validated'" class="rounded-lg bg-amber-50 border border-amber-300 p-3 text-amber-900">
              Ce mois n'est pas validé : les enseignants recevront un relevé <strong>provisoire</strong><template
                v-if="isCurrentMonth"
              >, qui compte déjà les cours confirmés à venir du mois</template>.
            </p>
            <div>
              <p class="font-medium text-gray-900">
                {{ confirm.recipients.length }} destinataire(s) :
              </p>
              <ul class="mt-1 max-h-40 overflow-y-auto divide-y divide-gray-100" data-testid="prestation-recipients">
                <li v-for="row in confirm.recipients" :key="row.teacher_id" class="py-1 flex justify-between gap-3">
                  <span>{{ row.name }}</span>
                  <span class="text-gray-500 truncate">{{ row.email }}</span>
                </li>
              </ul>
            </div>
            <div v-if="confirm.withoutEmail.length" data-testid="prestation-without-email">
              <p class="font-medium text-amber-800">
                Sans adresse e-mail valide, ne recevront rien ({{ confirm.withoutEmail.length }}) :
              </p>
              <p class="text-gray-700">{{ confirm.withoutEmail.map((r) => r.name).join(', ') }}</p>
              <p class="text-xs text-gray-500">Téléchargez leur fichier pour le leur remettre autrement.</p>
            </div>
            <div>
              <label for="prestation-deadline" class="block font-medium text-gray-700 mb-1">
                Erreur à signaler avant le (facultatif)
              </label>
              <input
                id="prestation-deadline"
                v-model="deadline"
                type="date"
                :min="today"
                class="rounded-lg border border-gray-300 px-3 py-2"
                :disabled="sending"
              />
            </div>
            <p v-if="progress" class="text-gray-600" data-testid="prestation-progress">{{ progress }}</p>
            <p v-if="sendError" class="text-red-700">{{ sendError }}</p>
          </div>
          <div class="px-6 py-4 bg-gray-50 flex justify-end gap-2">
            <button type="button" class="px-4 py-2 rounded-lg border border-gray-300" :disabled="sending" @click="closeConfirm">
              Annuler
            </button>
            <button
              type="submit"
              class="px-4 py-2 rounded-lg bg-sky-600 text-white font-medium hover:bg-sky-700 disabled:opacity-50"
              :disabled="sending || !confirm.recipients.length"
              data-testid="prestation-send-confirm-button"
            >
              {{ sending ? 'Envoi…' : `Envoyer (${confirm.recipients.length})` }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useToast } from '@/composables/useToast'
import {
  blobErrorMessage,
  chunkIds,
  prestationDeadlineLabel,
  prestationFileName,
  prestationSendStatus,
  prestationVersionLabel,
  saveBlob,
  splitPrestationRecipients,
  type PrestationTeacherRow,
  type PrestationVersion,
} from '@/utils/payrollPrestationReports'

const props = defineProps<{
  year: number
  month: number
  periodLabel: string
  /** Change quand le mois est validé ou dévalidé : la liste est rechargée. */
  refreshKey?: string | number | null
}>()

const { $api } = useNuxtApp()
const { success: showSuccess, error: showError } = useToast()

const rows = ref<PrestationTeacherRow[]>([])
const version = ref<PrestationVersion>('provisional')
const isCurrentMonth = ref(false)
const loading = ref(false)
const loadError = ref<string | null>(null)
const selectedIds = ref<number[]>([])
const downloadingId = ref<number | null>(null)
const zipLoading = ref(false)
const confirm = ref<{ recipients: PrestationTeacherRow[]; withoutEmail: PrestationTeacherRow[] } | null>(null)
const deadline = ref('')
const sending = ref(false)
const progress = ref('')
const sendError = ref('')
const now = new Date()
const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`

const base = computed(() => `/club/payroll/reports/${props.year}/${props.month}/prestations`)
const allSelected = computed(() => rows.value.length > 0 && selectedIds.value.length === rows.value.length)

const status = (row: PrestationTeacherRow) => prestationSendStatus(row)
const formatEuro = (value: number) =>
  new Intl.NumberFormat('fr-BE', { style: 'currency', currency: 'EUR' }).format(Number(value) || 0)

async function load() {
  loading.value = true
  loadError.value = null
  try {
    const response = await $api.get(base.value)
    const data = response.data?.data ?? {}
    rows.value = Array.isArray(data.teachers) ? data.teachers : []
    version.value = data.version === 'validated' ? 'validated' : 'provisional'
    isCurrentMonth.value = !!data.is_current_month
    selectedIds.value = selectedIds.value.filter((id) => rows.value.some((r) => r.teacher_id === id))
  } catch (err: any) {
    loadError.value = err?.response?.data?.message || 'Impossible de charger les rapports de prestations'
    rows.value = []
  } finally {
    loading.value = false
  }
}

function toggleAll(checked: boolean) {
  selectedIds.value = checked ? rows.value.map((r) => r.teacher_id) : []
}

async function downloadOne(row: PrestationTeacherRow) {
  downloadingId.value = row.teacher_id
  try {
    const response = await $api.get(`${base.value}/${row.teacher_id}/xlsx`, { responseType: 'blob' })
    saveBlob(
      response.data,
      prestationFileName(props.year, props.month, row.name),
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    )
  } catch (err: any) {
    showError(await blobErrorMessage(err, 'Téléchargement impossible'), 'Erreur')
  } finally {
    downloadingId.value = null
  }
}

async function downloadAll() {
  zipLoading.value = true
  try {
    const response = await $api.get(`${base.value}/zip`, { responseType: 'blob' })
    saveBlob(response.data, `prestations_${props.year}-${String(props.month).padStart(2, '0')}.zip`, 'application/zip')
  } catch (err: any) {
    showError(await blobErrorMessage(err, 'Téléchargement impossible'), 'Erreur')
  } finally {
    zipLoading.value = false
  }
}

function openConfirm(ids: number[]) {
  confirm.value = splitPrestationRecipients(rows.value, ids)
  progress.value = ''
  sendError.value = ''
}

function closeConfirm() {
  if (!sending.value) confirm.value = null
}

async function send() {
  if (!confirm.value?.recipients.length) return
  sending.value = true
  sendError.value = ''
  const batches = chunkIds(confirm.value.recipients.map((r) => r.teacher_id))
  let sent = 0
  let failed = 0
  try {
    for (const [index, ids] of batches.entries()) {
      progress.value = `Envoi ${index + 1}/${batches.length}…`
      const response = await $api.post(`${base.value}/send`, {
        teacher_ids: ids,
        deadline: deadline.value || null,
      })
      const sends = response.data?.data?.sends ?? []
      sent += sends.filter((s: any) => s.status !== 'failed').length
      failed += sends.filter((s: any) => s.status === 'failed').length
    }
    confirm.value = null
    selectedIds.value = []
    if (failed) {
      showError(`${sent} rapport(s) envoyé(s), ${failed} échec(s) : voir la colonne « Envoi ».`, 'Envoi incomplet')
    } else {
      showSuccess(`${sent} rapport(s) envoyé(s).`, 'Envoi')
    }
  } catch (err: any) {
    sendError.value = err?.response?.data?.message || "L'envoi a échoué"
  } finally {
    sending.value = false
    progress.value = ''
    await load()
  }
}

watch(
  () => [props.year, props.month, props.refreshKey],
  () => {
    selectedIds.value = []
    load()
  }
)
onMounted(load)
</script>
