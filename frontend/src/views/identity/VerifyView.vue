<template>
  <div class="min-vh-100 d-flex align-items-center justify-content-center bg-body-tertiary p-3">
    <CCard class="w-100" style="max-width: 380px">
      <CCardBody class="text-center">
        <CSpinner v-if="loading" color="primary" />
        <template v-else>
          <div class="fw-semibold mb-2">{{ result.school }}</div>
          <div class="rounded py-2 mb-3 fw-bold text-white" :class="result.valid ? 'bg-success' : 'bg-danger'">
            {{ result.valid ? '✓' : '✕' }} {{ t(`identity.verify.${result.status}`) }}
          </div>
          <template v-if="result.valid">
            <img v-if="result.photo" :src="result.photo" alt="" class="rounded border mb-2" style="width: 120px; height: 150px; object-fit: cover" />
            <h5 class="mb-0">{{ result.full_name }}</h5>
            <div class="text-muted mb-2">{{ t(`identity.categories.${result.category}`) }}</div>
            <CTable small bordered class="text-start mb-0">
              <tbody>
                <tr><th>{{ t('identity.fields.number') }}</th><td>{{ result.number }}</td></tr>
                <tr v-if="result.unit"><th>{{ t('identity.fields.unit') }}</th><td>{{ result.unit }}</td></tr>
                <tr><th>{{ t('identity.card.validUntil') }}</th><td>{{ result.valid_until }}</td></tr>
              </tbody>
            </CTable>
          </template>
          <div v-if="result.serial_number" class="small text-muted mt-2 font-monospace">{{ result.serial_number }}</div>
        </template>
      </CCardBody>
    </CCard>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import identity from '@/services/identity'

const route = useRoute()
const { t } = useI18n()
const loading = ref(true)
const result = ref({ valid: false, status: 'not_found' })

onMounted(async () => {
  try {
    result.value = await identity.verify(route.params.school, route.params.token)
  } catch (e) {
    result.value = e.response?.status === 404 ? e.response.data : { valid: false, status: 'unavailable' }
  } finally {
    loading.value = false
  }
})
</script>
