<template>
  <!-- Proposition de planning d'un jour : validation changement par changement (lien de l'e-mail aux responsables). -->
  <div class="max-w-4xl mx-auto px-4 py-6">
    <NuxtLink :to="`/club/planning`" class="text-sm text-blue-600 hover:text-blue-800">← Planning</NuxtLink>
    <div class="flex flex-wrap items-end justify-between gap-3 mt-1 mb-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Proposition de planning</h1>
        <p class="text-sm text-gray-600 mt-1">
          Des cours confiés à un autre moniteur déjà présent, aux mêmes heures, pour réduire l’attente payée entre deux cours.
          Rien ne change sans votre validation.
        </p>
      </div>
      <label class="text-sm text-gray-700">
        Jour
        <input v-model="date" type="date" class="ml-1 rounded border border-gray-300 px-2 py-1" data-testid="proposal-date">
      </label>
    </div>
    <PlanningProposalReview :date="date" />
  </div>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import PlanningProposalReview from '~/components/planning/PlanningProposalReview.vue'

definePageMeta({
  middleware: ['auth'],
})

const route = useRoute()
const router = useRouter()

const tomorrow = () => {
  const d = new Date()
  d.setDate(d.getDate() + 1)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
const fromQuery = typeof route.query.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(route.query.date) ? route.query.date : ''
const date = ref(fromQuery || tomorrow())

watch(date, (d) => {
  if (/^\d{4}-\d{2}-\d{2}$/.test(d)) router.replace({ query: { date: d } })
})
</script>
