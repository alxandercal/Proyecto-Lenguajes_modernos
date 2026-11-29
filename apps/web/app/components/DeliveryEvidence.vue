<template>
 <section class="rounded-box border border-info/40 bg-info/10 p-4">
 <h2 class="font-bold">Evidencia de entrega</h2>
 <p v-if="error" class="text-sm opacity-70">{{ error }}</p>
 <dl v-else-if="pickup" class="mt-2 grid gap-2 text-sm sm:grid-cols-2">
 <div>
 <dt class="opacity-60">Recibió</dt>
 <dd class="font-semibold">{{ pickup.receivedBy }}</dd>
 </div>
 <div>
 <dt class="opacity-60">Organización</dt>
 <dd class="font-semibold">{{ pickup.receiverName }}</dd>
 </div>
 <div>
 <dt class="opacity-60">Fecha</dt>
 <dd class="font-semibold">{{ formatDate(pickup.deliveredAt) }}</dd>
 </div>
 <div>
 <dt class="opacity-60">Kilos recuperados</dt>
 <dd class="font-semibold">{{ formatKg(pickup.quantityKg) }}</dd>
 </div>
 <div v-if="pickup.note" class="sm:col-span-2">
 <dt class="opacity-60">Nota</dt>
 <dd>{{ pickup.note }}</dd>
 </div>
 <div v-if="pickup.evidenceUrl" class="sm:col-span-2">
 <a :href="pickup.evidenceUrl" target="_blank" rel="noopener" class="link link-primary">
 Ver foto de evidencia
 </a>
 </div>
 </dl>
 <div v-else class="skeleton mt-2 h-16 w-full" />
 </section>
</template>
<script setup lang="ts">
import type { Pickup } from '~/types'
// Muestra quién recibió y cuándo. Solo la ven el donador, el receptor y el ADMIN.
const props = defineProps<{ donationId: string }>()
const pickup = ref<Pickup | null>(null)
const error = ref('')
onMounted(async () => {
 try {
 pickup.value = await useApi().request<Pickup>(`/pickups/${props.donationId}`)
 }catch (e) {
 error.value = (e as Error).message
 }
})
</script>