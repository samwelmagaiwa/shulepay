<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import { useNotify } from '@/composables/useNotify'
import { getRoleLabel } from '@/utils/roles'
import { moduleLabel, permissionLabel } from '@/utils/permissions'
import XStats from '@/components/XStats.vue'
import XBar from '@/components/XBar.vue'
import XGrid from '@/components/XGrid.vue'

const { t } = useI18n()
const notify = useNotify()

// ── State ─────────────────────────────────────────────────────────────────────
const users       = ref([])
const schools     = ref([])
const allRoles    = ref([])
const allPermGrps = ref({})   // { Module: [perm, ...] }
const loading     = ref(false)
const error       = ref('')

// filters
const filterSearch = ref('')
const filterRole   = ref('')
const filterActive = ref('')

// create / edit
const showForm   = ref(false)
const editTarget = ref(null)
const saving     = ref(false)
const formError  = ref('')
const form       = ref(blankForm())
const formPerms  = ref(new Set())

// deactivate
const showDeactivate   = ref(false)
const deactivateTarget = ref(null)
const deactivateReason = ref('')
const deactivating     = ref(false)

// permissions editor (standalone)
const showPerms     = ref(false)
const permsTarget   = ref(null)
const editorPerms   = ref(new Set())
const savingPerms   = ref(false)

// restrict permissions
const showRestrict    = ref(false)
const restrictTarget  = ref(null)
const restrictedPerms = ref(new Set())   // perms that ARE forbidden
const savingRestrict  = ref(false)

// delete confirm
const confirmDelete = ref(null)

function blankForm() {
  return { name: '', email: '', phone: '', school_id: '', role: '', permissions: [] }
}

// ── Computed ──────────────────────────────────────────────────────────────────
const filtered = computed(() => {
  let list = users.value
  if (filterSearch.value) {
    const q = filterSearch.value.toLowerCase()
    list = list.filter(u => u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q))
  }
  if (filterRole.value)   list = list.filter(u => u.roles?.some(r => r.name === filterRole.value))
  if (filterActive.value !== '') list = list.filter(u => String(u.is_active) === filterActive.value)
  return list
})

const totalActive   = computed(() => users.value.filter(u => u.is_active).length)
const totalFrozen   = computed(() => users.value.filter(u => !u.is_active).length)

// ── Grid ──────────────────────────────────────────────────────────────────────
const page = ref(1)
const perPage = ref('20')
const lastPage = computed(() => Math.max(1, Math.ceil(filtered.value.length / Number(perPage.value))))
const currentPage = computed(() => Math.min(page.value, lastPage.value))
const pageRows = computed(() => {
  const size = Number(perPage.value)
  return filtered.value.slice((currentPage.value - 1) * size, currentPage.value * size)
})
const meta = computed(() => ({
  total: filtered.value.length, last_page: lastPage.value, per_page: Number(perPage.value), current_page: currentPage.value,
}))
watch([filterSearch, filterRole, filterActive, perPage], () => { page.value = 1 })

const selId = ref(null)
// Only a row that is on screen can be acted on from the toolbar.
const sel = computed(() => pageRows.value.find(u => u.id === selId.value) || null)

const isSuperadmin = (u) => !!u.roles?.some(r => r.name === 'superadmin')
const actions = computed(() => [
  { key: 'edit', label: `✏️ ${t('common.edit')}`, run: openEdit },
  { key: 'code', label: `🔑 ${t('userMgmt.activationCodeTitle')}`, run: issueActivationCode,
    allowed: u => u.is_active && u.must_change_password && codeLoading.value !== u.id },
  { key: 'perms', label: `🛡️ ${t('userMgmt.colPermissions')}`, run: openPermsEditor },
  { key: 'freeze', label: `🔒 ${t('userMgmt.freezeAccountTip')}`, run: openDeactivate, danger: true,
    allowed: u => u.is_active && !isSuperadmin(u) },
  { key: 'unfreeze', label: `🔓 ${t('userMgmt.unfreezeAccountTip')}`, run: doReactivate, allowed: u => !u.is_active },
  { key: 'restrict', label: `🚫 ${t('userMgmt.restrictPermissionsTip')}`, run: openRestrict, allowed: u => !isSuperadmin(u) },
  { key: 'delete', label: `🗑️ ${t('common.delete')}`, run: u => { confirmDelete.value = u }, danger: true,
    allowed: u => !isSuperadmin(u) },
])
const isAllowed = (action, user) => !action.allowed || !!action.allowed(user)
const menuFor = (user) => actions.value.filter(a => isAllowed(a, user))
// The toolbar offers freeze or unfreeze, whichever fits the selected user.
const toolbarActions = computed(() =>
  actions.value.filter(a => a.key !== (sel.value && !sel.value.is_active ? 'freeze' : 'unfreeze')))

