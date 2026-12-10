<template>
  <!--
    Éditeur de texte riche minimal (messagerie miroir, lot 3) : gras, italique, souligné,
    listes, lien. Le HTML produit est de nouveau assaini par le serveur avant l'envoi
    (paragraphes, mise en forme simple et liens http(s)/mailto seulement).
  -->
  <div class="rounded-lg border border-gray-300 bg-white focus-within:ring-2 focus-within:ring-blue-200">
    <div class="flex flex-wrap gap-1 border-b border-gray-200 px-2 py-1" role="toolbar" :aria-label="toolbarLabel">
      <button
        v-for="action in actions"
        :key="action.command"
        type="button"
        class="min-w-8 rounded px-2 py-1 text-sm text-gray-700 hover:bg-gray-100 disabled:opacity-40"
        :title="action.label"
        :aria-label="action.label"
        :disabled="disabled"
        :data-testid="`editor-${action.command}`"
        @mousedown.prevent
        @click="run(action.command)"
      >
        <span :class="action.class">{{ action.icon }}</span>
      </button>
    </div>
    <div
      ref="area"
      class="mailbox-editor min-h-40 max-h-96 overflow-y-auto px-3 py-2 text-sm text-gray-900 focus:outline-none"
      :contenteditable="!disabled"
      role="textbox"
      aria-multiline="true"
      :aria-label="label"
      data-testid="mailbox-editor"
      @input="emitValue"
      @blur="emitValue"
      @paste="onPaste"
    />
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'

const props = withDefaults(defineProps<{
  modelValue: string
  label?: string
  disabled?: boolean
}>(), { label: 'Message', disabled: false })

const emit = defineEmits<{ (e: 'update:modelValue', value: string): void }>()

const area = ref<HTMLElement | null>(null)
const toolbarLabel = 'Mise en forme'

const actions = [
  { command: 'bold', label: 'Gras', icon: 'G', class: 'font-bold' },
  { command: 'italic', label: 'Italique', icon: 'I', class: 'italic' },
  { command: 'underline', label: 'Souligné', icon: 'S', class: 'underline' },
  { command: 'insertUnorderedList', label: 'Liste à puces', icon: '•', class: '' },
  { command: 'insertOrderedList', label: 'Liste numérotée', icon: '1.', class: '' },
  { command: 'createLink', label: 'Lien', icon: '🔗', class: '' },
]

function emitValue() {
  emit('update:modelValue', area.value?.innerHTML ?? '')
}

function run(command: string) {
  if (props.disabled || typeof document === 'undefined' || typeof document.execCommand !== 'function') return
  area.value?.focus()
  if (command === 'createLink') {
    const url = window.prompt('Adresse du lien (https://… ou mailto:…)', 'https://')
    if (!url || !/^(https?:\/\/|mailto:)/i.test(url.trim())) return
    document.execCommand('createLink', false, url.trim())
  } else {
    document.execCommand(command, false)
  }
  emitValue()
}

/** Collage en texte brut : pas de styles ni de scripts venus d'ailleurs. */
function onPaste(event: ClipboardEvent) {
  const text = event.clipboardData?.getData('text/plain')
  if (text == null) return
  event.preventDefault()
  if (typeof document.execCommand === 'function') {
    document.execCommand('insertText', false, text)
  }
  emitValue()
}

onMounted(() => {
  if (area.value) area.value.innerHTML = props.modelValue || ''
})

// Valeur remplacée de l'extérieur (ouverture d'une réponse) : on ne réécrit pas pendant la frappe.
watch(() => props.modelValue, (value) => {
  if (area.value && value !== area.value.innerHTML) area.value.innerHTML = value || ''
})
</script>

<style scoped>
.mailbox-editor :deep(ul) { list-style: disc; padding-left: 1.5rem; }
.mailbox-editor :deep(ol) { list-style: decimal; padding-left: 1.5rem; }
.mailbox-editor :deep(a) { color: #1d4ed8; text-decoration: underline; }
</style>
