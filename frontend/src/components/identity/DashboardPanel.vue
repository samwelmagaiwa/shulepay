<template>
  <div v-if="!data" class="text-center py-5"><CSpinner color="primary" /></div>
  <template v-else>
    <XStats :cards="cards" />

    <div v-if="canManage" class="d-flex flex-wrap gap-2 mb-3">
      <CButton color="primary" size="sm" @click="$emit('register')">＋ {{ t('identity.actions.register') }}</CButton>
      <CButton color="secondary" variant="outline" size="sm" @click="$emit('open-status', 'pending_approval')">{{ t('identity.status.pending_approval') }} ({{ data.cards.pending_approval }})</CButton>
      <CButton color="secondary" variant="outline" size="sm" @click="$emit('open-status', 'approved')">{{ t('identity.actions.printQueue') }} ({{ data.cards.approved }})</CButton>
    </div>

    <CRow class="g-3">
      <CCol lg="6">
        <CCard class="h-100">
          <CCardHeader class="fw-semibold">{{ t('identity.dashboard.recentIdentities') }}</CCardHeader>
          <CCardBody class="p-0">
            <CTable small hover responsive bordered class="mb-0">
              <tbody>
                <tr v-for="p in data.recent_identities" :key="p.id" role="button" tabindex="0" @click="$emit('open', p.id)" @keydown.enter="$emit('open', p.id)">
                  <td><div class="fw-semibold">{{ p.full_name }}</div><small class="text-muted">{{ p.number }}</small></td>
                  <td>{{ t(`identity.categories.${p.category}`) }}</td>
                  <td class="text-end"><span v-if="p.card" :class="STATUS_PILL[p.card.effective_status]">{{ t(`identity.status.${p.card.effective_status}`) }}</span></td>
                </tr>
                <tr v-if="!data.recent_identities.length"><td class="text-center text-muted py-3">{{ t('identity.empty') }}</td></tr>
              </tbody>
            </CTable>
          </CCardBody>
        </CCard>
      </CCol>
      <CCol lg="6">
        <CCard class="h-100">
          <CCardHeader class="fw-semibold">{{ t('identity.dashboard.recentActivity') }}</CCardHeader>
          <CCardBody class="p-0">
            <CTable small responsive bordered class="mb-0">
              <tbody>
                <tr v-for="e in data.recent_activity" :key="e.id">
                  <td><div class="fw-semibold">{{ e.name || '—' }}</div><small class="text-muted">{{ e.user }}</small></td>
                  <td>{{ t(`identity.events.${e.action}`) }}</td>
                  <td class="text-end text-muted small">{{ new Date(e.at).toLocaleString() }}</td>
                </tr>
                <tr v-if="!data.recent_activity.length"><td class="text-center text-muted py-3">{{ t('identity.empty') }}</td></tr>
              </tbody>
            </CTable>
          </CCardBody>
        </CCard>
      </CCol>
    </CRow>
  </template>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import XStats from '@/components/XStats.vue'
import identity from '@/services/identity'
import { STATUS_PILL } from '@/utils/identityRoles'
import { useNotify } from '@/composables/useNotify'

defineProps({ canManage: Boolean })
defineEmits(['register', 'open', 'open-status'])

const { t } = useI18n()
const data = ref(null)

const cards = computed(() => {
  const by = data.value.by_category
  const c = data.value.cards
  return [
    { label: t('identity.dashboard.total'), value: data.value.total, tone: 'blue' },
    { label: t('identity.dashboard.students'), value: by.student },
    { label: t('identity.dashboard.staff'), value: by.teaching + by.administrative },
    { label: t('identity.dashboard.workers'), value: by.non_teaching + by.security },
    { label: t('identity.dashboard.activeCards'), value: c.active, tone: 'green' },
    { label: t('identity.status.pending_approval'), value: c.pending_approval, tone: 'amber' },
    { label: t('identity.dashboard.expiredRevoked'), value: c.expired + c.revoked, tone: 'red' },
    { label: t('identity.dashboard.expiringSoon'), value: data.value.expiring_soon, tone: 'amber' },
  ]
})

async function load() {
  try {
    data.value = await identity.dashboard()
  } catch (e) {
    useNotify().fromError(e)
  }
}
onMounted(load)
defineExpose({ load })
</script>
