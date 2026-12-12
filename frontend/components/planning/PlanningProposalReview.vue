<template>
  <div data-testid="planning-proposal-review">
    <p v-if="loading" class="text-sm text-gray-500 py-6">Chargement…</p>
    <p v-else-if="error" class="text-sm text-red-700 bg-red-50 rounded-lg p-4">{{ error }}</p>
    <p v-else-if="!proposal" class="text-sm text-gray-600 bg-white rounded-lg border border-gray-200 p-6">
      Aucune proposition pour ce jour (pas de cours, ou les cours ont déjà commencé).
    </p>
    <template v-else>
      <!-- Critère : minutes d'attente payée. Montants pour information : le chiffre d'affaires ne bouge pas. -->
      <section class="rounded-lg border border-gray-200 bg-white p-4" data-testid="proposal-money">
        <h2 class="text-base font-semibold text-gray-900 mb-2">Impact sur la journée</h2>
        <p v-if="proposal.groups.length" class="mt-0 mb-2 text-sm text-emerald-800 font-semibold" data-testid="proposal-minutes">
          Attente payée entre les cours : {{ minutes(proposal.current.wait_minutes) }} → {{ minutes(proposal.proposed.wait_minutes) }}
          ({{ minutes(proposal.saving_minutes) }} en moins)
        </p>
        <table class="w-full text-sm">
          <tbody>
            <tr class="border-b border-gray-100">
              <td class="py-1.5 pr-3">Chiffre d’affaires des cours ({{ proposal.lessons_count }} cours, payé par les élèves)</td>
              <td class="py-1.5 text-right whitespace-nowrap">{{ euros(proposal.revenue_amount) }} <span class="text-gray-500">— inchangé</span></td>
            </tr>
            <tr class="border-b border-gray-100">
              <td class="py-1.5 pr-3">
                Coût des moniteurs prévu
                <span class="block text-xs text-gray-500">cours {{ euros(proposal.current.lessons_amount) }} + attente payée {{ minutes(proposal.current.wait_minutes) }} ({{ euros(proposal.current.wait_amount) }})</span>
              </td>
              <td class="py-1.5 text-right whitespace-nowrap">{{ euros(proposal.current.total_amount) }}</td>
            </tr>
            <tr v-if="proposal.groups.length" class="border-b border-gray-100">
              <td class="py-1.5 pr-3">
                Coût des moniteurs avec tous les changements proposés
                <span class="block text-xs text-gray-500">cours {{ euros(proposal.proposed.lessons_amount) }} + attente payée {{ minutes(proposal.proposed.wait_minutes) }} ({{ euros(proposal.proposed.wait_amount) }})</span>
              </td>
              <td class="py-1.5 text-right whitespace-nowrap">{{ euros(proposal.proposed.total_amount) }}</td>
            </tr>
            <tr class="font-semibold">
              <td class="py-1.5 pr-3">Marge du club sur la journée</td>
              <td class="py-1.5 text-right whitespace-nowrap" data-testid="proposal-margin">
                {{ euros(proposal.current.margin_amount) }}
                <template v-if="proposal.groups.length"> → {{ euros(proposal.proposed.margin_amount) }} ({{ signed(proposal.saving_amount) }})</template>
              </td>
            </tr>
          </tbody>
        </table>
        <p class="mt-2 mb-0 text-xs text-gray-500">
          Montants pour information, au tarif de chaque moniteur : la proposition ne tient compte que des minutes d’attente.
        </p>
        <p v-if="proposal.applied_count || proposal.rejected_count" class="mt-2 mb-0 text-xs text-gray-600">
          Déjà décidé ce jour : {{ proposal.applied_count }} cours validé(s), {{ proposal.rejected_count }} refusé(s) — le
          coût « prévu » tient compte des changements déjà validés.
        </p>
      </section>

      <section class="mt-4">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
          <h2 class="text-base font-semibold text-gray-900 m-0">
            Changements proposés <span class="text-gray-500 font-normal">— aucun horaire d’élève ne change</span>
          </h2>
          <button
            v-if="applicableGroups.length > 1"
            type="button"
            class="rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
            :disabled="busy"
            data-testid="proposal-apply-all"
            @click="applyAll"
          >
            Tout valider (−{{ minutes(proposal.saving_minutes) }})
          </button>
        </div>

        <p v-if="proposal.status === 'too_complex'" class="text-sm text-amber-800 bg-amber-50 rounded-lg p-3">
          Journée trop chargée pour calculer une proposition.
        </p>
        <p v-else-if="!proposal.groups.length" class="text-sm text-gray-600 bg-white rounded-lg border border-gray-200 p-4" data-testid="proposal-empty">
          Aucun changement ne réduit l’attente payée ce jour-là{{ proposal.max_changes === 0 ? ' (propositions désactivées : 0 cours changé par jour)' : '' }}.
        </p>

        <ul class="space-y-3 list-none p-0 m-0">
          <li
            v-for="g in proposal.groups"
            :key="g.id"
            class="rounded-lg border border-emerald-200 bg-white p-3"
            :data-testid="`proposal-group-${g.id}`"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="m-0 text-sm">
                <span class="font-semibold">{{ g.changes.length > 1 ? `Échange lié (${g.changes.length} cours, à valider ensemble)` : g.changes[0].time }}</span>
                <span class="ml-2 text-emerald-800">{{ minutes(Math.abs(g.wait_minutes_delta)) }} d’attente en moins</span>
                <span class="ml-1 text-xs text-gray-500">({{ signed(g.saving) }} sur le coût)</span>
              </p>
              <span v-if="g.can_apply" class="flex gap-2">
                <button
                  type="button"
                  class="rounded-md bg-emerald-600 px-3 py-1 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                  :disabled="busy"
                  :data-testid="`proposal-apply-${g.id}`"
                  @click="applyGroup(g.id)"
                >
                  Valider
                </button>
                <button
                  type="button"
                  class="rounded-md bg-white px-3 py-1 text-sm ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-50"
                  :disabled="busy"
                  :data-testid="`proposal-reject-${g.id}`"
                  @click="rejectGroup(g.id)"
                >
                  Refuser
                </button>
              </span>
              <span v-else class="text-xs text-gray-500">Cours commencé : plus modifiable</span>
            </div>
            <table class="mt-2 w-full text-sm">
              <thead>
                <tr class="text-left text-xs text-gray-500">
                  <th class="py-1 pr-2 font-medium">Heure</th>
                  <th class="py-1 pr-2 font-medium">Élève(s)</th>
                  <th class="py-1 pr-2 font-medium">Moniteur prévu</th>
                  <th class="py-1 font-medium">Moniteur proposé</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="c in g.changes" :key="c.lesson_id" class="border-t border-gray-100">
                  <td class="py-1 pr-2 whitespace-nowrap">{{ c.time }}</td>
                  <td class="py-1 pr-2">{{ c.students }}</td>
                  <td class="py-1 pr-2">{{ c.from_teacher }}</td>
                  <td class="py-1 font-semibold">{{ c.to_teacher }}</td>
                </tr>
              </tbody>
            </table>
          </li>
        </ul>
        <p v-if="proposal.groups.length > 1" class="mt-2 text-xs text-gray-500">
          L’effet de chaque changement est calculé s’il est validé seul ; après chaque décision, la proposition est
          recalculée sur le planning à jour.
        </p>
      </section>

      <section v-if="proposal.teachers.length" class="mt-4 rounded-lg border border-gray-200 bg-white p-4">
        <h2 class="text-base font-semibold text-gray-900 mb-2">Effet pour les moniteurs (tous les changements validés)</h2>
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-xs text-gray-500">
              <th class="py-1 pr-2 font-medium">Moniteur</th>
              <th class="py-1 pr-2 font-medium">Prévu</th>
              <th class="py-1 font-medium">Proposé</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="t in proposal.teachers" :key="t.teacher_id" class="border-t border-gray-100">
              <td class="py-1 pr-2">{{ t.name }}</td>
              <td class="py-1 pr-2">{{ teacherDay(t.before) }}</td>
              <td class="py-1">{{ teacherDay(t.after) }}</td>
            </tr>
          </tbody>
        </table>
      </section>

      <section class="mt-4 flex flex-wrap items-center gap-2 text-sm text-gray-700">
        <label for="proposal-max-changes">Au plus</label>
        <input
          id="proposal-max-changes"
          v-model.number="maxChanges"
          type="number"
          min="0"
          max="20"
          class="w-16 rounded border border-gray-300 px-2 py-1"
        >
        <span>cours changés par jour (0 = plus de proposition)</span>
        <button
          type="button"
          class="rounded-md bg-white px-3 py-1 ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-50"
          :disabled="busy"
          data-testid="proposal-recompute"
          @click="recompute"
        >
          Recalculer
        </button>
      </section>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'

