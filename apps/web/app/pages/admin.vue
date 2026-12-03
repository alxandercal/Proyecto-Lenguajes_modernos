<template>
  <div class="space-y-5">
    <RoleNotice
      v-if="auth.ready && auth.role !== 'ADMIN'"
      message="Los indicadores globales son para el administrador."
    />

    <template v-else>
      <div>
        <h1 class="page-title">Indicadores de impacto</h1>
        <p class="opacity-70">Toda la plataforma ReFood Connect</p>
      </div>
      <div v-if="error" role="alert" class="alert alert-error">{{ error }}</div>
      <div v-if="!metrics && !error" class="skeleton h-40 w-full" />

      <template v-if="metrics">
        <div class="grid grid-cols-2 gap-3 md:grid-cols-6">
          <div class="panel col-span-2 !border-primary !bg-primary !p-4 text-primary-content">
            <p class="text-xs opacity-80">Alimento recuperado</p>
            <p class="text-4xl font-black">{{ formatKg(metrics.kgRecovered) }}</p>
            <p class="text-sm opacity-80">en {{ metrics.deliveries }} entregas</p>
          </div>
          <div v-for="(value, key) in metrics.statusCounts" :key="key" class="panel !p-4">
            <p class="text-xs opacity-60">{{ statusName[key] }}</p>
            <p class="text-2xl font-black">{{ value }}</p>
          </div>
        </div>

        <div class="grid gap-5 lg:grid-cols-3">
          <section class="panel">
            <h2 class="mb-3 font-bold">Kilos por categoría</h2>
            <BarList :items="metrics.byCategory.map(i => ({ name: i.label, kg: i.kg }))" />
          </section>
          <section class="panel">
            <h2 class="mb-3 font-bold">Kilos por zona</h2>
            <BarList :items="(metrics.byZone ?? []).map(i => ({ name: i.label, kg: i.kg }))" />
          </section>
          <section class="panel">
            <h2 class="mb-3 font-bold">Donadores con más kilos</h2>
            <BarList :items="metrics.topDonors ?? []" />
          </section>
        </div>

        <section class="panel overflow-x-auto">
          <h2 class="mb-3 font-bold">Entregas recientes</h2>
          <table class="table table-sm">
            <thead><tr><th>Donación</th><th>Donador</th><th>Receptor</th><th>Kilos</th><th>Fecha</th></tr></thead>
            <tbody>
              <tr v-for="pickup in metrics.recentPickups" :key="pickup.id">
                <td>{{ pickup.donationTitle }}</td>
                <td>{{ pickup.donorName }}</td>
                <td>{{ pickup.receiverName }}</td>
                <td>{{ formatKg(pickup.quantityKg) }}</td>
                <td>{{ formatDate(pickup.deliveredAt) }}</td>
              </tr>
            </tbody>
          </table>
        </section>
      </template>
    </template>
  </div>
</template>

<script setup lang="ts">
import type { Metrics } from '~/types'
import { useAuthStore } from '~/stores/auth'

// Indicadores globales para el ADMIN.
const auth = useAuthStore()
const metrics = ref<Metrics | null>(null)
const error = ref('')
const statusName: Record<string, string> = {
  PUBLISHED: 'Publicadas',
  RESERVED: 'Reservadas',
  DELIVERED: 'Entregadas',
  CANCELLED: 'Canceladas'
}

onMounted(async () => {
  await auth.whenReady()
  if (auth.role !== 'ADMIN') return
  try {
    metrics.value = await useApi().request<Metrics>('/metrics')
  } catch (e) {
    error.value = (e as Error).message
  }
})
</script>
