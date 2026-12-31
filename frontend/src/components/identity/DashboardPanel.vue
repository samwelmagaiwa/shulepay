<template>
  <div v-if="!data" class="text-center py-5"><CSpinner color="primary" /></div>
  <template v-else>
    <XStats :cards="cards" />

    <div v-if="canManage" class="d-flex flex-wrap gap-2 mb-3">
      <CButton color="primary" size="sm" @click="$emit('register')">＋ {{ t('identity.actions.register') }}</CButton>
      <CButton color="secondary" variant="outline" size="sm" @click="$emit('open-status', 'pending_approval')">{{ t('identity.status.pending_approval') }} ({{ data.cards.pending_approval }})</CButton>
      <CButton color="secondary" variant="outline" size="sm" @click="$emit('open-status', 'approved')">{{ t('identity.actions.printQueue') }} ({{ data.cards.approved }})</CButton>
    </div>

    <CRow class="g-2">
      <CCol xl="6">
        <div class="xg-toolbar"><span class="fw-semibold small py-1">{{ t('identity.dashboard.recentIdentities') }}</span></div>
        <XGrid :columns="identityColumns" :rows="data.recent_identities" :empty="t('identity.empty')" :min-width="520" @update:selected-id="$emit('open', $event)">
          <template #cell-status="{ row }"><span v-if="row.card" :class="STATUS_PILL[row.card.effective_status]">{{ t(`identity.status.${row.card.effective_status}`) }}</span></template>
        </XGrid>
      </CCol>
      <CCol xl="6">
        <div class="xg-toolbar"><span class="fw-semibold small py-1">{{ t('identity.dashboard.recentActivity') }}</span></div>
        <XGrid :columns="activityColumns" :rows="data.recent_activity" :empty="t('identity.empty')" :min-width="520" />
      </CCol>
    </CRow>
  </template>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import XGrid from '@/components/XGrid.vue'
import XStats from '@/components/XStats.vue'
import identity from '@/services/identity'
import { STATUS_PILL } from '@/utils/identityRoles'
import { useNotify } from '@/composables/useNotify'

defineProps({ canManage: Boolean })
defineEmits(['register', 'open', 'open-status'])

const { t } = useI18n()
const data = ref(null)

const identityColumns = computed(() => [
  { key: 'full_name', label: t('identity.fields.name'), w: '1.6fr' },
  { key: 'number', label: t('identity.fields.number'), w: '1.2fr' },
  { key: 'category', label: t('identity.fields.category'), w: '1fr', value: (p) => t(`identity.categories.${p.category}`) },
  { key: 'status', label: t('common.status'), w: '1fr' },
])
const activityColumns = computed(() => [
  { key: 'name', label: t('identity.fields.name'), w: '1.4fr' },
  { key: 'action', label: t('identity.audit.action'), w: '1fr', value: (e) => t(`identity.events.${e.action}`) },
  { key: 'user', label: t('identity.audit.user'), w: '1fr' },
  { key: 'at', label: t('identity.audit.time'), w: '1.3fr', value: (e) => new Date(e.at).toLocaleString() },
])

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
