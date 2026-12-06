<script setup lang="ts">
import { normalizeKeyword } from '~/utils/cms'

// Keywords of a media (PAGE_CMS.md § 4, ADM-CMS-27): chips that can be removed, a field that adds what is typed on
// Enter, comma or leaving the field (completion from the known keywords), and the known keywords not chosen yet, to
// add in one click.
const keywords = defineModel<string[]>({ required: true })
const props = withDefaults(defineProps<{ suggestions?: string[], label?: string }>(), { suggestions: () => [], label: '' })
const { t } = useI18n()

const SHOWN_SUGGESTIONS = 12
const draft = ref('')
const listId = useId()
const remaining = computed(() => props.suggestions.filter(keyword => !keywords.value.includes(keyword)))

function add(values: string[]) {
  const added = values.map(normalizeKeyword).filter(keyword => keyword !== '' && !keywords.value.includes(keyword))
  if (added.length > 0) keywords.value = [...keywords.value, ...new Set(added)]
}

function commit() {
  add(draft.value.split(','))
  draft.value = ''
}

/** A comma closes the keywords typed before it. */
function onInput(value: string) {
  const parts = value.split(',')
  draft.value = parts.pop() ?? ''
  add(parts)
}

function remove(keyword: string) {
  keywords.value = keywords.value.filter(item => item !== keyword)
}
</script>

<template>
  <div class="space-y-2" data-testid="keywords-input">
    <ul v-if="keywords.length > 0" class="flex flex-wrap gap-1" :aria-label="label || t('cms.media.keywords')">
      <li v-for="keyword in keywords" :key="keyword">
        <UBadge color="primary" variant="soft" class="gap-1">
          {{ keyword }}
          <button type="button" class="leading-none" :aria-label="t('cms.media.keyword_remove', { keyword })" @click="remove(keyword)">
            <UIcon name="heroicons:x-mark" class="h-3 w-3" />
          </button>
        </UBadge>
      </li>
    </ul>
    <UInput
      :model-value="draft"
      :list="listId"
      :placeholder="t('cms.media.keyword_placeholder')"
      :aria-label="label || t('cms.media.keywords')"
      class="w-full"
      data-testid="keywords-field"
      @update:model-value="onInput(String($event ?? ''))"
      @keydown.enter.prevent="commit"
      @blur="commit"
    />
    <datalist :id="listId">
      <option v-for="keyword in remaining" :key="keyword" :value="keyword" />
    </datalist>
    <div v-if="remaining.length > 0" class="flex flex-wrap gap-1" data-testid="keywords-suggestions">
      <UButton
        v-for="keyword in remaining.slice(0, SHOWN_SUGGESTIONS)"
        :key="keyword"
        size="xs"
        color="neutral"
        variant="outline"
        icon="heroicons:plus"
        :aria-label="t('cms.media.keyword_add', { keyword })"
        @click="add([keyword])"
      >{{ keyword }}</UButton>
    </div>
  </div>
</template>