const columns = computed(() => [
  { key: 'name', label: t('userMgmt.colUser'), w: 'minmax(190px, 2.2fr)' },
  { key: 'phone', label: t('common.phone'), w: 'minmax(105px, 1fr)' },
  { key: 'role', label: t('userMgmt.colRole'), w: 'minmax(150px, 1.4fr)' },
  { key: 'school', label: t('common.school'), w: 'minmax(150px, 1.5fr)', value: u => schoolName(u.school_id) },
  { key: 'permissions', label: t('userMgmt.colPermissions'), w: 'minmax(118px, .9fr)', align: 'center' },
  { key: 'status', label: t('common.status'), w: 'minmax(104px, .8fr)', align: 'center' },
])
const rowClass = (u) => (u.is_active ? '' : 'xg-row--bad')

const filtersActive = computed(() => !!(filterSearch.value || filterRole.value || filterActive.value !== ''))
function resetFilters() {
  filterSearch.value = ''
  filterRole.value = ''
  filterActive.value = ''
}
const cards = computed(() => [
  { label: t('userMgmt.totalUsers'), value: users.value.length, tone: 'blue' },
  { label: t('userMgmt.active'), value: totalActive.value, tone: 'green' },
  { label: t('userMgmt.frozen'), value: totalFrozen.value, tone: 'red' },
  { label: t('nav.schools'), value: schools.value.length, tone: 'gray' },
])

// ── Load ──────────────────────────────────────────────────────────────────────
// The API pages the list; search, filters and counts need all of it.
async function fetchAllUsers() {
  const all = []
  let next = 1
  let last = 1
  do {
    const { data } = await api.get('/superadmin/users', { params: { per_page: 200, page: next } })
    all.push(...(data.data ?? data))
    last = data.last_page ?? 1
    next += 1
  } while (next <= last)
  return all
}

async function load() {
  loading.value = true
  error.value   = ''
  try {
    const [allUsers, schoolsRes, rolesRes] = await Promise.all([
      fetchAllUsers(),
      api.get('/schools'),
      api.get('/superadmin/roles'),
    ])
    users.value    = allUsers
    schools.value  = schoolsRes.data.data ?? schoolsRes.data
    allRoles.value = rolesRes.data.roles ?? []
    allPermGrps.value = rolesRes.data.all_permissions ?? {}
  } catch (e) {
    error.value = e?.response?.data?.message || t('userMgmt.loadFailed')
  } finally {
    loading.value = false
  }
}

onMounted(load)

// ── Create / Edit ──────────────────────────────────────────────────────────────
function openCreate() {
  editTarget.value = null
  form.value       = blankForm()
  formPerms.value  = new Set()
  formError.value  = ''
  showForm.value   = true
}

function openEdit(user) {
  editTarget.value = user
  form.value = {
    name:      user.name,
    email:     user.email,
    phone:     user.phone ?? '',
    school_id: user.school_id ?? '',
    role:      user.roles?.[0]?.name ?? '',
    permissions: [],
  }
  formPerms.value = new Set(user.permissions?.map(p => p.name) ?? [])
  formError.value = ''
  showForm.value  = true
}

async function saveUser() {
  saving.value    = true
  formError.value = ''
  try {
    const payload = {
      ...form.value,
      permissions: [...formPerms.value],
    }
    delete payload.password

    if (editTarget.value) {
      await api.put(`/superadmin/users/${editTarget.value.id}`, payload)
    } else {
      if (!String(payload.phone || '').trim()) {
        formError.value = t('activate.phoneRequired')
        return
      }
      const { data } = await api.post('/superadmin/users', payload)
      if (data.activation_sms_sent === false) notify.warning(t('activate.smsNotSent'))
    }
    showForm.value = false
    await load()
  } catch (e) {
    const errs = e?.response?.data?.errors
    formError.value = errs
      ? Object.values(errs).flat().join(' | ')
      : (e?.response?.data?.message || t('userMgmt.saveFailed'))
  } finally {
    saving.value = false
  }
}

