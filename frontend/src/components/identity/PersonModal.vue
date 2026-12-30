<template>
  <CModal :visible="!!id" size="xl" class="modal-fullscreen-md-down" @close="$emit('close')">
    <CModalHeader><CModalTitle>{{ person?.full_name || '…' }}</CModalTitle></CModalHeader>
    <CModalBody>
      <div v-if="!person" class="text-center py-5"><CSpinner color="primary" /></div>
      <CRow v-else class="g-4">
        <CCol lg="7">
          <div class="d-flex flex-wrap gap-2 mb-2">
            <select v-model="templateId" class="form-select form-select-sm w-auto" :aria-label="t('identity.templates.title')">
              <option v-for="tp in templates" :key="tp.id" :value="tp.id">{{ tp.name }}</option>
            </select>
            <div class="btn-group" role="group">
              <button type="button" class="btn btn-sm" :class="orientation === 'portrait' ? 'btn-secondary' : 'btn-outline-secondary'" @click="orientation = 'portrait'">▯ {{ t('printing.portrait') }}</button>
              <button type="button" class="btn btn-sm" :class="orientation === 'landscape' ? 'btn-secondary' : 'btn-outline-secondary'" @click="orientation = 'landscape'">▭ {{ t('printing.landscape') }}</button>
            </div>
          </div>
          <div v-if="face && template" class="pm-preview">
            <div v-for="side in ['front', 'back']" :key="side" class="pm-card">
              <IdCardFace :card="face.card" :school="face.school" :template="template" :orientation="orientation" :side="side" />
            </div>
          </div>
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
                <input type="file" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp" @change="photo = $event.target.files[0] || null" />
              </CCol>
              <CCol xs="12" class="text-end"><CButton color="primary" variant="outline" size="sm" type="submit" :disabled="busy">{{ t('common.save') }}</CButton></CCol>
            </CRow>
          </CForm>

          <div class="fw-semibold small mb-1">{{ t('identity.history.cards') }}</div>
          <CTable small bordered responsive class="mb-3">
            <tbody>
              <tr v-for="c in person.cards" :key="c.id">
                <td class="xg-mono">{{ c.serial_number }}</td>
                <td>{{ c.valid_until }}</td>
                <td><span :class="STATUS_PILL[c.effective_status]">{{ t(`identity.status.${c.effective_status}`) }}</span></td>
              </tr>
              <tr v-if="!person.cards.length"><td class="text-muted text-center">{{ t('identity.empty') }}</td></tr>
            </tbody>
          </CTable>
          <div class="fw-semibold small mb-1">{{ t('identity.history.events') }}</div>
          <div class="overflow-auto" style="max-height: 180px">
            <CTable small bordered class="mb-0">
              <tbody>
                <tr v-for="e in person.events" :key="e.id">
                  <td>{{ t(`identity.events.${e.action}`) }}</td>
                  <td>{{ e.user_name }}</td>
                  <td class="small text-muted">{{ new Date(e.created_at).toLocaleString() }}</td>
                </tr>
              </tbody>
            </CTable>
          </div>
        </CCol>
      </CRow>
    </CModalBody>
  </CModal>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import IdCardFace from './IdCardFace.vue'
import identity from '@/services/identity'
import { BLOOD_GROUPS, STATUS_PILL } from '@/utils/identityRoles'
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
const replaceReason = ref('lost')
const templateId = ref(null)
const orientation = ref('landscape')
const form = reactive({})

const template = computed(() => props.templates.find((tp) => tp.id === templateId.value))
const status = computed(() => person.value?.card?.effective_status)
const canIssue = computed(() => !person.value?.card || ['revoked', 'replaced'].includes(status.value))

watch(templateId, () => { orientation.value = template.value?.orientation || 'landscape' })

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
    templateId.value = (props.templates.find((tp) => tp.is_default) || props.templates[0])?.id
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

<style scoped>
.pm-preview { display: flex; flex-wrap: wrap; gap: 16px; justify-content: center; padding: 16px; background: var(--cui-tertiary-bg, #f2f4f7); border: 1px solid var(--cui-border-color, #d8dbe0); border-radius: 6px; }
.pm-card { zoom: 1.15; box-shadow: 0 1px 8px rgba(16, 24, 40, 0.16); }
@media (max-width: 420px) { .pm-preview { padding: 6px; } .pm-card { zoom: 0.82; } }
</style>
