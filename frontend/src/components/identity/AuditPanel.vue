<template>
  <XBar :meta="meta" v-model:per-page="perPage" :filters-active="!!action" @page="load" @update:per-page="load(1)">
    <template #search>
      <CFormSelect v-model="action" :aria-label="t('identity.audit.action')" @update:modelValue="load(1)">
        <option value="">{{ t('identity.all') }}</option>
        <option v-for="a in ACTIONS" :key="a" :value="a">{{ t(`identity.events.${a}`) }}</option>
      </CFormSelect>
    </template>
  </XBar>
  <XGrid :columns="columns" :rows="rows" :loading="loading" :empty="t('identity.empty')" :min-width="900">
    <template #cell-at="{ row }"><span class="xg-mono">{{ new Date(row.at).toLocaleString() }}</span></template>
    <template #cell-action="{ row }">{{ t(`identity.events.${row.action}`) }}</template>
  </XGrid>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import XBar from '@/components/XBar.vue'
import XGrid from '@/components/XGrid.vue'
import identity from '@/services/identity'
import { useNotify } from '@/composables/useNotify'

const ACTIONS = ['registered', 'updated', 'created', 'submit', 'approve', 'reject', 'print', 'activate', 'suspend', 'reactivate', 'revoke', 'lost', 'replaced']

const { t } = useI18n()
const rows = ref([])
const meta = ref({})
const perPage = ref('20')
const action = ref('')
const loading = ref(false)
const columns = computed(() => [
  { key: 'at', label: t('identity.audit.time'), w: '170px' },
  { key: 'action', label: t('identity.audit.action'), w: '1fr' },
  { key: 'name', label: t('identity.fields.name'), w: '1.4fr' },
  { key: 'serial', label: t('identity.fields.serial'), w: '1.2fr' },
  { key: 'user', label: t('identity.audit.user'), w: '1fr' },
  { key: 'note', label: t('identity.reason'), w: '1.2fr' },
  { key: 'ip', label: 'IP', w: '120px' },
])

async function load(page = 1) {
  loading.value = true
  try {
    const res = await identity.audit({ page, per_page: perPage.value, action: action.value || undefined })
    rows.value = res.data
    meta.value = res.meta
  } catch (e) {
    useNotify().fromError(e)
  } finally {
    loading.value = false
  }
}
onMounted(() => load(1))
</script>
