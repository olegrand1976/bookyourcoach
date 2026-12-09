<template>
  <!-- Confirmation forte (mot de passe du compte ou code 2FA), comme pour les congés du club. -->
  <fieldset class="space-y-3" data-testid="mailbox-confirm">
    <legend class="text-sm font-medium text-gray-700 mb-2">Confirmez avec</legend>
    <div class="flex gap-2">
      <button
        v-for="option in methods"
        :key="option.value"
        type="button"
        class="flex-1 px-3 py-2 text-sm rounded-lg border"
        :class="modelValue.method === option.value
          ? 'border-blue-600 bg-blue-50 text-blue-800 font-medium'
          : 'border-gray-300 text-gray-700 hover:bg-gray-50'"
        :aria-pressed="modelValue.method === option.value"
        :disabled="disabled"
        @click="select(option.value)"
      >
        {{ option.label }}
      </button>
    </div>
    <div v-if="modelValue.method === 'password'">
      <label :for="`${idPrefix}-password`" class="block text-sm text-gray-700 mb-1">Mot de passe de votre compte activibe</label>
      <input
        :id="`${idPrefix}-password`"
        :value="modelValue.password"
        type="password"
        autocomplete="current-password"
        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
        :disabled="disabled"
        data-testid="mailbox-confirm-password"
        @input="emit('update:modelValue', { method: 'password', password: ($event.target as HTMLInputElement).value })"
      >
    </div>
    <div v-else>
      <label :for="`${idPrefix}-code`" class="block text-sm text-gray-700 mb-1">Code à 6 chiffres de votre application</label>
      <input
        :id="`${idPrefix}-code`"
        :value="modelValue.code"
        type="text"
        inputmode="numeric"
        autocomplete="one-time-code"
        maxlength="7"
        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm tracking-widest"
        :disabled="disabled"
        data-testid="mailbox-confirm-code"
        @input="emit('update:modelValue', { method: 'totp', code: ($event.target as HTMLInputElement).value })"
      >
    </div>
  </fieldset>
</template>

<script setup lang="ts">
import type { MailboxConfirmation } from '~/composables/useClubMailbox'

defineProps<{
  modelValue: MailboxConfirmation
  disabled?: boolean
  idPrefix: string
}>()

const emit = defineEmits<{ (e: 'update:modelValue', value: MailboxConfirmation): void }>()

const methods: { value: MailboxConfirmation['method']; label: string }[] = [
  { value: 'password', label: 'Mot de passe' },
  { value: 'totp', label: 'Code 2FA' },
]

function select(method: MailboxConfirmation['method']) {
  emit('update:modelValue', method === 'password' ? { method: 'password', password: '' } : { method: 'totp', code: '' })
}
</script>
