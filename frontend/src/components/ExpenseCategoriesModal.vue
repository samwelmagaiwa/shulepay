<script setup>
/**
 * Manage expense categories.
 *
 * Category is a required field on every expense, but nothing in the app ever
 * created one — the backend has had full CRUD since the feature shipped and only
 * the GET was wired up. The result was a required dropdown that could never be
 * filled, so no expense could be recorded at all. This is that missing screen.
 */
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useExpensesStore } from '@/stores/expenses'

const props = defineProps({ visible: Boolean })
const emit = defineEmits(['update:visible', 'changed'])

const { t } = useI18n()
const store = useExpensesStore()

// The four values the backend accepts; anything else is rejected at validation.
const TYPES = ['operational', 'capital', 'staff', 'other']

const form = ref({ id: null, name: '', type: 'operational', description: '' })
const busy = ref(false)
const error = ref('')
const deleteTarget = ref(null)

function reset() {
  form.value = { id: null, name: '', type: 'operational', description: '' }
  error.value = ''
  deleteTarget.value = null
}

function edit(category) {
  form.value = {
    id: category.id,
    name: category.name || '',
    type: category.type || 'operational',
    description: category.description || '',
  }
  error.value = ''
}

async function save() {
  if (!form.value.name.trim()) {
    error.value = t('expenseCategories.nameRequired')
    return
  }
  busy.value = true
  error.value = ''
  try {
    const payload = {
      name: form.value.name.trim(),
      type: form.value.type,
      description: form.value.description?.trim() || null,
    }
    if (form.value.id) await store.updateCategory(form.value.id, payload)
    else await store.createCategory(payload)
    reset()
    emit('changed')
  } catch (e) {
    error.value = e?.response?.data?.message
      || Object.values(e?.response?.data?.errors || {})[0]?.[0]
      || t('expenseCategories.saveFailed')
  } finally {
    busy.value = false
  }
}

async function remove() {
  busy.value = true
  error.value = ''
  try {
    await store.deleteCategory(deleteTarget.value.id)
    deleteTarget.value = null
    emit('changed')
  } catch (e) {
    // A category already used by an expense cannot be removed; say so plainly
    // rather than leaving the row looking as though the click did nothing.
    error.value = e?.response?.data?.message || t('expenseCategories.deleteFailed')
    deleteTarget.value = null
  } finally {
    busy.value = false
  }
}

// ── Sub-categories: optional, opened per category ──
const expanded = ref(null)            // id of the category whose sub-categories are open
const subDraft = ref({ name: '', editingId: null })
const subDeleteId = ref(null)         // the sub-category waiting for "delete?" to be confirmed
const subError = ref('')

function resetSub() {
  subDraft.value = { name: '', description: '', editingId: null }
  subDeleteId.value = null
  subError.value = ''
}

function toggleSubs(category) {
  expanded.value = expanded.value === category.id ? null : category.id
  resetSub()
}

function editSub(sub) {
  subDraft.value = { name: sub.name, description: sub.description || '', editingId: sub.id }
  subDeleteId.value = null
  subError.value = ''
}

const subMessage = (e, fallback) => e?.response?.data?.message
  || Object.values(e?.response?.data?.errors || {})[0]?.[0]
  || fallback

async function saveSub(category) {
  const name = subDraft.value.name.trim()
  const description = subDraft.value.description.trim() || null
  if (!name) { subError.value = t('expenseCategories.subNameRequired'); return }
  busy.value = true
  subError.value = ''
  try {
    if (subDraft.value.editingId) await store.updateSubcategory(subDraft.value.editingId, { name, description })
    else await store.createSubcategory(category.id, { name, description })
    resetSub()
    emit('changed')
  } catch (e) {
    subError.value = subMessage(e, t('expenseCategories.subSaveFailed'))
  } finally {
    busy.value = false
  }
}

async function removeSub(sub) {
  busy.value = true
  subError.value = ''
  try {
    await store.deleteSubcategory(sub.id)
    resetSub()
    emit('changed')
  } catch (e) {
    // one already used by an expense cannot go; the server says how many
    subError.value = subMessage(e, t('expenseCategories.subDeleteFailed'))
    subDeleteId.value = null
  } finally {
    busy.value = false
  }
}

watch(() => props.visible, (open) => {
  if (open) { reset(); expanded.value = null; resetSub(); store.fetchCategories() }
})
</script>