function toggleFormPerm(perm) {
  const s = new Set(formPerms.value)
  s.has(perm) ? s.delete(perm) : s.add(perm)
  formPerms.value = s
}

// ── Activation code handed over by the superadmin (the way in while SMS is off) ──
const codeResult = ref(null)
const codeLoading = ref(null)
const codeCopied = ref(false)
async function issueActivationCode(user) {
  codeLoading.value = user.id
  codeCopied.value = false
  try {
    const { data } = await api.post(`/superadmin/users/${user.id}/activation-code`)
    codeResult.value = { ...data, name: user.name }
  } catch (e) {
    notify.error(e?.response?.data?.message || t('userMgmt.activationCodeFailed'))
  } finally {
    codeLoading.value = null
  }
}
function closeCode() {
  codeResult.value = null   // the code is not kept anywhere once the dialog closes
}
async function copyCode() {
  try { await navigator.clipboard.writeText(codeResult.value.code); codeCopied.value = true } catch { /* clipboard blocked: the code is on screen */ }
}
const codeExpiry = computed(() => (codeResult.value?.expires_at ? new Date(codeResult.value.expires_at).toLocaleString() : ''))

// ── Deactivate ─────────────────────────────────────────────────────────────────
function openDeactivate(user) {
  deactivateTarget.value = user
  deactivateReason.value = ''
  showDeactivate.value   = true
}

async function doDeactivate() {
  if (!deactivateTarget.value) return
  deactivating.value = true
  try {
    await api.post(`/superadmin/users/${deactivateTarget.value.id}/deactivate`, {
      reason: deactivateReason.value || null,
    })
    showDeactivate.value = false
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || t('userMgmt.deactivateFailed')
    showDeactivate.value = false
  } finally {
    deactivating.value = false
  }
}

async function doReactivate(user) {
  try {
    await api.post(`/superadmin/users/${user.id}/reactivate`)
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || t('userMgmt.reactivateFailed')
  }
}

// ── Standalone permissions editor ─────────────────────────────────────────────
function openPermsEditor(user) {
  permsTarget.value = user
  editorPerms.value = new Set(user.permissions?.map(p => p.name) ?? [])
  showPerms.value   = true
}

function toggleEditorPerm(perm) {
  const s = new Set(editorPerms.value)
  s.has(perm) ? s.delete(perm) : s.add(perm)
  editorPerms.value = s
}

function toggleEditorModule(perms) {
  const s   = new Set(editorPerms.value)
  const all = perms.every(p => s.has(p))
  perms.forEach(p => all ? s.delete(p) : s.add(p))
  editorPerms.value = s
}

async function saveEditorPerms() {
  if (!permsTarget.value) return
  savingPerms.value = true
  try {
    await api.put(`/superadmin/users/${permsTarget.value.id}/permissions`, {
      permissions: [...editorPerms.value],
    })
    showPerms.value = false
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || t('userMgmt.savePermsFailed')
  } finally {
    savingPerms.value = false
  }
}

// ── Restrict Permissions ──────────────────────────────────────────────────────
function openRestrict(user) {
  restrictTarget.value  = user
  restrictedPerms.value = new Set(user.forbidden_permissions ?? [])
  showRestrict.value    = true
}

function toggleRestrict(perm) {
  const s = new Set(restrictedPerms.value)
  s.has(perm) ? s.delete(perm) : s.add(perm)
  restrictedPerms.value = s
}

function toggleRestrictModule(perms) {
  const s   = new Set(restrictedPerms.value)
  const all = perms.every(p => s.has(p))
  perms.forEach(p => all ? s.delete(p) : s.add(p))
  restrictedPerms.value = s
}

async function saveRestrict() {
  if (!restrictTarget.value) return
  savingRestrict.value = true
  try {
    await api.put(`/superadmin/users/${restrictTarget.value.id}/restrict`, {
      forbidden_permissions: [...restrictedPerms.value],
    })
    showRestrict.value = false
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || t('userMgmt.saveRestrictFailed')
    showRestrict.value = false
  } finally {
    savingRestrict.value = false
  }
}

