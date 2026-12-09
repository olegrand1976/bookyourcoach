<template>
  <span class="inline-flex items-center">
    <button
      type="button"
      class="relative inline-flex items-center rounded px-1.5 py-0.5 text-xs font-medium transition-colors"
      :class="sombre ? 'text-gray-300 hover:text-white hover:bg-white/10' : 'text-gray-400 hover:text-gray-700 hover:bg-gray-100'"
      :title="infobulle"
      :aria-label="`Version ${libelle} : voir les nouveautés`"
      data-testid="app-version"
      @click="ouvrir"
    >
      {{ libelle }}
      <span
        v-if="pastille"
        class="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-red-500"
        aria-hidden="true"
        data-testid="app-version-pastille"
      />
      <span v-if="pastille" class="sr-only">(nouveau)</span>
    </button>
    <NouveautesModal :open="ouverte" :version="version" :nouveautes="NOUVEAUTES" @close="ouverte = false" />
  </span>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NouveautesModal from '~/components/NouveautesModal.vue'
import { NOUVEAUTES } from '~/data/nouveautes'
import {
  aDesNouveautesNonVues,
  libelleVersion,
  marquerNouveautesVues,
  trierNouveautes,
} from '~/utils/nouveautes'

// `sombre` : sur fond foncé (pied de page).
const props = withDefaults(defineProps<{ sombre?: boolean }>(), { sombre: false })

// Version et commit lus au build (nuxt.config.ts → runtimeConfig.public), source : fichier VERSION.
const config = useRuntimeConfig()
const version = computed(() => String(config.public?.appVersion || 'dev'))
const commit = computed(() => String(config.public?.appCommit || ''))
const libelle = computed(() => libelleVersion(version.value))
const infobulle = computed(() =>
  commit.value ? `Commit ${commit.value} · cliquer pour voir les nouveautés` : 'Cliquer pour voir les nouveautés'
)
const sombre = computed(() => props.sombre)

const ouverte = ref(false)
// Lu après le montage seulement : le serveur ne connaît pas le stockage du navigateur (pas d'écart à l'hydratation).
const pastille = ref(false)

onMounted(() => {
  pastille.value = aDesNouveautesNonVues(NOUVEAUTES)
})

function ouvrir(): void {
  ouverte.value = true
  const derniere = trierNouveautes(NOUVEAUTES)[0]
  if (derniere) {
    marquerNouveautesVues(derniere.version)
  }
  pastille.value = false
}
</script>
