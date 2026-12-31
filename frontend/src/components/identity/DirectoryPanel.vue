<template>
  <div class="d-flex flex-wrap gap-1 mb-2" role="group" :aria-label="t('common.status')">
    <button v-for="s in ['', ...STATUSES]" :key="s" type="button" class="xg-tb-btn" :class="{ 'is-active': filters.status === s }" @click="filters.status = s; load(1)">
      {{ s ? t(`identity.status.${s}`) : t('identity.all') }}
    </button>
  </div>

  <XBar :meta="meta" v-model:per-page="perPage" :filters-active="!!(filters.category || filters.school_class_id)" @page="load" @update:per-page="load(1)">
    <template #actions>
      <template v-if="canManage">
        <CButton color="primary" size="sm" @click="$emit('register')">＋ {{ t('identity.actions.register') }}</CButton>
        <CButton color="secondary" variant="outline" size="sm" @click="bulk.visible = true">👥 {{ t('identity.actions.bulkRegister') }}</CButton>
      </template>
      <CButton v-if="canSign" color="secondary" variant="outline" size="sm" @click="signature = true">🖋 {{ t('identity.signature.title') }}</CButton>
    </template>
    <template #filters>
      <CFormSelect v-model="filters.category" @update:modelValue="load(1)">
        <option value="">{{ t('identity.allCategories') }}</option>
        <option value="staff">{{ t('identity.dashboard.staff') }}</option>
        <option v-for="c in CATEGORIES" :key="c" :value="c">{{ t(`identity.categories.${c}`) }}</option>
      </CFormSelect>
      <CFormSelect v-model="filters.school_class_id" @update:modelValue="load(1)">
        <option value="">{{ t('identity.allClasses') }}</option>
        <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }} {{ c.stream }}</option>
      </CFormSelect>
      <CButton color="secondary" variant="outline" size="sm" @click="reset">{{ t('common.reset') }}</CButton>
    </template>
    <template #search>
      <CFormInput v-model="filters.search" :placeholder="t('identity.searchPlaceholder')" maxlength="100" @input="debounced" />
    </template>
    <template #toolbar>
      <button type="button" class="xg-tb-btn" :disabled="!rows.length" @click="toggleAll">☑ {{ t('identity.actions.selectPage') }}<span v-if="checked.length"> ({{ checked.length }})</span></button>
      <button v-for="a in actions" :key="a.key" type="button" class="xg-tb-btn" :class="a.cls" :disabled="busy || !idsFor(a).length" @click="run(a)">
        {{ a.icon }} {{ t(`identity.actions.${a.key}`) }}
      </button>
    </template>
  </XBar>

  <XGrid :columns="columns" :rows="rows" :loading="loading" :empty="t('identity.empty')" :min-width="960" @open="(r) => $emit('open', r.id)">
    <template #cell-check="{ row }">
      <input v-model="checked" type="checkbox" class="form-check-input" :value="row.id" :aria-label="row.full_name" @click.stop />
    </template>
    <template #cell-name="{ row }">
      <button type="button" class="btn btn-link p-0 text-start text-decoration-none xg-two" @click.stop="$emit('open', row.id)">
        <span class="xg-name">{{ row.full_name || '—' }}</span><span class="xg-sub">{{ row.number || '—' }}</span>
      </button>
    </template>
    <template #cell-category="{ row }">{{ t(`identity.categories.${row.category}`) }}</template>
    <template #cell-serial="{ row }"><span class="xg-mono">{{ row.card?.serial_number || '—' }}</span></template>
    <template #cell-until="{ row }"><span class="xg-mono">{{ row.card?.valid_until || '—' }}</span></template>
    <template #cell-status="{ row }">
      <span v-if="row.card" :class="STATUS_PILL[row.card.effective_status]">{{ t(`identity.status.${row.card.effective_status}`) }}</span>
      <span v-if="!row.has_photo" class="xg-pill xg-pill--amber ms-1">{{ t('identity.noPhoto') }}</span>
      <span v-if="!row.holder_active" class="xg-pill xg-pill--red ms-1">{{ t('identity.inactive') }}</span>
    </template>
  </XGrid>

  <SignatureModal v-if="canSign" :visible="signature" @close="signature = false" />

  <CModal :visible="bulk.visible" @close="bulk.visible = false">
    <CModalHeader><CModalTitle>{{ t('identity.actions.bulkRegister') }}</CModalTitle></CModalHeader>
    <CModalBody>
      <CFormSelect v-model="bulk.type" class="mb-3" :label="t('identity.fields.category')">
        <option value="student">{{ t('identity.dashboard.students') }}</option>
        <option value="staff">{{ t('identity.dashboard.staff') }}</option>
      </CFormSelect>
      <CFormSelect v-if="bulk.type === 'student'" v-model="bulk.school_class_id" :label="t('identity.card.class')">
        <option value="">{{ t('identity.allClasses') }}</option>
        <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }} {{ c.stream }}</option>
      </CFormSelect>
    </CModalBody>
    <CModalFooter>
      <CButton color="secondary" variant="outline" @click="bulk.visible = false">{{ t('common.cancel') }}</CButton>
      <CButton color="primary" :disabled="busy" @click="runBulk"><CSpinner v-if="busy" size="sm" /> {{ t('identity.actions.register') }}</CButton>
    </CModalFooter>
  </CModal>

  <CModal :visible="!!reason.action" @close="reason.action = null">
    <CModalHeader><CModalTitle>{{ reason.action ? t(`identity.actions.${reason.action.key}`) : '' }}</CModalTitle></CModalHeader>
    <CModalBody>
      <CFormTextarea v-model="reason.note" rows="3" maxlength="255" :placeholder="t('identity.reason')" :aria-label="t('identity.reason')" />
    </CModalBody>
    <CModalFooter>
      <CButton color="secondary" variant="outline" @click="reason.action = null">{{ t('common.cancel') }}</CButton>
      <CButton color="primary" :disabled="busy || !reason.note.trim()" @click="confirmReason">{{ t('identity.actions.confirm') }}</CButton>
    </CModalFooter>
  </CModal>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import XBar from '@/components/XBar.vue'
