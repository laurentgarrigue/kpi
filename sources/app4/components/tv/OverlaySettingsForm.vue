<script setup lang="ts">
import type { OverlayOptionValue, OverlaySettingsData, OverlaySettingsPayload } from '~/types/overlaySettings'

/**
 * Options of the overlays, for an event or for the direct channels (PAGE_INCRUSTATION.md § 7, FEATURE_DIRECT_OVERLAY.md
 * § 5bis). Every option is picked from the list given by the server; « inherit » names the value really applied.
 */
const props = defineProps<{
  data: OverlaySettingsData
  /** Pitches or channels that can have options of their own. */
  scopes: string[]
  /** Label of the general scope (whole event, every channel). */
  generalLabel: string
  saving?: boolean
}>()
const emit = defineEmits<{ save: [payload: OverlaySettingsPayload] }>()

/** '' = general scope. */
const scope = defineModel<string>('scope', { default: '' })

const { t, te } = useI18n()

const BLOCKS = 'blocks'
/** A select accepts no empty value. */
const INHERIT = '__inherit__'
const GENERAL = '__general__'

const options = computed(() => Object.keys(props.data.choices))
const form = ref<Record<string, OverlayOptionValue>>({})
const blocks = ref<string[]>([])

const fill = () => {
  form.value = Object.fromEntries(options.value.map(option => [option, storedOverlaySetting(props.data, scope.value, option) ?? INHERIT]))
  blocks.value = String(storedOverlaySetting(props.data, scope.value, BLOCKS) ?? '').split(',').filter(Boolean)
}
watch([scope, () => props.data], fill, { immediate: true })

const scopeItems = computed(() => [
  { label: props.generalLabel, value: GENERAL },
  ...props.scopes.map(name => ({ label: name, value: name })),
])
const pickScope = (value: unknown) => { scope.value = value === GENERAL ? '' : String(value) }

const valueLabel = (option: string, value: OverlayOptionValue): string => {
  const key = `tv.overlays.choice.${option}.${value}`
  if (te(key)) return t(key)
  return typeof value === 'number' ? t('tv.overlays.seconds', { n: value }) : value
}

const inheritLabel = (option: string): string => {
  const value = inheritedOverlaySetting(props.data, scope.value, option)
  if (value === null) return t('tv.overlays.from_link')
  const label = option === BLOCKS
    ? String(value).split(',').map(block => valueLabel(BLOCKS, block)).join(', ')
    : valueLabel(option, value)
  return t('tv.overlays.inherit', { value: label })
}

const choiceItems = (option: string) => (props.data.choices[option] ?? []).map(value => ({ label: valueLabel(option, value), value }))

/** The list, « inherit » first, plus the stored value when it predates the list. */
const itemsOf = (option: string) => {
  const items = choiceItems(option)
  const stored = storedOverlaySetting(props.data, scope.value, option)
  if (stored !== null && !items.some(item => item.value === stored)) items.push({ label: valueLabel(option, stored), value: stored })
  return [{ label: inheritLabel(option), value: INHERIT as OverlayOptionValue }, ...items]
}

const submit = () => emit('save', {
  pitch: scope.value,
  ...Object.fromEntries(options.value.map(option => [option, form.value[option] === INHERIT ? null : form.value[option] ?? null])),
  [BLOCKS]: blocks.value,
})
</script>

<template>
  <form class="space-y-3" data-testid="overlay-settings" @submit.prevent="submit">
    <UFormField :label="t('tv.overlays.scope')" name="scope" size="sm">
      <USelect :model-value="scope || GENERAL" :items="scopeItems" size="sm" class="w-64" data-testid="setting-scope" @update:model-value="pickScope" />
    </UFormField>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
      <UFormField v-for="option in options" :key="option" :label="t('tv.overlays.field.' + option)" :name="option" size="sm">
        <USelect
          v-if="option === BLOCKS"
          v-model="blocks"
          multiple
          :items="choiceItems(option)"
          :placeholder="inheritLabel(option)"
          size="sm"
          class="w-full"
          :data-testid="`setting-${option}`"
        />
        <USelect v-else v-model="form[option]" :items="itemsOf(option)" size="sm" class="w-full" :data-testid="`setting-${option}`" />
      </UFormField>
    </div>

    <UButton type="submit" size="sm" :loading="saving">{{ t('tv.overlays.save') }}</UButton>
  </form>
</template>
