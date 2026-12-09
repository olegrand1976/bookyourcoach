<template>
  <!--
    Suivi d'un e-mail dans activibe (messagerie miroir, lot 2) : statut, responsable, note interne,
    élève et cours du club. Rien de cela n'est écrit dans la boîte e-mail.
  -->
  <section class="rounded-lg border border-gray-200 bg-gray-50 p-3 space-y-3 text-sm" aria-label="Suivi dans activibe" data-testid="mailbox-workflow">
    <div class="flex flex-wrap items-center gap-2">
      <span class="text-gray-600">Statut</span>
      <div class="inline-flex rounded-lg border border-gray-300 bg-white overflow-hidden" role="group" aria-label="Statut">
        <button
          v-for="o in MAIL_STATUS_OPTIONS"
          :key="o.value"
          type="button"
          class="px-3 py-1 text-sm border-l first:border-l-0 border-gray-300 disabled:opacity-50"
          :class="message.status === o.value ? 'bg-blue-600 text-white' : 'hover:bg-gray-50 text-gray-700'"
          :aria-pressed="message.status === o.value"
          :disabled="saving"
          :data-testid="`workflow-status-${o.value}`"
          @click="save({ status: o.value })"
        >
          {{ o.label }}
        </button>
      </div>
    </div>

    <label class="flex flex-wrap items-center gap-2">
      <span class="text-gray-600">Responsable</span>
      <select
        class="rounded-lg border border-gray-300 px-2 py-1 text-sm bg-white"
        :value="message.assigned_user?.id ?? ''"
        :disabled="saving"
        data-testid="workflow-assignee"
        @change="onAssignee"
      >
        <option value="">Personne</option>
        <option v-for="a in assignees" :key="a.id" :value="a.id">{{ a.name }}{{ a.is_me ? ' (moi)' : '' }}</option>
      </select>
    </label>

    <div>
      <label class="block text-gray-600 mb-1" for="workflow-note">Note interne <span class="text-gray-400">(jamais envoyée)</span></label>
      <textarea
        id="workflow-note"
        v-model="note"
        rows="2"
        maxlength="2000"
        class="w-full rounded-lg border border-gray-300 px-2 py-1 text-sm"
        data-testid="workflow-note"
      />
      <div class="flex justify-end">
        <button
          type="button"
          class="mt-1 px-3 py-1 text-xs rounded-lg border border-gray-300 bg-white hover:bg-gray-50 disabled:opacity-50"
          :disabled="saving || note === (message.note ?? '')"
          data-testid="workflow-note-save"
          @click="save({ note: note.trim() || null })"
        >
          Enregistrer la note
        </button>
      </div>
    </div>

    <div class="space-y-1">
      <div class="flex flex-wrap items-center gap-2">
        <span class="text-gray-600">Élève</span>
        <template v-if="message.student">
          <span class="font-medium text-gray-900" data-testid="workflow-student">{{ message.student.name }}</span>
          <button type="button" class="text-xs text-blue-700 underline" :disabled="saving" @click="save({ student_id: null, lesson_id: null })">Retirer</button>
        </template>
        <template v-else>
          <button
            v-for="s in message.suggested_students ?? []"
            :key="s.id"
            type="button"
            class="rounded-full border border-sky-300 bg-sky-50 px-2 py-0.5 text-xs text-sky-900 hover:bg-sky-100"
            :disabled="saving"
            data-testid="workflow-suggested-student"
            @click="save({ student_id: s.id })"
          >
            + {{ s.name }}
          </button>
          <input
            v-model="studentQuery"
            type="search"
            minlength="2"
            maxlength="100"
            placeholder="Chercher un élève du club"
            class="rounded-lg border border-gray-300 px-2 py-1 text-sm"
            data-testid="workflow-student-search"
            @input="searchStudents"
          >
        </template>
      </div>
      <ul v-if="!message.student && studentResults.length" class="rounded-lg border border-gray-200 bg-white divide-y divide-gray-100" data-testid="workflow-student-results">
        <li v-for="s in studentResults" :key="s.id">
          <button type="button" class="w-full text-left px-2 py-1 hover:bg-gray-50" @click="pickStudent(s.id)">{{ s.name }}</button>
        </li>
      </ul>
    </div>

    <label v-if="message.student || message.lesson" class="flex flex-wrap items-center gap-2">
      <span class="text-gray-600">Cours</span>
      <select
        class="max-w-full rounded-lg border border-gray-300 px-2 py-1 text-sm bg-white"
        :value="message.lesson?.id ?? ''"
        :disabled="saving"
        data-testid="workflow-lesson"
        @change="onLesson"
      >
        <option value="">Aucun</option>
        <option v-if="message.lesson && !lessons.some(l => l.id === message.lesson?.id)" :value="message.lesson.id">{{ message.lesson.label || 'Cours lié' }}</option>
        <option v-for="l in lessons" :key="l.id" :value="l.id">{{ l.label }}</option>
      </select>
    </label>

    <p v-if="error" class="text-sm text-red-700" role="alert" data-testid="workflow-error">{{ error }}</p>
  </section>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { MAIL_STATUS_OPTIONS, mailboxErrorMessage, type MailDetail } from '~/composables/useClubMailbox'

