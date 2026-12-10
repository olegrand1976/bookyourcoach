<template>
  <div class="bg-white rounded-lg shadow p-4 sm:p-6" data-testid="teacher-prestation-reports">
    <h2 class="text-base md:text-lg font-semibold text-gray-900">Rapports de prestations reçus</h2>
    <p class="text-sm text-gray-600 mt-1">
      Relevés envoyés par vos clubs pour contrôle. En cas d'erreur, signalez-la au club concerné.
    </p>

    <p v-if="loading" class="mt-4 text-sm text-gray-500">Chargement…</p>
    <p v-else-if="error" class="mt-4 text-sm text-red-700">{{ error }}</p>
    <p v-else-if="!reports.length" class="mt-4 text-sm text-gray-500">Aucun rapport reçu pour l'instant.</p>
    <ul v-else class="mt-4 divide-y divide-gray-100">
      <li
        v-for="report in reports"
        :key="report.id"
        class="py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
        data-testid="teacher-prestation-report"
      >
        <div class="min-w-0">
          <p class="text-sm font-medium text-gray-900">
            {{ monthLabel(report) }} — {{ report.club_name || 'Club' }}
          </p>
          <p class="text-xs text-gray-600">
            Reçu le {{ formatPayrollDateTime(report.sent_at) }} · {{ prestationVersionLabel(report.version) }}
            <template v-if="report.total_a_payer !== null"> · {{ formatEuro(report.total_a_payer) }}</template>
            <template v-if="report.deadline"> · {{ prestationDeadlineLabel(report.deadline) }}</template>
          </p>
        </div>
        <button
          type="button"
          class="min-h-[44px] px-4 py-2 text-sm rounded-lg border border-blue-300 text-blue-700 hover:bg-blue-50 disabled:opacity-50"
          :disabled="downloadingId === report.id"
          @click="download(report)"
        >
          {{ downloadingId === report.id ? 'Préparation…' : 'Télécharger (.xlsx)' }}
        </button>
      </li>
    </ul>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { formatPayrollDateTime } from '@/utils/payrollPeriod'
import {
  blobErrorMessage,
  prestationDeadlineLabel,
  prestationVersionLabel,
  saveBlob,
  type PrestationVersion,
} from '@/utils/payrollPrestationReports'

interface ReceivedReport {
  id: number
  club_name: string | null
  year: number
  month: number
  version: PrestationVersion
  deadline: string | null
  total_a_payer: number | null
  file_name: string | null
  sent_at: string | null
}

const MONTHS = [
  'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
  'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre',
]

const { $api } = useNuxtApp()
const reports = ref<ReceivedReport[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const downloadingId = ref<number | null>(null)

const monthLabel = (r: ReceivedReport) => {
  const name = MONTHS[r.month - 1] ?? String(r.month)
  return `${name.charAt(0).toUpperCase()}${name.slice(1)} ${r.year}`
}
const formatEuro = (value: number) =>
  new Intl.NumberFormat('fr-BE', { style: 'currency', currency: 'EUR' }).format(Number(value) || 0)

async function load() {
  loading.value = true
  error.value = null
  try {
    const response = await $api.get('/teacher/prestation-reports')
    reports.value = Array.isArray(response.data?.data) ? response.data.data : []
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Impossible de charger vos rapports'
  } finally {
    loading.value = false
  }
}

async function download(report: ReceivedReport) {
  downloadingId.value = report.id
  try {
    const response = await $api.get(`/teacher/prestation-reports/${report.id}/download`, { responseType: 'blob' })
    saveBlob(
      response.data,
      report.file_name || 'prestations.xlsx',
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    )
  } catch (err: any) {
    error.value = await blobErrorMessage(err, 'Téléchargement impossible')
  } finally {
    downloadingId.value = null
  }
}

onMounted(load)
</script>