// All permissions a user effectively has (role + direct), used as restrict candidates
function userAllPerms(user) {
  const set = new Set()
  const rolePermsMap = allPermGrps.value
  const role = user.roles?.[0]?.name
  if (role) {
    Object.values(rolePermsMap).flat().forEach(p => set.add(p))
  }
  user.permissions?.forEach(p => set.add(p.name))
  return set
}

// ── Delete ────────────────────────────────────────────────────────────────────
async function doDelete() {
  if (!confirmDelete.value) return
  try {
    await api.delete(`/superadmin/users/${confirmDelete.value.id}`)
    confirmDelete.value = null
    await load()
  } catch (e) {
    error.value = e?.response?.data?.message || t('userMgmt.deleteFailed')
    confirmDelete.value = null
  }
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function roleBadgeColor(name) {
  const m = { superadmin:'danger', owner:'success', accountant:'info',
    teacher:'primary', head_teacher:'primary', headmaster:'dark',
    academic_teacher:'warning', parent:'secondary' }
  return m[name] ?? 'secondary'
}
function schoolName(id) { return schools.value.find(s => s.id == id)?.name ?? '—' }
function moduleActive(perms, set) { return perms.filter(p => set.has(p)).length }
</script>

<template>
  <CContainer fluid class="xg-page">

    <XStats :cards="cards" />

    <XBar v-model:per-page="perPage" :meta="meta" :filters-active="filtersActive" @page="p => page = p">
      <template #actions>
        <CButton color="success" size="sm" class="text-nowrap" @click="openCreate">{{ t('userMgmt.addUser') }}</CButton>
      </template>
      <template #filters>
        <CFormSelect v-model="filterRole">
          <option value="">{{ t('userMgmt.allRoles') }}</option>
          <option v-for="r in allRoles" :key="r.id" :value="r.name">{{ getRoleLabel(r.name) }}</option>
        </CFormSelect>
        <CFormSelect v-model="filterActive">
          <option value="">{{ t('userMgmt.allStatus') }}</option>
          <option value="true">{{ t('userMgmt.active') }}</option>
          <option value="false">{{ t('userMgmt.frozen') }}</option>
        </CFormSelect>
        <CFormInput v-model="filterSearch" class="xg-grow" :placeholder="t('userMgmt.searchPlaceholder')" />
        <CButton color="secondary" variant="outline" size="sm" @click="resetFilters">{{ t('common.reset') }}</CButton>
      </template>
      <template #toolbar>
        <button
          v-for="a in toolbarActions" :key="a.key" type="button"
          class="xg-tb-btn" :class="{ 'is-danger': a.danger }"
          :disabled="!sel || !isAllowed(a, sel)" @click="a.run(sel)"
        >{{ a.label }}</button>
      </template>
    </XBar>

    <CAlert v-if="error" color="danger" class="xg-alert" dismissible @close="error=''">{{ error }}</CAlert>

    <XGrid
      v-model:selected-id="selId" :columns="columns" :rows="pageRows" :loading="loading" :menu="menuFor"
      :row-class="rowClass" :min-width="900" :empty="t('userMgmt.noUsers')" @open="openEdit"
    >
      <template #cell-name="{ row }">
        <div class="xg-two"><span class="xg-name">{{ row.name }}</span><span class="xg-sub">{{ row.email }}</span></div>
      </template>
      <template #cell-role="{ row }">
        <CBadge v-for="r in row.roles" :key="r.name" :color="roleBadgeColor(r.name)" class="me-1">{{ getRoleLabel(r.name) }}</CBadge>
        <span v-if="!row.roles?.length">—</span>
      </template>
      <template #cell-permissions="{ row }">
        <button type="button" class="xg-tb-btn" @click.stop="openPermsEditor(row)">🔑 {{ row.permissions?.length ?? 0 }}</button>
        <span
          v-if="row.forbidden_permissions?.length" class="xg-pill xg-pill--red ms-1"
          :title="t('userMgmt.restrictedCount', { count: row.forbidden_permissions.length })"
        >🚫 {{ row.forbidden_permissions.length }}</span>
      </template>
      <template #cell-status="{ row }">
        <span class="xg-pill" :class="row.is_active ? 'xg-pill--green' : 'xg-pill--red'" :title="row.is_active ? '' : (row.deactivation_reason || '')">
          {{ row.is_active ? t('userMgmt.statusActive') : t('userMgmt.statusFrozen') }}
        </span>
      </template>
    </XGrid>

    <!-- ── Create / Edit User Modal ─────────────────────────────────────────── -->
    <CModal :visible="showForm" @close="showForm=false" size="xl" backdrop="static" scrollable>
      <CModalHeader>
        <CModalTitle>{{ editTarget ? t('userMgmt.editTitle', { name: editTarget.name }) : t('userMgmt.addTitle') }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <CAlert v-if="formError" color="danger" class="small py-2">{{ formError }}</CAlert>

        <CRow class="g-3 mb-3">
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ t('userMgmt.fullName') }} <span class="text-danger">*</span></CFormLabel>
            <CFormInput v-model="form.name" :placeholder="t('userMgmt.fullNamePlaceholder')" />
          </CCol>
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ t('userMgmt.phone') }}</CFormLabel>
            <CFormInput v-model="form.phone" placeholder="+255 7xx xxx xxx" />
          </CCol>
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ t('common.email') }} <span class="text-danger">*</span></CFormLabel>
            <CFormInput v-model="form.email" type="email" />
          </CCol>
          <CCol v-if="!editTarget" md="12">
            <CAlert color="info" class="py-2 small mb-0">
              <strong>📱 {{ t('activate.smsInfoTitle') }}.</strong> {{ t('activate.smsInfo') }}
            </CAlert>
          </CCol>
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ t('common.school') }}</CFormLabel>
            <CFormSelect v-model="form.school_id">
              <option value="">{{ t('userMgmt.noSchool') }}</option>
              <option v-for="s in schools" :key="s.id" :value="s.id">{{ s.name }}</option>
            </CFormSelect>
          </CCol>
          <CCol md="6">
            <CFormLabel class="fw-semibold">{{ t('userMgmt.colRole') }} <span class="text-danger">*</span></CFormLabel>
            <CFormSelect v-model="form.role">
              <option value="">{{ t('userMgmt.selectRole') }}</option>
              <option v-for="r in allRoles" :key="r.id" :value="r.name">{{ getRoleLabel(r.name) }}</option>
            </CFormSelect>
          </CCol>
        </CRow>

        <!-- Direct permissions (optional overrides) -->
        <div class="fw-semibold mb-2">{{ t('userMgmt.directPermissions') }}
          <span class="text-muted fw-normal small ms-1">{{ t('userMgmt.directPermissionsHint') }}</span>
        </div>
        <CRow class="g-2">
          <CCol v-for="(perms, module) in allPermGrps" :key="module" xs="12" sm="6" lg="4">
            <div class="border rounded-3 overflow-hidden">
              <div
                class="d-flex align-items-center justify-content-between px-3 py-2 fw-semibold small"
                style="cursor:pointer; background:#f8f9fa;"
                :style="moduleActive(perms, formPerms) === perms.length ? 'background:#e9f5ee; color:#007f3e;' : ''"
                @click="perms.forEach(p => { const s=new Set(formPerms); const all=perms.every(x=>s.has(x)); perms.forEach(x=>all?s.delete(x):s.add(x)); formPerms=s })"
              >
                {{ moduleLabel(module) }}
                <span class="text-muted" style="font-size:.72rem;">{{ moduleActive(perms, formPerms) }}/{{ perms.length }}</span>
              </div>
              <div class="p-2">
                <div
                  v-for="perm in perms" :key="perm"
                  class="d-flex align-items-center gap-2 px-2 py-1 rounded mb-1"
                  style="cursor:pointer; font-size:.8rem;"
                  :style="formPerms.has(perm) ? 'background:rgba(0,127,62,.08);' : ''"
                  @click="toggleFormPerm(perm)"
                >
                  <div class="rounded-circle flex-shrink-0"
                    style="width:14px;height:14px;border:2px solid #dee2e6;transition:all .15s;"
                    :style="formPerms.has(perm) ? 'background:#007f3e;border-color:#007f3e;' : ''"
                  />
                  <span :class="formPerms.has(perm) ? 'fw-semibold text-dark' : 'text-muted'">
                    {{ permissionLabel(perm) }}
                  </span>
                </div>
              </div>
            </div>
          </CCol>
        </CRow>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="showForm=false">{{ t('common.cancel') }}</CButton>
        <CButton color="success" :disabled="saving || !form.name || !form.email || !form.role" @click="saveUser">
          <CSpinner v-if="saving" size="sm" class="me-1" />
          {{ editTarget ? t('userMgmt.saveChanges') : t('userMgmt.createUser') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- ── Activation code (shown once) ────────────────────────────────────────── -->
    <CModal :visible="!!codeResult" @close="closeCode" backdrop="static">
      <CModalHeader><CModalTitle>🔑 {{ t('userMgmt.activationCodeTitle') }}</CModalTitle></CModalHeader>
      <CModalBody v-if="codeResult">
        <div class="text-muted small mb-2">{{ t('userMgmt.activationCodeFor', { name: codeResult.name }) }}</div>
        <div class="d-flex align-items-center gap-2 mb-3">
          <div class="flex-grow-1 text-center fw-bold py-2 rounded" style="font-size:2rem; letter-spacing:.4em; font-family:ui-monospace,monospace; background:#f1f5f9;">{{ codeResult.code }}</div>
          <CButton color="secondary" variant="outline" @click="copyCode">{{ codeCopied ? t('userMgmt.copied') : t('userMgmt.copy') }}</CButton>
        </div>
        <p class="mb-2">{{ t('userMgmt.activationCodeHow', { identifier: codeResult.identifier }) }}</p>
        <p class="small text-muted mb-2">{{ t('userMgmt.activationCodeExpires', { when: codeExpiry }) }}</p>
        <CAlert color="warning" class="py-2 small mb-0">{{ t('userMgmt.activationCodeOnce') }}</CAlert>
      </CModalBody>
      <CModalFooter><CButton color="primary" @click="closeCode">{{ t('common.close') }}</CButton></CModalFooter>
    </CModal>

    <!-- ── Freeze / Deactivate Modal ─────────────────────────────────────────── -->
    <CModal :visible="showDeactivate" @close="showDeactivate=false" size="sm" backdrop="static">
      <CModalHeader style="border-bottom:2px solid #dc3545;">
        <CModalTitle class="text-danger">{{ t('userMgmt.freezeTitle') }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <p>{{ t('userMgmt.freezeIntro', { name: deactivateTarget?.name }) }}</p>
        <p class="text-danger small mb-3">
          {{ t('userMgmt.freezeWarning') }}
        </p>
        <CFormLabel class="fw-semibold">{{ t('userMgmt.reason') }} <span class="text-muted fw-normal">{{ t('userMgmt.reasonOptional') }}</span></CFormLabel>
        <CFormTextarea v-model="deactivateReason" rows="3" :placeholder="t('userMgmt.reasonPlaceholder')" />
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="showDeactivate=false">{{ t('common.cancel') }}</CButton>
        <CButton color="danger" :disabled="deactivating" @click="doDeactivate">
          <CSpinner v-if="deactivating" size="sm" class="me-1" />
          {{ t('userMgmt.freezeAccount') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- ── Permissions Editor Modal ───────────────────────────────────────────── -->
    <CModal :visible="showPerms" @close="showPerms=false" size="xl" scrollable>
      <CModalHeader>
        <CModalTitle>{{ t('userMgmt.permsTitle', { name: permsTarget?.name }) }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <p class="text-muted small mb-3">
          {{ t('userMgmt.permsIntro', { count: editorPerms.size }) }}
        </p>
        <CRow class="g-2">
          <CCol v-for="(perms, module) in allPermGrps" :key="module" xs="12" sm="6" lg="4">
            <div class="border rounded-3 overflow-hidden">
              <div
                class="d-flex align-items-center justify-content-between px-3 py-2 fw-semibold small"
                style="cursor:pointer;"
                :style="moduleActive(perms, editorPerms) === perms.length
                  ? 'background:#007f3e;color:#fff;'
                  : moduleActive(perms, editorPerms) > 0
                    ? 'background:#e9f5ee;color:#007f3e;'
                    : 'background:#f8f9fa;'"
                @click="toggleEditorModule(perms)"
              >
                {{ moduleLabel(module) }}
                <span style="font-size:.72rem;">{{ moduleActive(perms, editorPerms) }}/{{ perms.length }}</span>
              </div>
              <div class="p-2">
                <div
                  v-for="perm in perms" :key="perm"
                  class="d-flex align-items-center gap-2 px-2 py-1 rounded mb-1"
                  style="cursor:pointer;font-size:.8rem;"
                  :style="editorPerms.has(perm) ? 'background:rgba(0,127,62,.08);' : ''"
                  @click="toggleEditorPerm(perm)"
                >
                  <div class="rounded-circle flex-shrink-0"
                    style="width:14px;height:14px;border:2px solid #dee2e6;"
                    :style="editorPerms.has(perm) ? 'background:#007f3e;border-color:#007f3e;' : ''"
                  />
                  <span :class="editorPerms.has(perm) ? 'fw-semibold text-dark' : 'text-muted'">
                    {{ permissionLabel(perm) }}
                  </span>
                </div>
              </div>
            </div>
          </CCol>
        </CRow>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="showPerms=false">{{ t('common.cancel') }}</CButton>
        <CButton color="success" :disabled="savingPerms" @click="saveEditorPerms">
          <CSpinner v-if="savingPerms" size="sm" class="me-1" />
          {{ t('userMgmt.savePermissions') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- ── Restrict Permissions Modal ──────────────────────────────────────────── -->
    <CModal :visible="showRestrict" @close="showRestrict=false" size="xl" scrollable backdrop="static">
      <CModalHeader style="border-bottom:2px solid #dc3545;">
        <CModalTitle>{{ t('userMgmt.restrictTitle', { name: restrictTarget?.name }) }}</CModalTitle>
      </CModalHeader>
      <CModalBody>
        <CAlert color="warning" class="small py-2 mb-3">
          {{ t('userMgmt.restrictWarning', { count: restrictedPerms.size }) }}
        </CAlert>
        <CRow class="g-2">
          <CCol v-for="(perms, module) in allPermGrps" :key="module" xs="12" sm="6" lg="4">
            <div class="border rounded-3 overflow-hidden">
              <div
                class="d-flex align-items-center justify-content-between px-3 py-2 fw-semibold small"
                style="cursor:pointer;"
                :style="perms.every(p => restrictedPerms.has(p))
                  ? 'background:#dc3545;color:#fff;'
                  : perms.some(p => restrictedPerms.has(p))
                    ? 'background:#fff3f3;color:#dc3545;'
                    : 'background:#f8f9fa;'"
                @click="toggleRestrictModule(perms)"
              >
                {{ moduleLabel(module) }}
                <span style="font-size:.72rem;">
                  {{ t('userMgmt.blockedCount', { done: perms.filter(p => restrictedPerms.has(p)).length, total: perms.length }) }}
                </span>
              </div>
              <div class="p-2">
                <div
                  v-for="perm in perms" :key="perm"
                  class="d-flex align-items-center gap-2 px-2 py-1 rounded mb-1"
                  style="cursor:pointer;font-size:.8rem;"
                  :style="restrictedPerms.has(perm) ? 'background:rgba(220,53,69,.08);' : ''"
                  @click="toggleRestrict(perm)"
                >
                  <div class="rounded-circle flex-shrink-0"
                    style="width:14px;height:14px;border:2px solid #dee2e6;transition:all .15s;"
                    :style="restrictedPerms.has(perm) ? 'background:#dc3545;border-color:#dc3545;' : ''"
                  />
                  <span :class="restrictedPerms.has(perm) ? 'fw-semibold text-danger' : 'text-muted'">
                    {{ permissionLabel(perm) }}
                  </span>
                  <CBadge v-if="restrictedPerms.has(perm)" color="danger" class="ms-auto" style="font-size:.65rem;">{{ t('userMgmt.blocked') }}</CBadge>
                </div>
              </div>
            </div>
          </CCol>
        </CRow>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="showRestrict=false">{{ t('common.cancel') }}</CButton>
        <CButton color="danger" :disabled="savingRestrict" @click="saveRestrict">
          <CSpinner v-if="savingRestrict" size="sm" class="me-1" />
          {{ t('userMgmt.applyRestrictions') }}
        </CButton>
      </CModalFooter>
    </CModal>

    <!-- ── Delete Confirm Modal ───────────────────────────────────────────────── -->
    <CModal :visible="!!confirmDelete" @close="confirmDelete=null" size="sm">
      <CModalHeader><CModalTitle>{{ t('userMgmt.deleteTitle') }}</CModalTitle></CModalHeader>
      <CModalBody>
        {{ t('userMgmt.deleteBody', { name: confirmDelete?.name }) }}
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="ghost" @click="confirmDelete=null">{{ t('common.cancel') }}</CButton>
        <CButton color="danger" @click="doDelete">{{ t('userMgmt.deletePermanently') }}</CButton>
      </CModalFooter>
    </CModal>

  </CContainer>
</template>
