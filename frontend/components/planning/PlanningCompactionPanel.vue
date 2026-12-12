<template>
  <div
    v-if="proposal && proposal.groups.length"
    class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2.5 text-sm text-emerald-900"
    data-testid="planning-compaction-panel"
  >
    <p class="m-0">
      <span class="font-semibold">Proposition pour ce jour : {{ minutes(proposal.saving_minutes) }} d’attente payée en moins</span>
      — {{ changesCount }} cours change{{ changesCount > 1 ? 'nt' : '' }} de moniteur, aucun horaire ne bouge, chiffre d’affaires inchangé.
    </p>
    <NuxtLink
      :to="{ path: '/club/proposition-planning', query: { date } }"
      class="rounded-md bg-white px-2 py-1 text-xs font-medium ring-1 ring-emerald-300 hover:bg-emerald-100"
      data-testid="compaction-open"
    >
      Voir et valider un par un
    </NuxtLink>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'

/**
 * Bandeau du planning : signale la proposition de planning du jour affiché et mène à sa page de validation
 * (/club/proposition-planning), où chaque changement se valide ou se refuse à part.
 */
interface Proposal { saving_minutes: number, groups: { changes: unknown[] }[] }

const props = defineProps<{ date: string }>()

const proposal = ref<Proposal | null>(null)
const changesCount = computed(() => (proposal.value?.groups ?? []).reduce((n, g) => n + g.changes.length, 0))
const minutes = (m: number) => (m >= 60 ? `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}` : `${m} min`)

async function load() {
  proposal.value = null
  if (!props.date) return
  try {
    const res = await useNuxtApp().$api.get(`/club/planning-proposals/${props.date}`)
    proposal.value = res?.data?.data ?? null
  } catch {
    proposal.value = null // bandeau facultatif : jamais d'erreur affichée dans le planning
  }
}

watch(() => props.date, load, { immediate: true })
defineExpose({ load })
</script>
