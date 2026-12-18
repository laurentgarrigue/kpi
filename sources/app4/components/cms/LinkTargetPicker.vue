<script setup lang="ts">
import type { CmsLinkKind } from '~/types/cms'

// Target of an article link (PAGE_CMS.md § 2.2): searched by name or code, the picked target gives its « ref ».
interface LinkTarget { ref: string, label: string, detail: string }

const props = defineProps<{ kind: CmsLinkKind, modelValue: string }>()
const emit = defineEmits<{ (e: 'update:modelValue', value: string): void }>()

const MIN_LENGTH = 2
const DEBOUNCE_MS = 300

const { t } = useI18n()
const api = useApi()

const query = ref(props.modelValue)
const results = ref<LinkTarget[]>([])
const isLoading = ref(false)
const isOpen = ref(false)
const root = ref<HTMLElement>()
let timer: ReturnType<typeof setTimeout> | null = null
let searchId = 0

async function search() {
  const term = query.value.trim()
  if (term.length < MIN_LENGTH) {
    results.value = []
    isOpen.value = false
    return
  }
  const current = ++searchId
  isLoading.value = true
  try {
    const found = await api.get<LinkTarget[]>('/admin/cms/link-targets', { kind: props.kind, q: term })
    if (current === searchId) {
      results.value = found ?? []
      isOpen.value = true
    }
  }
  catch {
    results.value = []
  }
  finally {
    if (current === searchId) isLoading.value = false
  }
}

function onInput() {
  // Typing a new term invalidates the target picked so far: only a pick gives the ref back.
  if (props.modelValue) emit('update:modelValue', '')
  if (timer) clearTimeout(timer)
  timer = setTimeout(search, DEBOUNCE_MS)
}

function pick(target: LinkTarget) {
  emit('update:modelValue', target.ref)
  query.value = `${target.label} (${target.detail})`
  results.value = []
  isOpen.value = false
}

function clear() {
  emit('update:modelValue', '')
  query.value = ''
  results.value = []
  isOpen.value = false
}

// A kind change starts a new search: the previous target no longer fits.
watch(() => props.kind, () => {
  if (props.modelValue || query.value) clear()
})

function closeOnOutsideClick(event: MouseEvent) {
  if (root.value && !root.value.contains(event.target as Node)) isOpen.value = false
}
onMounted(() => document.addEventListener('click', closeOnOutsideClick))
onUnmounted(() => {
  document.removeEventListener('click', closeOnOutsideClick)
  if (timer) clearTimeout(timer)
})
</script>

<template>
  <div ref="root" class="relative flex-1">
    <UInput
      v-model="query"
      class="w-full"
      :placeholder="t(`cms.articles.link_placeholder.${kind}`)"
      :loading="isLoading"
      :ui="{ trailing: 'pe-1' }"
      @input="onInput"
      @focus="isOpen = results.length > 0"
    >
      <template v-if="query" #trailing>
        <UButton icon="heroicons:x-mark" variant="link" color="neutral" size="xs" :aria-label="t('cms.remove')" @click="clear" />
      </template>
    </UInput>
    <ul
      v-if="isOpen"
      class="absolute z-50 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-header-300 bg-white shadow-lg dark:border-header-700 dark:bg-header-900"
      role="listbox"
    >
      <li v-if="results.length === 0" class="px-3 py-2 text-center text-sm text-header-600 dark:text-header-300">{{ t('common.no_results') }}</li>
      <li v-for="target in results" :key="target.ref" role="option" :aria-selected="target.ref === modelValue">
        <button
          type="button"
          class="w-full border-b border-header-100 px-3 py-2 text-left transition-colors last:border-b-0 hover:bg-primary-50 dark:border-header-800 dark:hover:bg-primary-950"
          @click="pick(target)"
        >
          <span class="block text-sm font-medium text-header-900 dark:text-header-50">{{ target.label }}</span>
          <span class="block font-mono text-xs text-header-600 dark:text-header-300">{{ target.detail }}</span>
        </button>
      </li>
    </ul>
  </div>
</template>
