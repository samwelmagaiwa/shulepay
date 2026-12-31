<template>
  <div v-if="!data" class="text-center py-5"><CSpinner color="primary" /></div>
  <template v-else>
    <XStats :cards="stats" />
    <CRow class="g-2">
      <CCol xl="9">
        <div class="xg-toolbar">
          <span class="fw-semibold small">{{ t('identity.fields.category') }}</span>
          <button type="button" class="xg-tb-btn" @click="printing = true">🖨 {{ t('printing.print') }}</button>
        </div>
        <XGrid :columns="columns" :rows="categoryRows" row-key="category" :row-class="totalClass" :min-width="820" />
      </CCol>
      <CCol xl="3">
        <div class="xg-toolbar"><span class="fw-semibold small py-1">{{ t('identity.reports.month') }}</span></div>
        <XGrid :columns="monthColumns" :rows="data.by_month" row-key="month" :min-width="240" />
      </CCol>
    </CRow>
    <PrintSheet v-model="printing" :title="t('identity.tabs.reports')" :columns="columns" :rows="categoryRows" />
  </template>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PrintSheet from '@/components/PrintSheet.vue'
import XGrid from '@/components/XGrid.vue'
import XStats from '@/components/XStats.vue'
import identity from '@/services/identity'
import { useNotify } from '@/composables/useNotify'

const COUNTS = ['registered', 'active', 'pending', 'expired', 'lost', 'revoked', 'replaced']
const TONES = { registered: 'blue', active: 'green', pending: 'amber', expired: 'red', lost: 'red', revoked: 'red' }

const { t } = useI18n()
const data = ref(null)
const printing = ref(false)

const label = (k) => (k === 'registered' ? t('identity.reports.registered') : t(`identity.status.${k === 'pending' ? 'pending_approval' : k}`))
const totals = computed(() => Object.fromEntries(COUNTS.map((k) => [k, data.value.by_category.reduce((sum, r) => sum + Number(r[k] || 0), 0)])))
const stats = computed(() => COUNTS.map((k) => ({ label: label(k), value: totals.value[k], tone: TONES[k] })))
const categoryRows = computed(() => [...data.value.by_category, { category: 'total', ...totals.value }])
const columns = computed(() => [
  { key: 'category', label: t('identity.fields.category'), w: '1.8fr', value: (r) => (r.category === 'total' ? t('identity.reports.total') : t(`identity.categories.${r.category}`)) },
  ...COUNTS.map((k) => ({ key: k, label: label(k), w: 'minmax(90px, 1fr)', align: 'end', value: (r) => r[k] })),
])
const monthColumns = computed(() => [
  { key: 'month', label: t('identity.reports.month'), w: '1.2fr' },
  { key: 'issued', label: t('identity.reports.issued'), w: '1fr', align: 'end' },
  { key: 'printed', label: t('identity.status.printed'), w: '1fr', align: 'end' },
])
const totalClass = (r) => (r.category === 'total' ? 'fw-bold' : '')

onMounted(async () => {
  try {
    data.value = await identity.reports()
  } catch (e) {
    useNotify().fromError(e)
  }
})
</script>
