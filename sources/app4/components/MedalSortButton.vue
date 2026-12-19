<template>
  <button type="button" class="inline-flex items-center gap-1 font-semibold hover:text-primary-700 dark:hover:text-primary-300" :class="{ 'text-primary-700 dark:text-primary-300': active }" @click="$emit('click')">
    {{ label }}
    <UIcon :name="!active ? 'i-heroicons-chevron-up-down' : direction === 'asc' ? 'i-heroicons-chevron-up' : 'i-heroicons-chevron-down'" class="size-4" aria-hidden="true" />
  </button>
</template>

<script setup lang="ts">
// Header of a sortable column of the medals catalogue (MED-98): the arrow says which way the column is sorted.
defineProps<{ label: string, active: boolean, direction: 'asc' | 'desc' }>()
defineEmits<{ click: [] }>()
</script>