import XGrid from '@/components/XGrid.vue'
import SignatureModal from '@/components/identity/SignatureModal.vue'
import api from '@/services/api'
import identity from '@/services/identity'
import { CATEGORIES, STATUS_PILL } from '@/utils/identityRoles'
import { useNotify } from '@/composables/useNotify'

const props = defineProps({ canManage: Boolean, canApprove: Boolean, canSign: Boolean, initialStatus: { type: String, default: '' } })
const emit = defineEmits(['register', 'open', 'print', 'changed'])

const { t } = useI18n()
const notify = useNotify()
const STATUSES = ['draft', 'pending_approval', 'approved', 'printed', 'active', 'suspended', 'lost', 'expired', 'revoked', 'none']

const rows = ref([])
const meta = ref({})
const loading = ref(false)
const busy = ref(false)
const perPage = ref('20')
const checked = ref([])
const classes = ref([])
const filters = reactive({ category: '', school_class_id: '', search: '', status: props.initialStatus })
const signature = ref(false)
const bulk = reactive({ visible: false, type: 'student', school_class_id: '' })
const reason = reactive({ action: null, note: '' })

const columns = computed(() => [
  { key: 'check', label: '', w: '44px', align: 'center' },
  { key: 'name', label: t('identity.fields.name'), w: 'minmax(180px, 2fr)' },
  { key: 'category', label: t('identity.fields.category'), w: '1fr' },
  { key: 'unit', label: t('identity.fields.unit'), w: '1fr' },
  { key: 'serial', label: t('identity.fields.serial'), w: '1.2fr' },
  { key: 'until', label: t('identity.card.validUntil'), w: '110px' },
  { key: 'status', label: t('common.status'), w: 'minmax(150px, 1.2fr)' },
])

