<script setup lang="ts">
/**
 * Green "Calendrier public" block of a gameday: what the public calendar shows
 * (name, dates, place, department, water body). Shared by the gamedays form and
 * the competition creation form.
 */
import type { GamedayCalendarFields } from '~/types/gamedays'

const model = defineModel<GamedayCalendarFields>({ required: true })

const { t } = useI18n()

const inputClass = 'w-full px-3 py-2 border border-header-300 dark:border-header-700 rounded-lg bg-white dark:bg-header-900 text-header-900 dark:text-header-50'
const labelClass = 'block text-sm font-medium text-header-900 dark:text-header-50 mb-1'
</script>

<template>
  <div class="p-4 bg-success-50 dark:bg-success-900 rounded-lg border border-success-200 space-y-4">
    <h3 class="text-sm font-semibold text-success-800 dark:text-success-200">{{ t('gamedays.calendar_public') }}</h3>
    <div>
      <label :class="labelClass">{{ t('gamedays.field.nom') }}</label>
      <input v-model="model.nom" type="text" maxlength="80" :class="inputClass">
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label :class="labelClass">{{ t('gamedays.field.date_debut') }}</label>
        <input v-model="model.dateDebut" type="date" :class="inputClass">
      </div>
      <div>
        <label :class="labelClass">{{ t('gamedays.field.date_fin') }}</label>
        <input v-model="model.dateFin" type="date" :class="inputClass">
      </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label :class="labelClass">{{ t('gamedays.field.lieu') }}</label>
        <AdminTextAutocomplete
          :model-value="model.lieu"
          api-url="/admin/gamedays/autocomplete/communes"
          label-field="label"
          detail-field="detail"
          :placeholder="t('gamedays.field.lieu')"
          :maxlength="40"
          @update:model-value="model.lieu = $event"
          @select="(item: { departement?: string }) => { if (item.departement) model.departement = item.departement }"
        />
      </div>
      <div>
        <label :class="labelClass">{{ t('gamedays.field.departement') }}</label>
        <input v-model="model.departement" type="text" maxlength="3" :class="[inputClass, 'w-24 uppercase']">
      </div>
    </div>
    <div>
      <label :class="labelClass">{{ t('gamedays.field.plan_eau') }}</label>
      <input v-model="model.planEau" type="text" maxlength="80" :class="inputClass">
    </div>
  </div>
</template>
