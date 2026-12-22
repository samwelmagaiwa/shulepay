<template>
  <CContainer fluid class="p-2 p-md-3">
    <div class="mb-3">
      <h5 class="fw-bold mb-1">{{ t('primaryFees.title') }}</h5>
      <div class="text-muted small">{{ t('primaryFees.subtitle') }}</div>
    </div>

    <div v-if="loading" class="text-center py-5"><CSpinner color="primary" /></div>

    <template v-else>
      <CAlert v-if="loadError" color="danger" class="py-2 small d-flex align-items-center gap-2">
        <span>{{ loadError }}</span>
        <CButton color="danger" variant="outline" size="sm" @click="load">{{ t('common.reload') }}</CButton>
      </CAlert>
      <CAlert v-if="saved" color="success" class="py-2 small" dismissible @close="saved = false">
        {{ t('primaryFees.saved') }}
      </CAlert>
      <CAlert v-if="serverError" color="danger" class="py-2 small" dismissible @close="serverError = ''">
        {{ serverError }}
      </CAlert>
      <CAlert v-if="attempted && hasErrors" color="warning" class="py-2 small">
        {{ t('primaryFees.fixErrors') }}
      </CAlert>

      <!-- One row per service category, one column per class tier -->
      <div v-if="rows.length" class="pf-card">
        <div class="pf-scroll">
          <table class="pf-table">
            <thead>
              <tr>
                <th class="pf-cat">{{ t('primaryFees.colCategory') }}</th>
                <th v-for="tier in TIERS" :key="tier">{{ t(TIER_LABEL_KEYS[tier]) }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row.category">
                <td class="pf-cat">
                  <span class="pf-dot" :style="{ background: categoryColor(row.category) }" />
                  <span :title="categoryHint(row.category)">{{ categoryLabel(row.category) }}</span>
                </td>
                <td v-for="tier in TIERS" :key="tier">
                  <CInputGroup size="sm" :class="{ 'has-validation': !!shownError(row.cells[tier]) }">
                    <CInputGroupText>TZS</CInputGroupText>
                    <CFormInput
                      v-model="row.cells[tier].text"
                      type="text"
                      inputmode="numeric"
                      autocomplete="off"
                      maxlength="14"
                      :invalid="!!shownError(row.cells[tier])"
                      :aria-label="`${categoryLabel(row.category)} — ${t(TIER_LABEL_KEYS[tier])}`"
                      @focus="unformat(row.cells[tier])"
                      @blur="onBlur(row.cells[tier])"
                      @keyup.enter="save"
                    />
                  </CInputGroup>
                  <div v-if="shownError(row.cells[tier])" class="pf-err">{{ shownError(row.cells[tier]) }}</div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="d-flex justify-content-end align-items-center gap-3 mt-3">
        <span v-if="dirty" class="text-muted small">{{ t('primaryFees.unsaved') }}</span>
        <CButton color="success" :disabled="saving || !dirty" @click="save">
          <CSpinner v-if="saving" size="sm" class="me-1" />
          {{ t('common.save') }}
        </CButton>
      </div>
    </template>
  </CContainer>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'

const { t } = useI18n()

const loading = ref(true)
const saving = ref(false)
const saved = ref(false)
const loadError = ref('')
const serverError = ref('')
const attempted = ref(false)       // Save was pressed with something wrong: show every error, not just touched cells

// Columns, left to right. The server keeps its own order; only the layout is chosen here.
const TIERS = ['std_1_3', 'std_4_6']
const TIER_LABEL_KEYS = {
  std_4_6: 'primaryFees.tierStd46',
  std_1_3: 'primaryFees.tierStd13',
}

// Mirrors the server rule (amount_cents <= 10,000,000,000). The server stays the authority.
const MAX_TZS = 100_000_000

const rows = ref([])   // [{ category, cells: { std_1_3: { text, saved, touched }, std_4_6: {...} } }]

const CATEGORY_META = {
  day_transport_food: { label: 'primaryFees.dayTransportFood', hint: 'primaryFees.dayTransportFoodHint', color: '#0ea5e9' },
  hostel: { label: 'primaryFees.hostel', hint: 'primaryFees.hostelHint', color: '#8b5cf6' },
  day_food_only: { label: 'primaryFees.dayFoodOnly', hint: 'primaryFees.dayFoodOnlyHint', color: '#10b981' },
  day_none: { label: 'primaryFees.dayNone', hint: 'primaryFees.dayNoneHint', color: '#f59e0b' },
}

const categoryLabel = (category) => t(CATEGORY_META[category]?.label || category)
const categoryHint = (category) => t(CATEGORY_META[category]?.hint || '')
const categoryColor = (category) => CATEGORY_META[category]?.color || '#6b7280'

// ── amounts: whole shillings, typed with or without thousands separators ──
const group = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ',')

