<script setup>
/** Fuel logs of one vehicle, with the consumption worked out from full-tank fills. */
import { ref, computed, watch, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import { useNotify } from '@/composables/useNotify'
import XGrid from '@/components/XGrid.vue'

const props = defineProps({
  /** [{ id, plate_number, make, model }] */
  vehicles: { type: Array, required: true },
})

const { t } = useI18n()
const notify = useNotify()

const vehicleId = ref('')
const range = ref({ from: '', to: '' })
const logs = ref([])
const summary = ref(null)
const loading = ref(false)

const formOpen = ref(false)
const editing = ref(null)
const saving = ref(false)
const form = ref({})
const errors = ref({})
const firstError = (field) => errors.value[field]?.[0]

const money = (cents) => 'TZS ' + ((cents || 0) / 100).toLocaleString()
const num = (n, digits = 2) => (n === null || n === undefined ? '—' : Number(Number(n).toFixed(digits)).toLocaleString())
const selected = computed(() => props.vehicles.find((v) => String(v.id) === String(vehicleId.value)))
const today = () => new Date().toISOString().slice(0, 10)

async function load() {
  logs.value = []
  summary.value = null
  if (!vehicleId.value) return
  loading.value = true
  try {
    const params = {}
    if (range.value.from) params.from = range.value.from
    if (range.value.to) params.to = range.value.to
    const res = (await api.get(`/transport/vehicles/${vehicleId.value}/fuel`, { params })).data
    logs.value = res.data
    summary.value = res.summary
  } catch (e) {
    await notify.fromError(e)
  } finally {
    loading.value = false
  }
}

// Fuel bought, read from the Expenses page: per vehicle, when it was refuelled, what it cost and how long a fill lasted.
const expenseFuel = ref(null)
const expenseLoading = ref(false)
async function loadExpenseFuel() {
  expenseLoading.value = true
  try {
    const params = {}
    if (vehicleId.value) params.vehicle_id = vehicleId.value
    if (range.value.from) params.from = range.value.from
    if (range.value.to) params.to = range.value.to
    expenseFuel.value = (await api.get('/transport/fuel/from-expenses', { params })).data.data
  } catch (e) {
    await notify.fromError(e)
  } finally {
    expenseLoading.value = false
  }
}
// shown only when the report spans more than one school ("all schools")
const manySchools = computed(() => new Set((expenseFuel.value?.vehicles || []).map((v) => v.school_id)).size > 1)
// Same grids as the Vehicles tab: header, striped rows, a pill for the source.
const expenseColumns = computed(() => [
  { key: 'date', label: t('transport.fuel.fromExpenses.date'), w: 'minmax(100px, 1fr)' },
  { key: 'amount_cents', label: t('transport.fuel.fromExpenses.amount'), w: 'minmax(120px, 1.1fr)', align: 'end' },
  { key: 'litres', label: t('transport.fuel.fromExpenses.litres'), w: 'minmax(90px, .8fr)', align: 'end' },
  { key: 'price_per_litre_cents', label: t('transport.fuel.fromExpenses.pricePerLitre'), w: 'minmax(120px, 1fr)', align: 'end' },
  { key: 'days_since_previous', label: t('transport.fuel.fromExpenses.gap'), w: 'minmax(150px, 1.2fr)', align: 'end' },
  { key: 'recorded_by', label: t('transport.fuel.fromExpenses.recordedBy'), w: 'minmax(120px, 1.2fr)' },
  { key: 'source', label: t('transport.fuel.fromExpenses.sourceCol'), w: 'minmax(130px, 1fr)' },
])
const logColumns = computed(() => [
  { key: 'fuelled_on', label: t('transport.fuel.date'), w: 'minmax(110px, 1.1fr)' },
  { key: 'litres', label: t('transport.fuel.litres'), w: 'minmax(80px, .8fr)', align: 'end' },
  { key: 'cost_cents', label: t('transport.fuel.cost'), w: 'minmax(120px, 1fr)', align: 'end' },
  { key: 'odometer_km', label: t('transport.fuel.odometer'), w: 'minmax(100px, 1fr)', align: 'end' },
  { key: 'km_per_litre', label: t('transport.fuel.kmPerL'), w: 'minmax(80px, .8fr)', align: 'end' },
  { key: 'station', label: t('transport.fuel.station'), w: 'minmax(110px, 1fr)' },
])
const logMenu = () => [
  { label: '✏️ ' + t('transport.fuel.edit'), run: openForm },
  { label: '🗑️ ' + t('transport.fuel.delete'), run: remove, danger: true },
]
const avgDays = (v) => (v.avg_days_between === null ? '—' : t('transport.fuel.fromExpenses.days', { n: num(v.avg_days_between, 1) }))
const litresText = (l) => (l === null || l === undefined ? '—' : `${num(l, 2)} L`)
const daysText = (n) => (n === null || n === undefined ? '—' : t('transport.fuel.fromExpenses.days', { n }))
onMounted(loadExpenseFuel)
watch([vehicleId, () => range.value.from, () => range.value.to], loadExpenseFuel)

// Watched, not read in @change: CFormSelect emits `change` before it updates the v-model.
watch(vehicleId, load)
watch(() => [range.value.from, range.value.to], load)

function openForm(log = null) {
  editing.value = log
  errors.value = {}
  form.value = log
    ? { fuelled_on: log.fuelled_on, litres: log.litres, cost: log.cost_cents / 100, odometer_km: log.odometer_km,
        full_tank: log.full_tank, station: log.station ?? '', driver_name: log.driver_name ?? '', notes: log.notes ?? '' }
    : { fuelled_on: today(), litres: '', cost: '', odometer_km: logs.value[0]?.odometer_km ?? '',
        full_tank: true, station: '', driver_name: selected.value?.driver_name ?? '', notes: '' }
  formOpen.value = true
}

async function save() {
  saving.value = true
  errors.value = {}
  const { cost, ...rest } = form.value
  const payload = {
    ...rest,
    cost_cents: cost === '' ? null : Math.round(Number(cost) * 100),
    station: rest.station || null,
    driver_name: rest.driver_name || null,
    notes: rest.notes || null,
  }
  try {
    const res = editing.value
      ? await api.put(`/transport/fuel/${editing.value.id}`, payload)
      : await api.post(`/transport/vehicles/${vehicleId.value}/fuel`, payload)
    formOpen.value = false
    notify.success(res.data.message)
    await load()
  } catch (e) {
    if (e.response?.status === 422 && e.response.data?.errors) {
      errors.value = e.response.data.errors // shown next to the fields
    } else if (e.response?.status === 422 && e.response.data?.code?.startsWith('ODOMETER')) {
      errors.value = { odometer_km: [e.response.data.message] }
    } else {
      await notify.fromError(e)
    }
  } finally {
    saving.value = false
  }
}

async function remove(log) {
  const ok = await notify.confirm({
    title: t('transport.fuel.deleteTitle'),
    message: t('transport.fuel.deleteMessage', { date: log.fuelled_on, litres: log.litres }),
    confirmText: t('transport.fuel.delete'),
    cancelText: t('transport.cancel'),
    danger: true,
  })
  if (!ok) return
  try {
    notify.success((await api.delete(`/transport/fuel/${log.id}`)).data.message)
    await load()
  } catch (e) {
    await notify.fromError(e)
  }
}
</script>

<template>
  <div>
    <CRow class="g-2 align-items-end mb-3">
      <CCol md="5">
        <label class="form-label fw-semibold">{{ t('transport.docs.vehicle') }}</label>
        <CFormSelect v-model="vehicleId">
          <option value="">{{ t('transport.docs.selectVehicle') }}</option>
          <option v-for="v in vehicles" :key="v.id" :value="v.id">{{ v.plate_number }} — {{ v.make }} {{ v.model }}</option>
        </CFormSelect>
      </CCol>
      <CCol sm="6" md="2">
        <label class="form-label fw-semibold">{{ t('transport.fuel.from') }}</label>
        <CFormInput v-model="range.from" type="date" />
      </CCol>
      <CCol sm="6" md="2">
        <label class="form-label fw-semibold">{{ t('transport.fuel.to') }}</label>
        <CFormInput v-model="range.to" type="date" />
      </CCol>
      <CCol md="3" class="text-md-end">
        <CButton color="success" :disabled="!vehicleId" @click="openForm()">＋ {{ t('transport.fuel.add') }}</CButton>
      </CCol>
    </CRow>

    <!-- Fuel bought, from the Expenses page -->
    <section class="mb-4">
      <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <h6 class="fw-bold mb-0">{{ t('transport.fuel.fromExpenses.title') }}</h6>
        <CBadge color="info" :title="t('transport.fuel.fromExpenses.sourceHint')">{{ t('transport.fuel.fromExpenses.source') }}</CBadge>
      </div>
      <div v-if="expenseLoading && !expenseFuel" class="text-center py-3"><CSpinner size="sm" /></div>
      <template v-else-if="expenseFuel">
        <CAlert v-if="expenseFuel.pending_count" color="warning" class="py-2 small">{{ t('transport.fuel.fromExpenses.pending', { count: expenseFuel.pending_count }) }}</CAlert>
        <CAlert v-if="expenseFuel.unassigned.count" color="warning" class="py-2 small">
          {{ t('transport.fuel.fromExpenses.unassigned', { count: expenseFuel.unassigned.count, amount: money(expenseFuel.unassigned.cost_cents) }) }}
        </CAlert>
        <div v-if="!expenseFuel.vehicles.length" class="text-center text-body-secondary py-3">{{ t('transport.fuel.fromExpenses.none') }}</div>

        <CCard v-for="v in expenseFuel.vehicles" :key="v.vehicle_id" class="mb-3">
          <CCardBody class="p-2 p-md-3">
            <div class="fw-bold mb-2">
              🚌 {{ v.plate_number }} <span class="text-body-secondary fw-normal small">{{ v.vehicle_name }}</span>
              <CBadge v-if="manySchools && v.school_name" color="secondary" class="ms-1">{{ v.school_name }}</CBadge>
            </div>
            <CRow class="g-2 mb-2">
              <CCol v-for="tile in [
                { k: 'fills', v: v.fills, label: t('transport.fuel.fromExpenses.fills') },
                { k: 'spent', v: money(v.total_cents), label: t('transport.fuel.fromExpenses.spent') },
                { k: 'litres', v: litresText(v.total_litres), label: t('transport.fuel.fromExpenses.totalLitres') },
                { k: 'ppl', v: v.avg_price_per_litre_cents === null ? '—' : money(v.avg_price_per_litre_cents), label: t('transport.fuel.fromExpenses.avgPricePerLitre') },
                { k: 'avgDays', v: avgDays(v), label: t('transport.fuel.fromExpenses.avgDays') },
                { k: 'perDay', v: v.cost_per_day_cents === null ? '—' : money(v.cost_per_day_cents), label: t('transport.fuel.fromExpenses.perDay') },
                { k: 'sinceLast', v: daysText(v.days_since_last), label: t('transport.fuel.fromExpenses.sinceLast') },
              ]" :key="tile.k" xs="6" md="3" xl>
                <div class="border rounded p-2 text-center h-100">
                  <div class="fw-bold">{{ tile.v }}</div>
                  <div class="small text-body-secondary">{{ tile.label }}</div>
                </div>
              </CCol>
            </CRow>
            <XGrid :columns="expenseColumns" :rows="v.rows" row-key="expense_id" :empty="t('transport.fuel.fromExpenses.none')" :min-width="860">
              <template #cell-date="{ row }"><span class="xg-name">{{ row.date }}</span></template>
              <template #cell-amount_cents="{ row }">{{ money(row.amount_cents) }}</template>
              <template #cell-litres="{ row }">{{ litresText(row.litres) }}</template>
              <template #cell-price_per_litre_cents="{ row }">{{ row.price_per_litre_cents === null ? '—' : money(row.price_per_litre_cents) }}</template>
              <template #cell-days_since_previous="{ row }">{{ daysText(row.days_since_previous) }}</template>
              <template #cell-source="{ }"><span class="xg-pill xg-pill--blue">{{ t('transport.fuel.fromExpenses.source') }}</span></template>
            </XGrid>
          </CCardBody>
        </CCard>
      </template>
    </section>

    <div v-if="!vehicleId" class="text-center text-body-secondary py-4">{{ t('transport.fuel.pickVehicle') }}</div>
    <div v-else-if="loading" class="text-center py-4"><CSpinner /></div>

    <template v-else>
      <CRow v-if="summary" class="g-2 mb-3">
        <CCol v-for="tile in [
          { k: 'fills', v: summary.fills },
          { k: 'litres', v: num(summary.litres) + ' L' },
          { k: 'cost', v: money(summary.cost_cents) },
          { k: 'avg', v: summary.avg_km_per_litre === null ? '—' : num(summary.avg_km_per_litre) + ' km/L' },
          { k: 'costPerKm', v: summary.cost_per_km_cents === null ? '—' : money(summary.cost_per_km_cents) },
        ]" :key="tile.k" xs="6" md="4" xl>
          <CCard class="h-100 text-center"><CCardBody class="p-2">
            <div class="fw-bold">{{ tile.v }}</div>
            <div class="small text-body-secondary">{{ t(`transport.fuel.tiles.${tile.k}`) }}</div>
          </CCardBody></CCard>
        </CCol>
      </CRow>

      <div v-if="!logs.length" class="text-center text-body-secondary py-4">{{ t('transport.fuel.none', { plate: selected?.plate_number }) }}</div>

      <XGrid v-else :columns="logColumns" :rows="logs" :menu="logMenu" :min-width="760" @open="openForm">
        <template #cell-fuelled_on="{ row }">
          <span class="xg-name">{{ row.fuelled_on }}</span>
          <span v-if="!row.full_tank" class="xg-pill xg-pill--gray ms-1">{{ t('transport.fuel.partial') }}</span>
        </template>
        <template #cell-litres="{ row }">{{ num(row.litres) }}</template>
        <template #cell-cost_cents="{ row }">{{ money(row.cost_cents) }}</template>
        <template #cell-odometer_km="{ row }">{{ num(row.odometer_km, 0) }}</template>
        <template #cell-km_per_litre="{ row }"><strong>{{ num(row.km_per_litre) }}</strong></template>
      </XGrid>
    </template>

    <CModal :visible="formOpen" alignment="center" backdrop="static" @close="formOpen = false">
      <CModalHeader>
        <CModalTitle>{{ editing ? t('transport.fuel.edit') : t('transport.fuel.add') }} — {{ selected?.plate_number }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <CRow class="g-3 mb-3">
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('transport.fuel.date') }} <span class="text-danger">*</span></label>
            <CFormInput v-model="form.fuelled_on" type="date" :max="today()" :invalid="!!firstError('fuelled_on')" />
            <div v-if="firstError('fuelled_on')" class="invalid-feedback d-block">{{ firstError('fuelled_on') }}</div>
          </CCol>
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('transport.fuel.odometer') }} (km) <span class="text-danger">*</span></label>
            <CFormInput v-model="form.odometer_km" type="number" min="0" :invalid="!!firstError('odometer_km')" />
            <div v-if="firstError('odometer_km')" class="invalid-feedback d-block">{{ firstError('odometer_km') }}</div>
          </CCol>
        </CRow>
        <CRow class="g-3 mb-3">
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('transport.fuel.litres') }} <span class="text-danger">*</span></label>
            <CFormInput v-model="form.litres" type="number" min="0" step="0.01" :invalid="!!firstError('litres')" />
            <div v-if="firstError('litres')" class="invalid-feedback d-block">{{ firstError('litres') }}</div>
          </CCol>
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('transport.fuel.totalCost') }} (TZS) <span class="text-danger">*</span></label>
            <CFormInput v-model="form.cost" type="number" min="0" :invalid="!!firstError('cost_cents')" />
            <div v-if="firstError('cost_cents')" class="invalid-feedback d-block">{{ firstError('cost_cents') }}</div>
          </CCol>
        </CRow>
        <div class="mb-3">
          <CFormSwitch v-model="form.full_tank" :label="t('transport.fuel.fullTank')" />
          <div class="small text-body-secondary">{{ t('transport.fuel.fullTankHint') }}</div>
        </div>
        <CRow class="g-3 mb-3">
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('transport.fuel.station') }}</label>
            <CFormInput v-model="form.station" maxlength="150" />
          </CCol>
          <CCol sm="6">
            <label class="form-label fw-semibold">{{ t('transport.fuel.driver') }}</label>
            <CFormInput v-model="form.driver_name" maxlength="150" />
          </CCol>
        </CRow>
        <div>
          <label class="form-label fw-semibold">{{ t('transport.docs.notes') }}</label>
          <CFormTextarea v-model="form.notes" rows="2" maxlength="1000" />
        </div>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="outline" @click="formOpen = false">{{ t('transport.cancel') }}</CButton>
        <CButton color="primary" :disabled="saving" @click="save">
          <CSpinner v-if="saving" size="sm" class="me-1" />{{ t('transport.fuel.save') }}
        </CButton>
      </CModalFooter>
    </CModal>
  </div>
</template>
