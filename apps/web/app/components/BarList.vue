<template>
  <p v-if="!items.length" class="text-sm opacity-60">Todavía no hay entregas.</p>
  <ul v-else class="space-y-3">
    <li v-for="item in items" :key="item.name">
      <div class="flex justify-between text-sm">
        <span class="truncate pr-2">{{ item.name }}</span>
        <span class="shrink-0 font-semibold">{{ formatKg(item.kg) }}</span>
      </div>
      <div class="mt-1 h-2 rounded-full bg-base-200">
        <div class="h-2 rounded-full bg-primary" :style="{ width: `${(item.kg / max) * 100}%` }" />
      </div>
    </li>
  </ul>
</template>

<script setup lang="ts">
// Barras horizontales sencillas para comparar kilos.
const props = defineProps<{ items: { name: string; kg: number }[] }>()
const max = computed(() => Math.max(1, ...props.items.map(item => item.kg)))
</script>
