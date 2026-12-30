<template>
  <div v-if="!data" class="text-center py-5"><CSpinner color="primary" /></div>
  <template v-else>
    <div class="text-end mb-2"><CButton color="secondary" variant="outline" size="sm" @click="printing = true">🖨 {{ t('printing.print') }}</CButton></div>
    <CTable bordered hover responsive small>
      <thead>
        <tr><th v-for="c in columns" :key="c.label" :class="c.align === 'end' ? 'text-end' : ''">{{ c.label }}</th></tr>
      </thead>
      <tbody>
        <tr v-for="row in data.by_category" :key="row.category">
          <td v-for="c in columns" :key="c.label" :class="c.align === 'end' ? 'text-end' : ''">{{ c.value(row) }}</td>
        </tr>
      </tbody>
    </CTable>
    <CTable bordered responsive small class="w-auto mt-3">
      <thead><tr><th>{{ t('identity.reports.month') }}</th><th class="text-end">{{ t('identity.reports.issued') }}</th><th class="text-end">{{ t('identity.status.printed') }}</th></tr></thead>
      <tbody>
        <tr v-for="m in data.by_month" :key="m.month"><td>{{ m.month }}</td><td class="text-end">{{ m.issued }}</td><td class="text-end">{{ m.printed }}</td></tr>
      </tbody>
    </CTable>
    <PrintSheet v-model="printing" :title="t('identity.tabs.reports')" :columns="columns" :rows="data.by_category" />
  </template>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PrintSheet from '@/components/PrintSheet.vue'
import identity from '@/services/identity'
import { useNotify } from '@/composables/useNotify'

const { t } = useI18n()
const data = ref(null)
const printing = ref(false)
const columns = computed(() => [
  { label: t('identity.fields.category'), value: (r) => t(`identity.categories.${r.category}`) },
  { label: t('identity.reports.registered'), value: (r) => r.registered, align: 'end' },
  ...['active', 'pending', 'expired', 'lost', 'revoked', 'replaced'].map((k) => ({
    label: t(`identity.status.${k === 'pending' ? 'pending_approval' : k}`), value: (r) => r[k], align: 'end',
  })),
])

onMounted(async () => {
  try {
    data.value = await identity.reports()
  } catch (e) {
    useNotify().fromError(e)
  }
})
</script>
