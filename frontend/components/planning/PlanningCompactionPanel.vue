<template>
  <div v-if="proposal && visible" class="mt-3 rounded-lg border px-3 py-2.5 text-sm" :class="boxClass" data-testid="planning-compaction-panel">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <p class="m-0">
        <template v-if="proposal.status === 'proposed' || proposal.status === 'partially_applied'">
          <span class="font-semibold">Proposition pour ce jour : {{ euros(proposal.gain_amount) }} d’attente payée en moins</span>
          <span class="text-emerald-800">
            — {{ pendingCount }} cours change{{ pendingCount > 1 ? 'nt' : '' }} de moniteur, aucun horaire ne bouge
          </span>
        </template>
        <template v-else-if="proposal.status === 'applied'">
          <span class="font-semibold">Proposition appliquée</span>
          <span> — {{ appliedCount }} cours ont changé de moniteur ({{ euros(proposal.gain_amount) }} d’attente en moins).</span>
        </template>
        <template v-else-if="proposal.status === 'too_complex'">
          Journée trop chargée pour calculer une proposition de planning.
        </template>
        <template v-else-if="disabledByClub">
          Propositions de planning désactivées (0 cours changé par jour).
          <button
            type="button"
            class="ml-1 underline disabled:opacity-50"
            :disabled="busy || !canRecompute"
            @click="maxChanges = 3; recompute()"
          >
            Réactiver (3 par jour)
          </button>
        </template>
      </p>
      <button
        v-if="proposal.changes.length"
        type="button"
        class="rounded-md bg-white px-2 py-1 text-xs font-medium ring-1 ring-emerald-300 hover:bg-emerald-100"
        data-testid="compaction-toggle"
        @click="open = !open"
      >
        {{ open ? 'Masquer' : 'Voir' }}
      </button>
    </div>

    <div v-if="open && proposal.changes.length" class="mt-3 space-y-3">
      <p class="m-0 text-xs text-gray-600">
        Attente entre cours des moniteurs : {{ minutes(proposal.current_gap_minutes) }} ({{ euros(proposal.current_gap_amount) }})
        → {{ minutes(proposal.proposed_gap_minutes) }} ({{ euros(proposal.proposed_gap_amount) }}).
        <template v-if="proposal.can_apply">À appliquer avant {{ deadlineTime }} la veille, pour que les rappels du soir donnent le bon moniteur.</template>
        <template v-else-if="hasPending">Délai dépassé : les rappels sont partis, la proposition ne peut plus être appliquée.</template>
      </p>

      <div v-for="group in groups" :key="group.id" class="rounded-md border border-emerald-200 bg-white">
        <label class="flex items-center gap-2 border-b border-emerald-100 px-2 py-1 text-xs text-gray-700">
          <input
            v-if="proposal.can_apply && !group.applied"
            v-model="selected"
            type="checkbox"
            :value="group.id"
            :data-testid="`compaction-group-${group.id}`"
            class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
          >
          <span v-if="group.rows.length > 1">Changements liés (à appliquer ensemble)</span>
          <span v-else>Changement</span>
          <span v-if="group.applied" class="ml-auto font-medium text-emerald-700">Appliqué</span>
        </label>
        <table class="w-full text-xs">
          <tbody>
            <tr v-for="row in group.rows" :key="row.lesson_id" class="border-b border-gray-100 last:border-0">
              <td class="px-2 py-1 tabular-nums">{{ row.time }}</td>
              <td class="px-2 py-1">{{ row.students }}</td>
              <td class="px-2 py-1 text-gray-500">{{ row.from_teacher }}</td>
              <td class="px-2 py-1">→ <span class="font-semibold">{{ row.to_teacher }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          v-if="proposal.can_apply"
          type="button"
          class="rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50"
          :disabled="busy"
          data-testid="compaction-apply-all"
          @click="apply(null)"
        >
          Appliquer tout
        </button>
        <button
          v-if="proposal.can_apply"
          type="button"
          class="rounded-md bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-300 hover:bg-emerald-50 disabled:opacity-50"
          :disabled="busy || selected.length === 0"
          data-testid="compaction-apply-selected"
          @click="apply(selected)"
        >
          Appliquer la sélection
        </button>
        <span class="ml-auto flex items-center gap-1 text-xs text-gray-600">
          Cours changés au plus par jour
          <input
            v-model.number="maxChanges"
            type="number"
            min="0"
            max="20"
            class="w-14 rounded border border-gray-300 px-1 py-0.5 text-xs"
          >
          <button
            type="button"
            class="rounded-md bg-white px-2 py-1 text-xs ring-1 ring-gray-300 hover:bg-gray-50 disabled:opacity-50"
            :disabled="busy || !canRecompute"
            title="0 = plus de proposition"
            data-testid="compaction-recompute"
            @click="recompute"
          >
            Recalculer
          </button>
        </span>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'

/**
 * Proposition de planning de la veille (Q593, Q594) : échanges de moniteurs à heure égale qui réduisent l'attente
 * payée. Rien ne change sans clic ; un groupe = changements liés (mêmes moniteurs), appliqués ensemble.
 */
interface ChangeRow {
  lesson_id: number
  group: number
  time: string
  students: string
  from_teacher: string
  to_teacher: string
  applied: boolean
}
interface Proposal {
  date: string
  status: 'proposed' | 'applied' | 'partially_applied' | 'no_gain' | 'too_complex'
  max_changes: number
  current_gap_minutes: number
  current_gap_amount: number
  proposed_gap_minutes: number
  proposed_gap_amount: number
  gain_amount: number
  changes: ChangeRow[]
  apply_deadline: string
  can_apply: boolean
}

const props = defineProps<{ date: string; openInitially?: boolean }>()
const emit = defineEmits<{ (e: 'applied'): void }>()

const { success, error: showError } = useToast()
const api = () => useNuxtApp().$api

const proposal = ref<Proposal | null>(null)
const maxChanges = ref<number>(3)
const open = ref(false)
const busy = ref(false)
const selected = ref<number[]>([])
let seq = 0

const disabledByClub = computed(() => proposal.value?.status === 'no_gain' && maxChanges.value === 0)
const visible = computed(() => proposal.value !== null
  && (['proposed', 'partially_applied', 'applied', 'too_complex'].includes(proposal.value.status) || disabledByClub.value))
const hasPending = computed(() => (proposal.value?.changes ?? []).some(c => !c.applied))
const pendingCount = computed(() => (proposal.value?.changes ?? []).filter(c => !c.applied).length)
const appliedCount = computed(() => (proposal.value?.changes ?? []).filter(c => c.applied).length)
const deadlineTime = computed(() => (proposal.value?.apply_deadline ?? '').slice(11, 16))
const canRecompute = computed(() => props.date > todayYmd())
const boxClass = computed(() => proposal.value?.status === 'too_complex' || disabledByClub.value
  ? 'border-gray-300 bg-gray-50 text-gray-700'
  : 'border-emerald-300 bg-emerald-50 text-emerald-900')
const groups = computed(() => {
  const byGroup = new Map<number, ChangeRow[]>()
  for (const row of proposal.value?.changes ?? []) {
    byGroup.set(row.group, [...(byGroup.get(row.group) ?? []), row])
  }
  return [...byGroup.entries()].map(([id, rows]) => ({ id, rows, applied: rows.every(r => r.applied) }))
})

function todayYmd(): string {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
function euros(v: number): string {
  return `${Number(v || 0).toFixed(2).replace('.', ',')} €`
}
function minutes(m: number): string {
  return m >= 60 ? `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}` : `${m} min`
}

async function load() {
  const mySeq = ++seq
  proposal.value = null
  selected.value = []
  if (!props.date || props.date < todayYmd()) return
  try {
    const res = await api().get(`/club/planning-proposals/${props.date}`)
    if (mySeq !== seq) return
    proposal.value = res.data?.data ?? null
    maxChanges.value = Number(res.data?.max_changes ?? proposal.value?.max_changes ?? 3)
    open.value = Boolean(props.openInitially && proposal.value?.changes?.length)
  } catch {
    // Panneau facultatif : une erreur ne doit pas gêner le planning.
    if (mySeq === seq) proposal.value = null
  }
}

async function apply(groupIds: number[] | null) {
  busy.value = true
  try {
    const res = await api().post(`/club/planning-proposals/${props.date}/apply`, groupIds ? { groups: groupIds } : {})
    proposal.value = res.data?.data ?? proposal.value
    selected.value = []
    success(res.data?.message || 'Proposition appliquée', 'Planning')
    emit('applied')
  } catch (e: any) {
    showError(e?.response?.data?.message || 'La proposition n’a pas pu être appliquée', 'Planning')
    await load()
  } finally {
    busy.value = false
  }
}

async function recompute() {
  busy.value = true
  try {
    const res = await api().post(`/club/planning-proposals/${props.date}/recompute`, { max_changes: maxChanges.value })
    proposal.value = res.data?.data ?? null
    maxChanges.value = Number(res.data?.max_changes ?? maxChanges.value)
    selected.value = []
    open.value = true
    success(res.data?.message || 'Proposition recalculée', 'Planning')
  } catch (e: any) {
    showError(e?.response?.data?.message || 'Recalcul impossible', 'Planning')
  } finally {
    busy.value = false
  }
}

watch(() => props.date, load, { immediate: true })
</script>
