<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-[70] flex items-end sm:items-center justify-center bg-black/50 p-0 sm:p-4"
      data-testid="nouveautes"
      @click.self="fermer"
      @keydown.esc="fermer"
    >
      <div
        class="w-full sm:max-w-2xl max-h-[90vh] flex flex-col rounded-t-2xl sm:rounded-2xl bg-white shadow-xl"
        role="dialog"
        aria-modal="true"
        aria-labelledby="nouveautes-titre"
      >
        <header class="flex items-start justify-between gap-3 px-5 py-4 border-b border-gray-200">
          <div class="min-w-0">
            <h2 id="nouveautes-titre" class="text-lg font-semibold text-gray-900 m-0">Nouveautés</h2>
            <p class="text-sm text-gray-500 mt-0.5 mb-0">Version actuelle : {{ libelleVersion(version) }}</p>
          </div>
          <button
            ref="boutonFermer"
            type="button"
            class="shrink-0 rounded-md p-1 text-gray-500 hover:text-gray-800 hover:bg-gray-100 transition-colors"
            aria-label="Fermer"
            data-testid="nouveautes-fermer"
            @click="fermer"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </header>

        <div class="overflow-y-auto px-5 py-4 space-y-6">
          <p v-if="!versions.length" class="text-sm text-gray-500 m-0">Aucune nouveauté pour le moment.</p>
          <section
            v-for="entree in versions"
            :key="entree.version"
            :data-testid="`nouveautes-version-${entree.version}`"
          >
            <h3 class="flex flex-wrap items-baseline gap-2 text-base font-semibold text-gray-900 m-0">
              <span>{{ libelleVersion(entree.version) }}</span>
              <span class="text-sm font-normal text-gray-500">{{ formaterDateNouveaute(entree.date) }}</span>
            </h3>
            <div
              v-for="groupe in grouperParProfil(entree.changements)"
              :key="groupe.profil"
              class="mt-3"
              :data-testid="`nouveautes-${entree.version}-${groupe.profil}`"
            >
              <h4 class="text-sm font-semibold text-blue-700 m-0">{{ groupe.libelle }}</h4>
              <ul class="mt-1 ml-5 list-disc space-y-1 text-sm text-gray-700">
                <li v-for="(texte, i) in groupe.textes" :key="i">{{ texte }}</li>
              </ul>
            </div>
          </section>
        </div>

        <footer class="border-t border-gray-200 px-5 py-3 flex justify-end">
          <button
            type="button"
            class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium hover:bg-blue-700 transition-colors"
            @click="fermer"
          >
            Fermer
          </button>
        </footer>
      </div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import {
  formaterDateNouveaute,
  grouperParProfil,
  libelleVersion,
  trierNouveautes,
  type VersionNouveautes,
} from '~/utils/nouveautes'

const props = defineProps<{
  open: boolean
  version: string
  nouveautes: VersionNouveautes[]
}>()

const emit = defineEmits<{ (e: 'close'): void }>()

const versions = computed(() => trierNouveautes(props.nouveautes))
const boutonFermer = ref<HTMLButtonElement | null>(null)

watch(
  () => props.open,
  (ouverte) => {
    if (ouverte) {
      nextTick(() => boutonFermer.value?.focus())
    }
  }
)

function fermer(): void {
  emit('close')
}
</script>