/** null = empty, NaN = not a whole number, otherwise the amount in shillings. */
function parseAmount(text) {
  const compact = String(text ?? '').replace(/[,\s]/g, '')
  if (compact === '') return null
  return /^\d+$/.test(compact) ? parseInt(compact, 10) : NaN
}

function errorOf(cell) {
  const v = parseAmount(cell.text)
  if (v === null) return t('primaryFees.amountRequired')
  if (Number.isNaN(v)) return t('primaryFees.amountWhole')
  if (v > MAX_TZS) return t('primaryFees.amountTooLarge', { max: group(MAX_TZS) })
  return ''
}
// An error shows once the cell has been left, or after a failed Save.
const shownError = (cell) => (cell.touched || attempted.value) ? errorOf(cell) : ''

function unformat(cell) {
  const v = parseAmount(cell.text)
  if (typeof v === 'number' && !Number.isNaN(v)) cell.text = String(v)
}
function onBlur(cell) {
  cell.touched = true
  const v = parseAmount(cell.text)
  if (typeof v === 'number' && !Number.isNaN(v)) cell.text = group(v)
}

const allCells = () => rows.value.flatMap(r => TIERS.map(tier => r.cells[tier]))
const hasErrors = computed(() => allCells().some(c => errorOf(c) !== ''))
const dirty = computed(() => allCells().some(c => parseAmount(c.text) !== c.saved))

function mapRows(rawTiers) {
  const order = (rawTiers[TIERS[0]] || rawTiers[TIERS[1]] || []).map(c => c.category)
  return order.map(category => ({
    category,
    cells: Object.fromEntries(TIERS.map((tier) => {
      const found = (rawTiers[tier] || []).find(c => c.category === category)
      const tzs = Math.round((found?.amount_cents || 0) / 100)
      return [tier, { text: group(tzs), saved: tzs, touched: false }]
    })),
  }))
}

const messageOf = (e, fallback) => e?.response?.data?.message
  || Object.values(e?.response?.data?.errors || {})[0]?.[0]
  || fallback

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await api.get('/primary-fee-categories')
    rows.value = mapRows(data.tiers || {})
  } catch (e) {
    loadError.value = messageOf(e, t('primaryFees.loadFailed'))
  } finally {
    loading.value = false
  }
}

async function save() {
  saved.value = false
  serverError.value = ''
  if (!dirty.value) return
  if (hasErrors.value) { attempted.value = true; return }
  attempted.value = false

  saving.value = true
  try {
    const payload = {
      tiers: Object.fromEntries(TIERS.map(tier => [
        tier,
        rows.value.map(r => ({
          category: r.category,
          amount_cents: parseAmount(r.cells[tier].text) * 100,
        })),
      ])),
    }
    const { data } = await api.put('/primary-fee-categories', payload)
    rows.value = mapRows(data.tiers || {})
    saved.value = true
  } catch (e) {
    serverError.value = messageOf(e, t('primaryFees.saveFailed'))
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.pf-card { background: #fff; border-radius: 14px; box-shadow: 0 4px 16px rgba(30, 60, 110, .10); overflow: hidden; }
.pf-scroll { overflow-x: auto; }
.pf-table { width: 100%; min-width: 640px; border-collapse: collapse; }
.pf-table th {
  background: #dde8f5; color: #1c2b44; font-size: .88rem; font-weight: 700; text-align: left;
  padding: .7rem 1rem; border-bottom: 2px solid #8fb4de; border-left: 1px solid #c3d4e8;
}
.pf-table td { padding: .55rem 1rem; border-bottom: 1px solid #dfe6ef; border-left: 1px solid #dfe6ef; vertical-align: top; }
.pf-table th:first-child, .pf-table td:first-child { border-left: 0; }
.pf-table tbody tr:nth-child(even) td { background: #f4f7fc; }
.pf-table tbody tr:last-child td { border-bottom: 0; }
.pf-cat { width: 34%; white-space: nowrap; }
.pf-table td.pf-cat { font-weight: 600; font-size: .92rem; padding-top: .85rem; }
.pf-dot { display: inline-block; width: 12px; height: 12px; border-radius: 50%; margin-right: .6rem; vertical-align: -1px; }
.pf-err { color: #e55353; font-size: .75rem; margin-top: .25rem; }
</style>
