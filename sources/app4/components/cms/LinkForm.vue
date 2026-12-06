<script setup lang="ts">
import { fileNameOf, isMediaDocument, opensInNewTab, type LinkDraft } from '~/utils/cms'

// Text, address and new tab of a link of the rich text editor (ADM-CMS-17), in the link popover and in the dialog
// of the toolbar. `auto`: the new tab follows the address until it is changed by hand (a new link).
// A link to a document of the media library shows it (icon, name); `browse` asks the editor to pick a media for the
// link from the library, with what is typed so far (ADM-CMS-31).
const props = defineProps<{ initial: LinkDraft, auto?: boolean }>()
const emit = defineEmits<{ apply: [draft: LinkDraft], remove: [], browse: [draft: LinkDraft] }>()
const { t } = useI18n()

const text = ref(props.initial.text)
const href = ref(props.initial.href)
const newTab = ref(props.initial.newTab)
const newTabTouched = ref(!props.auto)

watch(href, (value) => {
  if (!newTabTouched.value) newTab.value = opensInNewTab(value)
})

const document = computed(() => (isMediaDocument(href.value) ? fileNameOf(href.value) : ''))

function toggleNewTab(value: boolean | 'indeterminate') {
  newTabTouched.value = true
  newTab.value = value === true
}
</script>

<template>
  <form class="space-y-2" @submit.prevent="emit('apply', { text, href, newTab })">
    <p v-if="document" class="flex items-center gap-2 text-sm" data-testid="link-document">
      <CmsDocumentBadge :name="document" />
      <span class="truncate font-medium">{{ document }}</span>
    </p>
    <UFormField :label="t('cms.editor.link_text')" size="sm">
      <UInput v-model="text" class="w-full" size="sm" data-testid="link-text" />
    </UFormField>
    <UFormField :label="t('cms.editor.url')" :help="t('cms.editor.link_help')" size="sm">
      <UInput v-model="href" class="w-full" size="sm" placeholder="https://… ou /competitions/…" data-testid="link-href" />
    </UFormField>
    <UCheckbox :model-value="newTab" :label="t('cms.editor.link_new_tab')" size="sm" data-testid="link-new-tab" @update:model-value="toggleNewTab" />
    <UButton
      size="xs"
      variant="outline"
      color="neutral"
      icon="heroicons:photo"
      :aria-label="t(document ? 'cms.editor.link_change_document' : 'cms.editor.link_browse')"
      data-testid="link-browse"
      @click="emit('browse', { text, href, newTab })"
    >{{ t(document ? 'cms.editor.link_change_document' : 'cms.editor.link_browse') }}</UButton>
    <div class="flex flex-wrap gap-2">
      <UButton type="submit" size="xs" :aria-label="t('cms.editor.link_apply')">{{ t('cms.editor.link_apply') }}</UButton>
      <UButton v-if="initial.href" size="xs" variant="outline" color="neutral" icon="heroicons:link-slash" :aria-label="t('cms.editor.link_remove')" @click="emit('remove')">{{ t('cms.editor.link_remove') }}</UButton>
    </div>
  </form>
</template>