<template>
  <CModal :visible="visible" size="lg" alignment="center" @close="emit('update:visible', false)">
    <CModalHeader>
      <CModalTitle>{{ t('expenseCategories.title') }}</CModalTitle>
    </CModalHeader>

    <CModalBody>
      <CAlert v-if="error" color="danger" class="py-2 small">{{ error }}</CAlert>

      <!-- Add / edit form -->
      <CRow class="g-2 align-items-end mb-3">
        <CCol xs="12" md="4">
          <label class="form-label small fw-semibold mb-1">
            {{ t('expenseCategories.name') }} <span class="text-danger">*</span>
          </label>
          <CFormInput v-model="form.name" size="sm"
                      :placeholder="t('expenseCategories.namePlaceholder')"
                      @keyup.enter="save" />
        </CCol>
        <CCol xs="12" md="3">
          <label class="form-label small fw-semibold mb-1">{{ t('expenseCategories.type') }}</label>
          <!-- The option carries its meaning: these are accounting buckets whose
               names do not explain themselves to whoever is filing an expense. -->
          <CFormSelect v-model="form.type" size="sm">
            <option v-for="ty in TYPES" :key="ty" :value="ty">
              {{ t('expenseCategories.types.' + ty) }} — {{ t('expenseCategories.typeHints.' + ty) }}
            </option>
          </CFormSelect>
          <div class="form-text" style="font-size:.72rem; line-height:1.3;">
            {{ t('expenseCategories.typeHints.' + form.type) }}
          </div>
        </CCol>
        <CCol xs="12" md="3">
          <label class="form-label small fw-semibold mb-1">{{ t('expenseCategories.description') }}</label>
          <CFormInput v-model="form.description" size="sm"
                      :placeholder="t('common.optional')" @keyup.enter="save" />
        </CCol>
        <CCol xs="12" md="2" class="d-flex gap-1">
          <CButton color="primary" size="sm" class="flex-fill" :disabled="busy" @click="save">
            <CSpinner v-if="busy" size="sm" class="me-1" />
            {{ form.id ? t('common.save') : t('common.add') }}
          </CButton>
          <CButton v-if="form.id" color="secondary" variant="outline" size="sm" :disabled="busy" @click="reset">
            {{ t('common.cancel') }}
          </CButton>
        </CCol>
      </CRow>

      <div v-if="!store.categories.length" class="text-center text-muted py-4 border rounded">
        {{ t('expenseCategories.none') }}
      </div>

      <!-- Only the list scrolls; the form above and the footer stay put. -->
      <div v-else class="ec-scroll">
      <CTable small hover class="mb-0" style="font-size:.85rem;">
        <CTableHead class="table-light">
          <CTableRow>
            <CTableHeaderCell>{{ t('expenseCategories.name') }}</CTableHeaderCell>
            <CTableHeaderCell>{{ t('expenseCategories.type') }}</CTableHeaderCell>
            <CTableHeaderCell>{{ t('expenseCategories.description') }}</CTableHeaderCell>
            <CTableHeaderCell>{{ t('expenseCategories.subcategories') }}</CTableHeaderCell>
            <CTableHeaderCell class="text-end" style="width:1%">{{ t('common.actions') }}</CTableHeaderCell>
          </CTableRow>
        </CTableHead>
        <CTableBody>
          <template v-for="c in store.categories" :key="c.id">
            <CTableRow>
              <CTableDataCell class="fw-semibold">{{ c.name }}</CTableDataCell>
              <CTableDataCell>
                <CBadge color="secondary" shape="rounded-pill">
                  {{ t('expenseCategories.types.' + (c.type || 'other')) }}
                </CBadge>
              </CTableDataCell>
              <CTableDataCell class="text-muted">{{ c.description || '—' }}</CTableDataCell>
              <CTableDataCell>
                <CButton size="sm" color="primary" variant="outline" @click="toggleSubs(c)">
                  {{ expanded === c.id ? '▾' : '▸' }} {{ t('expenseCategories.subcategories') }}
                  <CBadge color="primary" shape="rounded-pill" class="ms-1">{{ (c.subcategories || []).length }}</CBadge>
                </CButton>
              </CTableDataCell>
              <CTableDataCell class="text-end text-nowrap">
                <CButton size="sm" color="secondary" variant="ghost" @click="edit(c)">✏️</CButton>
                <CButton size="sm" color="danger" variant="ghost" @click="deleteTarget = c">🗑️</CButton>
              </CTableDataCell>
            </CTableRow>

            <!-- The sub-categories of this category (optional, as many as needed) -->
            <CTableRow v-if="expanded === c.id" class="ec-subrow">
              <CTableDataCell colspan="5">
                <div class="ec-subbox">
                  <div class="ec-subhead">{{ t('expenseCategories.subHint') }}</div>

                  <div v-if="(c.subcategories || []).length" class="ec-chips">
                    <span v-for="s in c.subcategories" :key="s.id" class="ec-chip" :class="{ 'ec-chip--edit': subDraft.editingId === s.id }">
                      <span class="ec-chip-name">{{ s.name }}</span>
                      <span v-if="s.description" class="ec-chip-desc">· {{ s.description }}</span>
                      <template v-if="subDeleteId === s.id">
                        <button type="button" class="ec-chip-btn ec-chip-btn--yes" :disabled="busy" :title="t('common.delete')" @click="removeSub(s)">✔</button>
                        <button type="button" class="ec-chip-btn" :title="t('common.cancel')" @click="subDeleteId = null">✖</button>
                      </template>
                      <template v-else>
                        <button type="button" class="ec-chip-btn" :title="t('common.edit')" @click="editSub(s)">✏️</button>
                        <button type="button" class="ec-chip-btn" :title="t('common.delete')" @click="subDeleteId = s.id">🗑️</button>
                      </template>
                    </span>
                  </div>

                  <div class="ec-subadd">
                    <CFormInput v-model="subDraft.name" size="sm" maxlength="150" :invalid="!!subError"
                                :placeholder="t('expenseCategories.subPlaceholder')"
                                @input="subError = ''" @keyup.enter="saveSub(c)" />
                    <CFormInput v-model="subDraft.description" size="sm" maxlength="500"
                                :placeholder="t('expenseCategories.subDescPlaceholder')" @keyup.enter="saveSub(c)" />
                    <div class="d-flex gap-2">
                      <CButton color="primary" size="sm" :disabled="busy" @click="saveSub(c)">
                        {{ subDraft.editingId ? t('common.save') : '+ ' + t('common.add') }}
                      </CButton>
                      <CButton v-if="subDraft.editingId" color="secondary" variant="outline" size="sm" @click="resetSub">
                        {{ t('common.cancel') }}
                      </CButton>
                    </div>
                  </div>
                  <div v-if="subError" class="ec-suberr">{{ subError }}</div>
                </div>
              </CTableDataCell>
            </CTableRow>
          </template>
        </CTableBody>
      </CTable>
      </div>
    </CModalBody>

    <CModalFooter>
      <CButton color="secondary" variant="ghost" @click="emit('update:visible', false)">
        {{ t('common.close') }}
      </CButton>
    </CModalFooter>
  </CModal>

  <CModal :visible="!!deleteTarget" size="sm" alignment="center" @close="deleteTarget = null">
    <CModalHeader><CModalTitle>{{ t('expenseCategories.deleteTitle') }}</CModalTitle></CModalHeader>
    <CModalBody class="small">
      {{ t('expenseCategories.deleteBody', { name: deleteTarget?.name }) }}
    </CModalBody>
    <CModalFooter class="gap-2">
      <CButton color="secondary" @click="deleteTarget = null">{{ t('common.cancel') }}</CButton>
      <CButton color="danger" :disabled="busy" @click="remove">
        <CSpinner v-if="busy" size="sm" class="me-1" />{{ t('common.delete') }}
      </CButton>
    </CModalFooter>
  </CModal>