/**
 * Page de validation de la proposition de planning : chaque changement (ou échange lié) se valide ou se refuse à part.
 * Critère : minutes d'attente payée (les tarifs n'entrent pas dans le choix). Montants affichés pour information : le
 * chiffre d'affaires des cours ne change pas, le coût des moniteurs (donc la marge) peut bouger.
 */
interface Change { lesson_id: number, time: string, students: string, from_teacher: string, to_teacher: string }
interface Group {
  id: number
  saving: number
  wait_delta: number
  lessons_delta: number
  wait_minutes_delta: number
  starts_at: string
  can_apply: boolean
  changes: Change[]
}
interface Side { lessons_amount: number, wait_minutes: number, wait_amount: number, total_amount: number, margin_amount: number }
interface TeacherDay { lessons: number, from: string | null, to: string | null, wait_minutes: number, cost: number }
interface Proposal {
  date: string
  status: 'proposed' | 'no_gain' | 'too_complex'
  max_changes: number
  lessons_count: number
  revenue_amount: number
  current: Side
  proposed: Side
  saving_minutes: number
  saving_amount: number
  groups: Group[]
  teachers: { teacher_id: number, name: string, before: TeacherDay, after: TeacherDay }[]
  applied_count: number
  rejected_count: number
}

const props = defineProps<{ date: string }>()
const emit = defineEmits<{ (e: 'changed'): void }>()

