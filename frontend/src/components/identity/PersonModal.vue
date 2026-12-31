<template>
  <CModal :visible="!!id" size="xl" class="modal-fullscreen-md-down" @close="$emit('close')">
    <CModalHeader><CModalTitle>{{ person?.full_name || '…' }}</CModalTitle></CModalHeader>
    <CModalBody>
      <div v-if="!person" class="text-center py-5"><CSpinner color="primary" /></div>
      <CRow v-else class="g-4">
        <CCol lg="7">
          <CardPreview v-if="shown" :key="person.id" :card="shown" :school="face.school" :templates="templates" />
        </CCol>

        <CCol lg="5">
          <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
            <span v-if="person.card" :class="STATUS_PILL[person.card.effective_status]">{{ t(`identity.status.${person.card.effective_status}`) }}</span>
            <span class="xg-pill">{{ t(`identity.categories.${person.category}`) }}</span>
            <span v-if="!person.holder_active" class="xg-pill xg-pill--red">{{ t('identity.inactive') }}</span>
          </div>

          <div v-if="canManage" class="d-flex flex-wrap gap-2 mb-3">
            <CButton v-if="status === 'draft'" color="primary" size="sm" :disabled="busy" @click="submit">➤ {{ t('identity.actions.submit') }}</CButton>
            <CButton v-if="['approved', 'printed', 'active'].includes(status)" color="primary" size="sm" @click="$emit('print', [person.card.id])">🖨 {{ t('identity.actions.print') }}</CButton>
            <CButton v-if="canIssue" color="primary" size="sm" :disabled="busy" @click="run(() => identity.issue(person.id))">＋ {{ t('identity.actions.newCard') }}</CButton>
            <template v-if="['printed', 'active', 'lost', 'expired'].includes(status)">
              <select v-model="replaceReason" class="form-select form-select-sm w-auto" :aria-label="t('identity.reason')">
                <option v-for="r in ['lost', 'damaged', 'renewal', 'details_changed']" :key="r" :value="r">{{ t(`identity.replaceReasons.${r}`) }}</option>
              </select>
              <CButton color="secondary" variant="outline" size="sm" :disabled="busy" @click="replace">⟳ {{ t('identity.actions.replace') }}</CButton>
            </template>
          </div>

          <CForm v-if="canManage" class="mb-3" @submit.prevent="save">
            <CRow class="g-2">
              <CCol v-if="!person.linked" xs="12"><CFormInput v-model="form.full_name" size="sm" :label="t('identity.fields.name')" maxlength="160" /></CCol>
              <CCol sm="6"><CFormInput v-model="form.designation" size="sm" :label="t('identity.fields.designation')" :placeholder="person.profile.designation || ''" maxlength="100" /></CCol>
              <CCol sm="6"><CFormInput v-model="form.unit" size="sm" :label="t('identity.fields.unit')" :placeholder="person.profile.unit || ''" maxlength="100" /></CCol>
              <CCol v-if="person.category === 'student'" xs="12"><CFormInput v-model="form.house" size="sm" :label="t('identity.card.house')" maxlength="40" /></CCol>
              <CCol sm="4">
                <CFormSelect v-model="form.blood_group" size="sm" :label="t('identity.card.bloodGroup')">
                  <option value="">—</option>
                  <option v-for="b in BLOOD_GROUPS" :key="b" :value="b">{{ b }}</option>
                </CFormSelect>
              </CCol>
              <CCol sm="8"><CFormInput v-model="form.emergency_name" size="sm" :label="t('identity.fields.emergencyName')" :placeholder="person.profile.emergency_name || ''" maxlength="120" /></CCol>
              <CCol sm="6"><CFormInput v-model="form.emergency_phone" size="sm" type="tel" :label="t('identity.fields.emergencyPhone')" :placeholder="person.profile.emergency_phone || ''" maxlength="20" /></CCol>
              <CCol sm="6">
                <label class="form-label">{{ t('identity.fields.photo') }}</label>
                <input type="file" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" @change="choosePhoto" />
                <div v-if="photoError" class="text-danger small mt-1" role="alert">{{ photoError }}</div>
              </CCol>
              <CCol xs="12" class="text-end"><CButton color="primary" variant="outline" size="sm" type="submit" :disabled="busy">{{ t('common.save') }}</CButton></CCol>
            </CRow>
          </CForm>

          <XGrid :columns="cardColumns" :rows="person.cards" :empty="t('identity.empty')" :min-width="320" class="mb-3">
            <template #cell-serial_number="{ row }"><span class="xg-mono">{{ row.serial_number }}</span></template>
            <template #cell-status="{ row }"><span :class="STATUS_PILL[row.effective_status]">{{ t(`identity.status.${row.effective_status}`) }}</span></template>
          </XGrid>
          <div class="overflow-auto" style="max-height: 220px">
            <XGrid :columns="eventColumns" :rows="person.events" :empty="t('identity.empty')" :min-width="320" />
          </div>
        </CCol>
      </CRow>
    </CModalBody>
  </CModal>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import CardPreview from './CardPreview.vue'