</template>

<style scoped>
.ec-scroll { max-height: min(50vh, 420px); overflow: auto; }
.ec-subrow > td { background: var(--cui-tertiary-bg, #f6f8fb); padding-top: 0; }
.ec-subbox { padding: 10px 12px; border-left: 3px solid #5856d6; background: #fff; border-radius: 0 6px 6px 0; }
.ec-subhead { font-size: .75rem; color: #7b8794; margin-bottom: 8px; }
.ec-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
.ec-chip { display: inline-flex; align-items: center; gap: 2px; padding: 3px 6px 3px 12px; border: 1px solid #d5dbea; border-radius: 999px; background: #f4f5ff; font-size: .82rem; }
.ec-chip--edit { border-color: #5856d6; background: #e9e8ff; }
.ec-chip-name { font-weight: 600; color: #2c3350; }
.ec-chip-btn { border: 0; background: transparent; padding: 0 3px; line-height: 1; cursor: pointer; font-size: .8rem; opacity: .7; }
.ec-chip-btn:hover { opacity: 1; }
.ec-chip-btn--yes { color: #e55353; }
.ec-subadd { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr) auto; gap: 8px; align-items: center; }
.ec-subadd :deep(.btn) { white-space: nowrap; }
.ec-chip-desc { color: #7b8794; font-size: .75rem; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
@media (max-width: 576px) { .ec-subadd { grid-template-columns: 1fr; } }
.ec-suberr { margin-top: 6px; font-size: .78rem; color: #e55353; }
.ec-scroll thead th { position: sticky; top: 0; z-index: 1; background: var(--cui-tertiary-bg, #f3f4f7); }
</style>
