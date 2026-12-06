<script setup lang="ts">
import { documentType } from '~/utils/cms'

// Icon of the type of a document of the media library (ADM-CMS-32): badge of the colour of its family bearing its
// extension (assets/css/document-links.css, same as the links of the editor and of the site). Decorative: the name
// of the file is always written next to it.
const props = defineProps<{ name: string, large?: boolean }>()
const type = computed(() => documentType(props.name))
</script>

<template>
  <span
    v-if="type"
    class="kpi-doc-badge"
    :class="[`kpi-doc-badge--${type.family}`, { 'kpi-doc-badge--large': large }]"
    aria-hidden="true"
    data-testid="document-badge"
  >{{ type.extension }}</span>
  <UIcon v-else name="heroicons:document" :class="large ? 'h-10 w-10' : 'h-4 w-4'" aria-hidden="true" />
</template>
