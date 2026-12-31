<template>
  <CModal :visible="visible" size="xl" backdrop="static" class="modal-fullscreen-sm-down" @close="$emit('close')">
    <CModalHeader><CModalTitle>{{ t('identity.actions.register') }}</CModalTitle></CModalHeader>
    <CForm novalidate @submit.prevent="save">
      <CModalBody>
        <CAlert v-if="error" color="danger" class="py-2">{{ error }}</CAlert>
        <CRow class="g-4">
        <CCol lg="6">
        <CRow class="g-3">
          <CCol md="6">
            <CFormSelect v-model="category" :label="t('identity.fields.category')">
              <option v-for="c in CATEGORIES" :key="c" :value="c">{{ t(`identity.categories.${c}`) }}</option>
            </CFormSelect>
          </CCol>
          <CCol v-if="external" md="6">
            <CFormSelect v-model="source" :label="t('identity.fields.source')">
              <option value="record">{{ t('identity.fields.fromRecord') }}</option>
              <option value="name">{{ t('identity.fields.byName') }}</option>
            </CFormSelect>
          </CCol>

          <CCol v-if="byName" xs="12">
            <CFormInput v-model="form.full_name" :label="t('identity.fields.name')" maxlength="160" required />
          </CCol>
          <CCol v-else xs="12">
            <label class="form-label">{{ t(category === 'student' ? 'identity.categories.student' : 'identity.dashboard.staff') }}</label>
            <div v-if="picked" class="border rounded p-2">
              <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                  <div class="fw-semibold">{{ picked.full_name }}</div>
                  <div class="small text-muted">{{ [picked.number, picked.designation, picked.unit, picked.academic_year].filter(Boolean).join(' · ') }}</div>
                  <div class="small text-muted">{{ [picked.date_of_birth, picked.blood_group, picked.emergency_name, picked.emergency_phone].filter(Boolean).join(' · ') }}</div>
                </div>
                <CButton color="secondary" variant="outline" size="sm" @click="clearPick">{{ t('identity.actions.change') }}</CButton>
              </div>
            </div>
            <template v-else>
              <CFormInput v-model="search" :placeholder="t('identity.searchPlaceholder')" maxlength="100" @input="debounced" />
              <div class="list-group mt-1 overflow-auto" style="max-height: 220px">
                <button v-for="c in candidates" :key="c.id" type="button" class="list-group-item list-group-item-action py-1" @click="pick(c)">
                  <span class="fw-semibold">{{ c.full_name }}</span>
                  <span class="small text-muted ms-2">{{ [c.number, c.unit].filter(Boolean).join(' · ') }}</span>
                </button>
                <div v-if="searched && !candidates.length" class="list-group-item text-muted small">{{ t('identity.empty') }}</div>
              </div>
            </template>
          </CCol>

          <CCol md="6"><CFormInput v-model="form.designation" :label="t('identity.fields.designation')" :placeholder="picked?.designation || ''" maxlength="100" /></CCol>
          <CCol md="6"><CFormInput v-model="form.unit" :label="t('identity.fields.unit')" :placeholder="picked?.unit || ''" maxlength="100" /></CCol>
          <CCol v-if="category === 'student'" md="12"><CFormInput v-model="form.house" :label="t('identity.card.house')" maxlength="40" /></CCol>
          <CCol md="4">
            <CFormSelect v-model="form.blood_group" :label="t('identity.card.bloodGroup')">
              <option value="">{{ picked?.blood_group || '—' }}</option>
              <option v-for="b in BLOOD_GROUPS" :key="b" :value="b">{{ b }}</option>
            </CFormSelect>
          </CCol>
          <CCol md="4"><CFormInput v-model="form.emergency_name" :label="t('identity.fields.emergencyName')" :placeholder="picked?.emergency_name || ''" maxlength="120" /></CCol>
          <CCol md="4"><CFormInput v-model="form.emergency_phone" type="tel" :label="t('identity.fields.emergencyPhone')" :placeholder="picked?.emergency_phone || ''" maxlength="20" /></CCol>
          <CCol md="6">
            <label class="form-label">{{ t('identity.fields.photo') }} <span v-if="picked?.has_photo" class="xg-pill xg-pill--green">✓</span></label>
            <input ref="file" type="file" class="form-control" accept="image/jpeg,image/png,image/webp" @change="choosePhoto" />
            <div v-if="photoError" class="text-danger small mt-1" role="alert">{{ photoError }}</div>
          </CCol>
          <CCol md="6"><CFormInput v-model="form.valid_until" type="date" :min="tomorrow" :label="t('identity.card.validUntil')" /></CCol>
        </CRow>
        </CCol>
        <CCol lg="6">
          <CardPreview v-if="preview" :card="preview" :school="draft.school" :templates="templates" />
        </CCol>
        </CRow>
      </CModalBody>
      <CModalFooter>
        <CButton color="secondary" variant="outline" @click="$emit('close')">{{ t('common.cancel') }}</CButton>
        <CButton color="primary" type="submit" :disabled="saving || (byName ? !form.full_name.trim() : !picked)">
          <CSpinner v-if="saving" size="sm" /> {{ t('common.save') }}
        </CButton>
      </CModalFooter>
    </CForm>
  </CModal>
