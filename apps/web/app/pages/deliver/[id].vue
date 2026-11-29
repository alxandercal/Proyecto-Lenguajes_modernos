<template>
 <div class="mx-auto max-w-xl space-y-4">
 <NuxtLink to="/donor" class="link link-primary text-sm">← Mi panel</NuxtLink>
 <RoleNotice v-if="auth.ready && auth.role !== 'DONOR'" message="Solo el donador confirma la entrega." />
 <form v-else class="panel space-y-4" @submit.prevent="confirmDelivery">
 <h1 class="page-title">Confirmar entrega</h1>
 <div v-if="donation" class="rounded-box bg-base-200 p-3 text-sm">
 <p class="font-bold">{{ donation.title }}</p>
 <p class="opacity-70">
 {{ formatQuantity(donation.quantity, donation.unit) }} · ≈ {{ formatKg(donation.quantityKg) }}
 </p>
 <p class="opacity-70">Reservada por {{ donation.reservedByName }}</p>
 </div>
 <label class="block">
 <span class="text-sm font-medium">Nombre de quien recibió</span>
 <input v-model="receivedBy" class="input mt-1 w-full" required minlength="3" maxlength="80" />
 </label>
 <label class="block">
 <span class="text-sm font-medium">Nota (opcional)</span>
 <textarea
 v-model="note"
 class="textarea mt-1 w-full"
 maxlength="300"
 placeholder="Ej. Se entregó completo"
 />
 </label>
 <label class="block">
 <span class="text-sm font-medium">Enlace a la foto de evidencia (opcional)</span>
 <input
 v-model="evidenceUrl"
 type="url"
 class="input mt-1 w-full"
 placeholder="https://..."
 pattern="https://.*"
 />
 <span class="text-xs opacity-60">Sube la foto a Drive o Google Fotos y pega el enlace compartido.</span>
 </label>
 <div v-if="error" role="alert" class="alert alert-error text-sm">{{ error }}</div>
 <button class="btn btn-primary w-full" :disabled="sending || donation?.status !== 'RESERVED'">
 {{ sending ? 'Guardando...' : 'Confirmar entrega' }}
 </button>
 </form>
 </div>
</template>
<script setup lang="ts">
import type { Donation, Pickup } from '~/types'
import { useAuthStore } from '~/stores/auth'
const auth = useAuthStore()
const route = useRoute()
const { request } = useApi()
const id = String(route.params.id)
const donation = ref<Donation | null>(null)
const receivedBy = ref('')
const note = ref('')
const evidenceUrl = ref('')
const error = ref('')
const sending = ref(false)
onMounted(async () => {
     await auth.whenReady()
 try {
 donation.value = await request<Donation>(`/donations/${id}`)
 if (donation.value.status !== 'RESERVED') {
 error.value = 'Solo se confirma la entrega de una donación reservada.'
 }
 } catch (e) {
 error.value = (e as Error).message
 }
})
async function confirmDelivery() {
 sending.value = true
 error.value = ''
 try {
 await request<Pickup>('/pickups', {
 method: 'POST',
 body: { donationId: id, receivedBy: receivedBy.value, note: note.value, evidenceUrl: evidenceUrl.value }
 })
 await navigateTo(`/donations/${id}`)
 } catch (e) {
 error.value = (e as Error).message
 } finally {
 sending.value = false
 }
}
</script>