import XGrid from '@/components/XGrid.vue'
import identity from '@/services/identity'
import { BLOOD_GROUPS, STATUS_PILL } from '@/utils/identityRoles'
import { readPhoto, typedFace } from '@/utils/identityFace'
import { photoProblem, preparePhoto } from '@/utils/photo'
import { useNotify } from '@/composables/useNotify'

const props = defineProps({
  id: { type: Number, default: null },
  templates: { type: Array, required: true },
  canManage: Boolean,
  /** Bumped by the parent after printing, so the card's new status is shown. */
  version: { type: Number, default: 0 },
})
const emit = defineEmits(['close', 'print', 'changed'])
const { t } = useI18n()
const notify = useNotify()

const person = ref(null)
const face = ref(null)
const busy = ref(false)
const photo = ref(null)
const photoError = ref('')
const replaceReason = ref('lost')
const photoUri = ref('')
const form = reactive({})

const status = computed(() => person.value?.card?.effective_status)
const canIssue = computed(() => !person.value?.card || ['revoked', 'replaced'].includes(status.value))

// Until a card is submitted the preview follows what is being typed; after that it shows what was approved.
const shown = computed(() => {
  if (!face.value) return null
  return !status.value || status.value === 'draft' ? typedFace(face.value.card, form, photoUri.value) : face.value.card
})
watch(photo, async (file) => { photoUri.value = await readPhoto(file) })

const cardColumns = computed(() => [
  { key: 'serial_number', label: t('identity.fields.serial'), w: '1.5fr' },
  { key: 'valid_until', label: t('identity.card.validUntil'), w: '1fr' },
  { key: 'status', label: t('common.status'), w: '1fr' },
])
const eventColumns = computed(() => [
  { key: 'action', label: t('identity.audit.action'), w: '1fr', value: (e) => t(`identity.events.${e.action}`) },
  { key: 'user_name', label: t('identity.audit.user'), w: '1fr' },
  { key: 'created_at', label: t('identity.audit.time'), w: '1.3fr', value: (e) => new Date(e.created_at).toLocaleString() },
])

async function choosePhoto(event) {
  const file = event.target.files[0] || null
  photoError.value = file ? photoProblem(file, t) : ''
  if (photoError.value) event.target.value = ''
  // A damaged file goes as it is, so the server can say what is wrong with it.
  photo.value = file && !photoError.value ? (await preparePhoto(file) || file) : null
}

async function load() {
  const id = props.id
  try {
    const [detail, preview] = await Promise.all([identity.person(id), identity.preview(id)])
    if (id !== props.id) return
    person.value = detail
    face.value = preview
    Object.assign(form, Object.fromEntries(Object.entries(detail.fields).map(([k, v]) => [k, v ?? ''])))
  } catch (e) {
    notify.fromError(e)
    emit('close')
  }
}
watch(() => [props.id, props.version], () => {
  if (!props.id) return
  if (person.value?.id !== props.id) {
    person.value = null
    face.value = null
    photo.value = null
  }
  load()
})

async function run(work) {
  busy.value = true
  try {
    await work()
    await load()
    emit('changed')
  } catch (e) {
    notify.fromError(e)
  } finally {
    busy.value = false
  }
}
const submit = () => run(async () => {
  const res = await identity.act('submit', [person.value.card.id])
  if (res.skipped.length) notify.warning(res.skipped[0].reason)
})
const replace = async () => {
  if (await notify.confirm({ title: t('identity.actions.replace'), message: person.value.card.serial_number, danger: true })) {
    run(() => identity.replace(person.value.card.id, replaceReason.value))
  }
}
const save = () => run(async () => {
  // Empty strings are sent on purpose: they clear an override and the record's own value applies again.
  await identity.update(person.value.id, { ...form, ...(photo.value ? { photo: photo.value } : {}) })
  notify.success(t('identity.saved'))
})
</script>
