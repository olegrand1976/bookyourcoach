<template>
  <!--
    Pastille de la boîte e-mail du club (tableau de bord) : non lus et à traiter, relevés
    toutes les minutes (compteurs partagés avec le menu). Rien si la boîte n'est pas
    connectée, si tout est traité ou si le compte n'y a pas accès.
  -->
  <NuxtLink
    v-if="visible"
    to="/club/mailbox"
    class="inline-flex items-center gap-2 rounded-full border border-sky-300 bg-sky-50 px-3 py-1 text-sm text-sky-900 hover:bg-sky-100"
    data-testid="mailbox-badge-chip"
  >
    <span aria-hidden="true">📥</span>
    <span>Boîte e-mail :</span>
    <strong>{{ counters?.unread }} non lu{{ (counters?.unread ?? 0) > 1 ? 's' : '' }}</strong>
    <span>· {{ counters?.open }} à traiter</span>
    <span v-if="counters?.assigned_to_me" class="font-semibold">· {{ counters.assigned_to_me }} pour vous</span>
  </NuxtLink>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted } from 'vue'
import { startMailboxCounters, useMailboxCounters } from '~/composables/useClubMailbox'

const { counters, connected } = useMailboxCounters()
const visible = computed(() => connected.value && !!counters.value && (counters.value.unread > 0 || counters.value.open > 0))

let stop: (() => void) | null = null
onMounted(() => { stop = startMailboxCounters() })
onUnmounted(() => stop?.())
</script>
