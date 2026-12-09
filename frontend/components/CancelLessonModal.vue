<template>
  <div class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4" @click.self="closeModal">
    <div class="bg-white rounded-lg p-6 max-w-md w-full mx-4 max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between mb-4">
        <h3 class="text-lg font-semibold text-gray-900">Annuler le cours</h3>
        <button @click="closeModal" class="min-h-[44px] min-w-[44px] flex items-center justify-center text-gray-400 hover:text-gray-600" aria-label="Fermer">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>

      <!-- Infos cours -->
      <div class="mb-4 p-4 bg-gray-50 rounded-lg">
        <div class="space-y-2 text-sm">
          <div>
            <span class="font-medium text-gray-700">Type de cours:</span>
            <span class="ml-2 text-gray-900">{{ lesson?.course_type?.name || lesson?.courseType?.name || 'N/A' }}</span>
          </div>
          <div>
            <span class="font-medium text-gray-700">Date:</span>
            <span class="ml-2 text-gray-900">{{ formatFullDate(lesson?.start_time) }}</span>
          </div>
          <div>
            <span class="font-medium text-gray-700">Heure:</span>
            <span class="ml-2 text-gray-900">{{ formatTime(lesson?.start_time) }} - {{ formatTime(lesson?.end_time) }}</span>
          </div>
          <div v-if="lesson?.teacher">
            <span class="font-medium text-gray-700">Enseignant:</span>
            <span class="ml-2 text-gray-900">{{ lesson.teacher?.user?.name || lesson.teacher?.name || 'N/A' }}</span>
          </div>
        </div>
      </div>

      <!-- Annulation enregistrée : confirmation visible avant de fermer (sur téléphone, la liste est hors de vue) -->
      <div v-if="doneMessage" class="mb-4 p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-800" role="status" data-testid="cancel-done">
        {{ doneMessage }}
      </div>

      <template v-else>
      <div v-if="loadingPolicy" class="mb-4 p-3 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-600" data-testid="cancel-policy-loading">
        Vérification des conditions d'annulation…
      </div>

      <!-- Refus motivé (cours passé, déjà annulé…) -->
      <div v-else-if="refusalMessage" class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800" data-testid="cancel-refusal">
        {{ refusalMessage }}
      </div>

      <!-- Règle selon le délai du club ou de l'abonnement -->
      <template v-else>
        <div v-if="isCollectiveWithdrawal" class="mb-4 p-3 bg-blue-50 border border-blue-200 rounded-lg text-sm text-blue-800">
          Cours collectif : seule votre participation sera annulée, le cours est maintenu pour les autres participants.
        </div>
        <div v-else-if="!isLateCancel" class="mb-4 p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-800">
          Annulation plus de {{ deadlineHours }} h avant le cours : le cours ne sera pas décompté de votre abonnement. Vous pouvez préciser une raison (optionnel).
        </div>
        <div v-else class="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
          Annulation à moins de {{ deadlineHours }} h du cours : indiquez la raison. Si <strong>médicale</strong>, joignez un certificat (PDF ou photo). Sans certificat médical, le cours sera compté dans votre abonnement.
        </div>
      </template>

      <!-- Raison obligatoire si annulation tardive -->
      <div v-if="showLateFields" class="mb-4">
        <label class="block text-sm font-medium text-gray-700 mb-2">Raison de l'annulation <span class="text-red-500">*</span></label>
        <select
          v-model="cancellationReason"
          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-blue-500 focus:border-blue-500"
        >
          <option value="">Choisir...</option>
          <option value="medical">Médicale</option>
          <option value="other">Autre</option>
        </select>
      </div>

      <!-- Certificat médical (obligatoire si raison médicale et annulation tardive) -->
      <div v-if="showLateFields && cancellationReason === 'medical'" class="mb-4">
        <label class="block text-sm font-medium text-gray-700 mb-2">Certificat médical (PDF ou photo) <span class="text-red-500">*</span></label>
        <input
          type="file"
          accept=".pdf,image/jpeg,image/jpg,image/png"
          class="w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100"
          @change="onCertificateChange"
        />
        <p class="mt-1 text-xs text-gray-500">PDF ou image (JPG, PNG), max 10 Mo. Avec ce justificatif, le cours ne sera pas décompté.</p>
      </div>

      <!-- Précisions (optionnel) -->
      <div class="mb-6">
        <label for="reason" class="block text-sm font-medium text-gray-700 mb-2">
          Précisions (optionnel)
        </label>
        <textarea
          id="reason"
          v-model="reason"
          rows="3"
          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-blue-500 focus:border-blue-500"
          placeholder="Détails éventuels..."
        ></textarea>
        <p class="mt-1 text-xs text-gray-500">Envoyé au club et à l'enseignant.</p>
      </div>

      </template>

      <div v-if="errorMessage" class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800" role="alert" data-testid="cancel-error">
        {{ errorMessage }}
      </div>

      <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
        <button
          @click="closeModal"
          class="min-h-[44px] px-4 py-2 text-sm text-gray-700 bg-gray-100 rounded-md hover:bg-gray-200 transition-colors"
        >
          Fermer
        </button>
        <button
          v-if="!doneMessage"
          data-testid="cancel-confirm"
          @click="confirmCancel"
          :disabled="!canSubmit || processing || !!refusalMessage"
          class="min-h-[44px] px-4 py-2 text-sm text-white bg-red-600 rounded-md hover:bg-red-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
        >
          <svg v-if="processing" class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
          </svg>
          <span>{{ processing ? 'Annulation...' : 'Confirmer l\'annulation' }}</span>
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import {
  cancellationErrorMessage,
  isLateCancellation,
  resolveCancellingStudentId,
  resolveDeadlineHours,
} from '~/composables/useStudentLessonCancel'