// Each button applies to the selected cards that are in one of its statuses.
const actions = computed(() => [
  ...(props.canManage ? [
    { key: 'submit', icon: '➤', from: ['draft'] },
    { key: 'print', icon: '🖨', from: ['approved', 'printed', 'active'] },
    { key: 'activate', icon: '✔', from: ['printed'], cls: 'is-ok' },
    { key: 'lost', icon: '⚑', from: ['printed', 'active', 'suspended'], note: true, cls: 'is-danger' },
  ] : []),
  ...(props.canApprove ? [
    { key: 'approve', icon: '✅', from: ['pending_approval'], cls: 'is-ok' },
    { key: 'reject', icon: '↩', from: ['pending_approval'], note: true },
    ...(props.canSign ? [{ key: 'sign', icon: '🖋', from: ['approved', 'printed', 'active'] }] : []),
    { key: 'suspend', icon: '⏸', from: ['approved', 'printed', 'active'], note: true },
    { key: 'reactivate', icon: '▶', from: ['suspended'] },
    { key: 'revoke', icon: '⛔', from: ['pending_approval', 'approved', 'printed', 'active', 'suspended', 'lost'], note: true, cls: 'is-danger' },
  ] : []),
])

const idsFor = (a) => rows.value
  .filter((r) => checked.value.includes(r.id) && r.card && a.from.includes(r.card.effective_status))
  .map((r) => r.card.id)

function toggleAll() {
  checked.value = checked.value.length === rows.value.length ? [] : rows.value.map((r) => r.id)
}

let request = 0
async function load(page = 1) {
  const mine = ++request
  loading.value = true
  try {
    const params = Object.fromEntries(Object.entries({ ...filters, page, per_page: perPage.value }).filter(([, v]) => v !== ''))
    const res = await identity.people(params)
    if (mine !== request) return // a newer search has been started
    rows.value = res.data
    meta.value = res.meta
    checked.value = []
  } catch (e) {
    notify.fromError(e)
  } finally {
    if (mine === request) loading.value = false
  }
}
let timer
const debounced = () => { clearTimeout(timer); timer = setTimeout(() => load(1), 350) }
function reset() {
  Object.assign(filters, { category: '', school_class_id: '', search: '', status: '' })
  load(1)
}

function run(action) {
  const ids = idsFor(action)
  if (action.key === 'print') return emit('print', ids)
  if (action.note) {
    Object.assign(reason, { action, note: '' })
    return
  }
  perform(action.key, ids)
}
function confirmReason() {
  const action = reason.action
  reason.action = null
  perform(action.key, idsFor(action), reason.note.trim())
}
async function perform(key, ids, note) {
  busy.value = true
  try {
    const res = await identity.act(key, ids, note)
    if (res.skipped.length) {
      notify.warning(t('identity.result', { done: res.done.length, skipped: res.skipped.length }), { items: res.skipped.slice(0, 10).map((s) => `${s.name}: ${s.reason}`) })
    } else {
      notify.success(t('identity.result', { done: res.done.length, skipped: 0 }))
    }
    await load(meta.value.current_page || 1)
    emit('changed')
  } catch (e) {
    notify.fromError(e)
  } finally {
    busy.value = false
  }
}
async function runBulk() {
  busy.value = true
  try {
    const res = await identity.bulkRegister({ type: bulk.type, school_class_id: bulk.type === 'student' && bulk.school_class_id ? bulk.school_class_id : undefined })
    bulk.visible = false
    notify.success(t('identity.bulkResult', res))
    await load(1)
    emit('changed')
  } catch (e) {
    notify.fromError(e)
  } finally {
    busy.value = false
  }
}

watch(() => props.initialStatus, (s) => { filters.status = s; load(1) })
onMounted(async () => {
  load(1)
  try {
    const { data } = await api.get('/school-classes')
    classes.value = data.data ?? data
  } catch { /* the class filter is optional */ }
})
onBeforeUnmount(() => clearTimeout(timer))
defineExpose({ load: () => load(meta.value.current_page || 1) })
</script>