const props = defineProps<{ message: MailDetail }>()
const emit = defineEmits<{ (e: 'updated', detail: MailDetail): void }>()

const saving = ref(false)
const error = ref('')
const note = ref(props.message.note ?? '')
const assignees = ref<{ id: number; name: string; is_me: boolean }[]>([])
const studentQuery = ref('')
const studentResults = ref<{ id: number; name: string }[]>([])
const lessons = ref<{ id: number; label: string }[]>([])
let searchTimer: ReturnType<typeof setTimeout> | null = null

function api() {
  return useNuxtApp().$api
}

async function save(changes: Record<string, unknown>) {
  if (saving.value) return
  saving.value = true
  error.value = ''
  try {
    const res = await api().patch(`/club/mailbox/messages/${props.message.id}`, changes)
    if (res.data?.data) emit('updated', res.data.data)
  } catch (e: any) {
    error.value = mailboxErrorMessage(e, 'Modification non enregistrée.')
  } finally {
    saving.value = false
  }
}

function onAssignee(event: Event) {
  const value = (event.target as HTMLSelectElement).value
  save({ assigned_user_id: value ? Number(value) : null })
}

function onLesson(event: Event) {
  const value = (event.target as HTMLSelectElement).value
  save({ lesson_id: value ? Number(value) : null })
}

function searchStudents() {
  if (searchTimer) clearTimeout(searchTimer)
  const q = studentQuery.value.trim()
  if (q.length < 2) {
    studentResults.value = []
    return
  }
  searchTimer = setTimeout(async () => {
    try {
      const res = await api().get('/club/mailbox/link/students', { params: { q } })
      studentResults.value = Array.isArray(res.data?.data) ? res.data.data : []
    } catch {
      studentResults.value = []
    }
  }, 250)
}

async function pickStudent(id: number) {
  studentQuery.value = ''
  studentResults.value = []
  await save({ student_id: id })
}

async function loadLessons() {
  const studentId = props.message.student?.id
  if (!studentId) {
    lessons.value = []
    return
  }
  try {
    const res = await api().get('/club/mailbox/link/lessons', { params: { student_id: studentId } })
    lessons.value = Array.isArray(res.data?.data) ? res.data.data : []
  } catch {
    lessons.value = []
  }
}

async function loadAssignees() {
  try {
    const res = await api().get('/club/mailbox/assignees')
    assignees.value = Array.isArray(res.data?.data) ? res.data.data : []
  } catch {
    assignees.value = []
  }
}

watch(() => props.message.note, (value) => { note.value = value ?? '' })
watch(() => props.message.student?.id, loadLessons)

onMounted(() => {
  loadAssignees()
  loadLessons()
})
</script>