const props = defineProps({
  lesson: {
    type: Object,
    required: true
  }
})

const emit = defineEmits(['close', 'success'])

const { $api } = useNuxtApp()
const reason = ref('')
const cancellationReason = ref('')
const certificateFile = ref(null)
const processing = ref(false)
const errorMessage = ref('')

// Conditions renvoyées par le serveur : délai de l'abonnement ou du club (pas toujours 8 h)
const policy = ref(null)
const loadingPolicy = ref(true)
// Le serveur a exigé la raison (délai plus long qu'affiché) : montrer les champs « annulation tardive »
const lateRequiredByServer = ref(false)

// Élève du foyer au nom duquel annuler (l'élève principal d'un cours collectif peut être hors foyer)
const studentId = computed(() => policy.value?.student_id ?? resolveCancellingStudentId(props.lesson) ?? props.lesson?.student?.id ?? null)

const deadlineHours = computed(() => resolveDeadlineHours(policy.value))

const hoursUntilStart = computed(() => {
  if (!props.lesson?.start_time) return 24
  const start = new Date(props.lesson.start_time).getTime()
  const now = Date.now()
  return Math.max(0, (start - now) / (1000 * 60 * 60))
})

const isCollectiveWithdrawal = computed(() => Boolean(policy.value?.is_collective_withdrawal))
const refusalMessage = computed(() => (policy.value && policy.value.can_cancel === false ? policy.value.refusal_message : '') || '')

const isLateCancel = computed(() => {
  if (lateRequiredByServer.value) return true
  if (isCollectiveWithdrawal.value) return false
  if (policy.value && typeof policy.value.is_late === 'boolean') return policy.value.is_late
  return isLateCancellation(hoursUntilStart.value, deadlineHours.value)
})

// Estimation locale tant que les conditions du serveur ne sont pas arrivées : jamais de bouton bloqué en attente.
const showLateFields = computed(() => !refusalMessage.value && isLateCancel.value)

const doneMessage = ref('')

function closeModal() {
  // La liste n'est rechargée qu'à la fermeture, après que l'élève a vu la confirmation.
  if (doneMessage.value) emit('success', doneMessage.value)
  emit('close')
}

const canSubmit = computed(() => {
  if (isLateCancel.value) {
    if (!cancellationReason.value) return false
    if (cancellationReason.value === 'medical' && !certificateFile.value) return false
  }
  return true
})

async function loadPolicy() {
  loadingPolicy.value = true
  try {
    const initialStudentId = resolveCancellingStudentId(props.lesson)
    const params = initialStudentId ? { active_student_id: initialStudentId } : {}
    const response = await $api.get(`/student/bookings/${props.lesson.id}/cancellation-policy`, { params, timeout: 8000 })
    if (response.data?.success) {
      policy.value = response.data.data
    }
  } catch (err) {
    // Sans les conditions, on garde l'estimation locale ; le serveur reste juge à l'envoi.
    if (err?.response?.status === 404) {
      errorMessage.value = cancellationErrorMessage(err)
    }
    console.error('Conditions d\'annulation indisponibles:', err)
  } finally {
    loadingPolicy.value = false
  }
}

onMounted(loadPolicy)

function onCertificateChange(e) {
  const f = e.target?.files?.[0]
  certificateFile.value = f || null
}

const formatFullDate = (dateString) => {
  if (!dateString) return 'N/A'
  return new Date(dateString).toLocaleDateString('fr-FR', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric'
  })
}

const formatTime = (dateString) => {
  if (!dateString) return 'N/A'
  return new Date(dateString).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
}

const confirmCancel = async () => {
  errorMessage.value = ''
  if (!canSubmit.value) {
    if (isLateCancel.value && !cancellationReason.value) {
      errorMessage.value = 'Veuillez indiquer la raison de l\'annulation.'
    } else if (isLateCancel.value && cancellationReason.value === 'medical' && !certificateFile.value) {
      errorMessage.value = 'Pour une raison médicale, le certificat (PDF ou photo) est obligatoire.'
    }
    return
  }

  try {
    processing.value = true
    const url = `/student/bookings/${props.lesson.id}/cancel`
    const reasonValue = cancellationReason.value || ''
    const fileValue = certificateFile.value
    let response

    if (isLateCancel.value && fileValue) {
      const formData = new FormData()
      formData.append('cancellation_reason', reasonValue || 'medical')
      if (reason.value.trim()) formData.append('reason', reason.value.trim())
      formData.append('cancellation_certificate', fileValue)
      if (studentId.value) formData.append('active_student_id', String(studentId.value))
      response = await $api.post(url, formData)
    } else {
      response = await $api.put(url, {
        reason: reason.value.trim(),
        cancellation_reason: isLateCancel.value ? cancellationReason.value : undefined,
        active_student_id: studentId.value ?? undefined
      })
    }

    if (response.data?.success) {
      doneMessage.value = response.data?.message || 'Le cours est annulé.'
    } else {
      errorMessage.value = response.data?.message || 'L\'annulation a été refusée. Contactez le club.'
    }
  } catch (err) {
    console.error('Erreur annulation:', err)
    const data = err?.response?.data
    if (err?.response?.status === 422 && data?.code === 'late_cancellation_reason_required') {
      // Délai du club plus long qu'affiché : demander la raison au lieu d'un refus incompréhensible.
      lateRequiredByServer.value = true
      if (data.cancellation_deadline_hours) {
        policy.value = { ...(policy.value || {}), cancellation_deadline_hours: data.cancellation_deadline_hours, is_late: true }
      }
    }
    errorMessage.value = cancellationErrorMessage(err)
  } finally {
    processing.value = false
  }
}
</script>