</template>

<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import CardPreview from './CardPreview.vue'
import identity from '@/services/identity'
import { readPhoto, typedFace } from '@/utils/identityFace'
import { photoProblem, preparePhoto } from '@/utils/photo'
import { BLOOD_GROUPS, CATEGORIES } from '@/utils/identityRoles'

const props = defineProps({ visible: Boolean, templates: { type: Array, default: () => [] } })
const emit = defineEmits(['close', 'saved'])
const { t } = useI18n()

const blank = () => ({ full_name: '', designation: '', unit: '', house: '', blood_group: '', emergency_name: '', emergency_phone: '', valid_until: '', photo: null })
const form = reactive(blank())
const category = ref('student')
const source = ref('record')
const search = ref('')
const candidates = ref([])
const searched = ref(false)
const picked = ref(null)
const saving = ref(false)
const error = ref('')
const file = ref(null)
const draft = ref(null)
const photoUri = ref('')
const photoError = ref('')
const tomorrow = new Date(Date.now() + 86400000).toISOString().slice(0, 10)

// Only non-teaching and security workers may exist without a staff record.
const external = computed(() => ['non_teaching', 'security'].includes(category.value))
const byName = computed(() => external.value && source.value === 'name')

let request = 0
let timer
async function lookup() {
  const mine = ++request
  try {
    const found = await identity.candidates(category.value === 'student' ? 'student' : 'staff', search.value)
    if (mine === request) {
      candidates.value = found
      searched.value = true
    }
  } catch (e) {
    error.value = e.response?.data?.message || t('exams.notify.generic')
  }
}
const debounced = () => { clearTimeout(timer); timer = setTimeout(lookup, 300) }

function pick(candidate) {
  picked.value = candidate
}
function clearPick() {
  picked.value = null
  candidates.value = []
  searched.value = false
  if (!byName.value && props.visible) lookup()
}
async function choosePhoto(event) {
  const file = event.target.files[0] || null
  photoError.value = file ? photoProblem(file, t) : ''
  if (photoError.value) event.target.value = ''
  // A damaged file goes as it is, so the server can say what is wrong with it.
  form.photo = file && !photoError.value ? (await preparePhoto(file) || file) : null
  photoUri.value = await readPhoto(form.photo)
}

// The card as it would look: the chosen record from the server, with what is being typed laid over it.
const preview = computed(() => draft.value && typedFace(draft.value.card, byName.value ? form : { ...form, full_name: '' }, photoUri.value))
let drawing = 0
async function draw() {
  const mine = ++drawing
  const key = category.value === 'student' ? 'student_id' : 'employee_id'
  try {
    const found = await identity.draft({ category: category.value, [key]: byName.value ? undefined : picked.value?.id })
    if (mine === drawing) draft.value = found
  } catch (e) {
    if (mine === drawing) draft.value = null
  }
}
watch([picked, category, source, () => props.visible], () => { if (props.visible) draw() })

async function save() {
  saving.value = true
  error.value = ''
  const fields = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''))
  if (!byName.value) {
    delete fields.full_name
    fields[category.value === 'student' ? 'student_id' : 'employee_id'] = picked.value.id
  }
  try {
    const saved = await identity.register({ ...fields, category: category.value })
    emit('saved', saved.id)
  } catch (e) {
    error.value = Object.values(e.response?.data?.errors || {}).flat()[0] || e.response?.data?.message || t('exams.notify.generic')
  } finally {
    saving.value = false
  }
}

// Not an @change handler on the selects: CoreUI emits that before the new value has reached the model.
watch([category, source], () => clearPick())
watch(() => props.visible, (open) => {
  if (!open) return
  Object.assign(form, blank())
  if (file.value) file.value.value = ''
  Object.assign(search, { value: '' })
  error.value = ''
  photoUri.value = ''
  photoError.value = ''
  draft.value = null
  clearPick()
})
onBeforeUnmount(() => clearTimeout(timer))
</script>