const proposal = ref<Proposal | null>(null)
const maxChanges = ref(3)
const loading = ref(false)
const busy = ref(false)
const error = ref('')

const api = () => useNuxtApp().$api
const applicableGroups = computed(() => (proposal.value?.groups ?? []).filter(g => g.can_apply))

const euros = (v: number) => new Intl.NumberFormat('fr-BE', { style: 'currency', currency: 'EUR' }).format(v ?? 0)
const signed = (v: number) => (v > 0 ? '+' : v < 0 ? '−' : '') + euros(Math.abs(v ?? 0))
const minutes = (m: number) => (m >= 60 ? `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}` : `${m} min`)
const teacherDay = (d: TeacherDay) => (d.lessons > 0
  ? `${d.lessons} cours, ${d.from}–${d.to}, attente ${minutes(d.wait_minutes)}, ${euros(d.cost)}`
  : 'aucun cours')

const take = (res: any) => {
  proposal.value = res?.data?.data ?? null
  maxChanges.value = res?.data?.max_changes ?? proposal.value?.max_changes ?? 3
}
const failure = (e: any, fallback: string) => e?.response?.data?.message || fallback

async function load() {
  if (!props.date) return
  loading.value = true
  error.value = ''
  try {
    take(await api().get(`/club/planning-proposals/${props.date}`))
  } catch (e: any) {
    error.value = failure(e, 'Impossible de charger la proposition.')
  } finally {
    loading.value = false
  }
}

async function act(path: string, body: Record<string, unknown>, fallback: string) {
  busy.value = true
  const toast = useToast()
  try {
    const res = await api().post(`/club/planning-proposals/${props.date}/${path}`, body)
    take(res)
    if (res?.data?.message) toast.success(res.data.message)
    emit('changed')
  } catch (e: any) {
    toast.error(failure(e, fallback))
    // Proposition périmée (planning modifié entre-temps) : afficher la version à jour.
    if (e?.response?.status === 409) await load()
  } finally {
    busy.value = false
  }
}

const applyGroup = (id: number) => act('apply', { groups: [id] }, 'Impossible de valider ce changement.')
const applyAll = () => act('apply', { groups: applicableGroups.value.map(g => g.id) }, 'Impossible de valider les changements.')
const rejectGroup = (id: number) => act('reject', { group: id }, 'Impossible de refuser ce changement.')
const recompute = () => act('recompute', { max_changes: maxChanges.value }, 'Impossible de recalculer.')

watch(() => props.date, load, { immediate: true })
</script>
