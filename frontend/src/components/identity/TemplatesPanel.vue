<template>
  <CRow class="g-3">
    <CCol lg="3">
      <div class="list-group mb-2">
        <button v-for="tp in templates" :key="tp.id" type="button" class="list-group-item list-group-item-action" :class="{ active: form.id === tp.id }" @click="edit(tp)">
          {{ tp.name }} <span v-if="tp.is_default" class="xg-pill xg-pill--green">{{ t('identity.templates.default') }}</span>
        </button>
      </div>
      <CButton v-if="canApprove" color="secondary" variant="outline" size="sm" @click="copy">＋ {{ t('identity.templates.new') }}</CButton>
    </CCol>

    <CCol v-if="form.options" lg="4">
      <CForm @submit.prevent="save">
        <fieldset :disabled="!canApprove">
          <CFormInput v-model="form.name" class="mb-2" :label="t('identity.fields.name')" maxlength="60" required />
          <CRow class="g-2 mb-2">
            <CCol>
              <CFormSelect v-model="form.design" :label="t('identity.templates.design')">
                <option v-for="d in ['executive', 'modern', 'classic', 'campus', 'prestige', 'horizon', 'academy', 'spectrum', 'emerald', 'sunset']" :key="d" :value="d">{{ t(`identity.templates.designs.${d}`) }}</option>
              </CFormSelect>
            </CCol>
            <CCol>
              <CFormSelect v-model="form.orientation" :label="t('printing.orientation')">
                <option value="landscape">{{ t('printing.landscape') }}</option>
                <option value="portrait">{{ t('printing.portrait') }}</option>
              </CFormSelect>
            </CCol>
          </CRow>
          <div class="d-flex flex-wrap gap-3 mb-2">
            <label v-if="!['executive', 'modern', 'classic'].includes(form.design)" class="small text-center">
              <input v-model="form.options.header_color" type="color" class="form-control form-control-color mx-auto" />
              {{ t('identity.templates.secondColor') }}
            </label>
            <label v-for="c in CATEGORIES" :key="c" class="small text-center">
              <input v-model="form.options.colors[c]" type="color" class="form-control form-control-color mx-auto" />
              {{ t(`identity.categories.${c}`) }}
            </label>
          </div>
          <CFormTextarea v-model="form.options.back_text" class="mb-2" rows="3" maxlength="400" :label="t('identity.templates.backText')" />
          <CFormInput v-model="form.options.signatory_title" class="mb-2" maxlength="60" :label="t('identity.templates.signatory')" />
          <CFormInput v-if="['academy', 'spectrum', 'emerald', 'sunset'].includes(form.design)" v-model="form.options.signatory_name" class="mb-2" maxlength="80" :label="t('identity.templates.signatoryName')" />
          <CFormCheck id="tp-dob" v-model="form.options.show_dob" :label="t('identity.card.dob')" />
          <CFormCheck id="tp-blood" v-model="form.options.show_blood_group" :label="t('identity.card.bloodGroup')" />
          <CFormCheck id="tp-emergency" v-model="form.options.show_emergency" :label="t('identity.card.emergency')" />
          <CFormCheck id="tp-default" v-model="form.is_default" class="mb-3" :label="t('identity.templates.default')" />
        </fieldset>
        <div v-if="canApprove" class="d-flex gap-2">
          <CButton color="primary" size="sm" type="submit" :disabled="busy || !form.name">{{ t('common.save') }}</CButton>
          <CButton v-if="form.id && !form.is_default" color="danger" variant="outline" size="sm" :disabled="busy" @click="remove">{{ t('common.delete') }}</CButton>
        </div>
      </CForm>
    </CCol>

    <CCol v-if="form.options" lg="5">
      <select v-model="sampleCategory" class="form-select form-select-sm w-auto mb-2" :aria-label="t('identity.fields.category')">
        <option v-for="c in CATEGORIES" :key="c" :value="c">{{ t(`identity.categories.${c}`) }}</option>
      </select>
      <div class="tp-preview">
        <div v-for="side in ['front', 'back']" :key="side" class="tp-card">
          <IdCardFace :card="sample" :school="school" :template="form" :orientation="form.orientation" :side="side" />
        </div>
      </div>
    </CCol>
  </CRow>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import IdCardFace from './IdCardFace.vue'
import identity from '@/services/identity'
import { CATEGORIES } from '@/utils/identityRoles'
import { useBrandingStore } from '@/stores/branding'
import { useNotify } from '@/composables/useNotify'

const props = defineProps({ templates: { type: Array, required: true }, canApprove: Boolean })
const emit = defineEmits(['changed'])
const { t } = useI18n()
const notify = useNotify()
const branding = useBrandingStore()

const form = reactive({})
const busy = ref(false)
const sampleCategory = ref('student')
const school = computed(() => ({ name: branding.appName, logo: branding.logoUrl, address_lines: [t('identity.templates.address')], phones: [], motto: t('identity.templates.motto') }))
// Placeholder wording so the design can be judged; it is never stored or printed.
const sample = computed(() => ({
  category: sampleCategory.value,
  full_name: t('identity.fields.name'),
  number: '000000',
  unit: t('identity.fields.unit'),
  academic_year: String(new Date().getFullYear()),
  serial_number: 'XXXX-00-XXXXXXX',
  valid_until: `${new Date().getFullYear() + 1}-12-31`,
  blood_group: 'O+',
  house: t('identity.card.house'),
  date_of_birth: '2015-01-01',
  emergency_phone: '0700 000 000',
}))

function edit(tp) {
  Object.keys(form).forEach((k) => delete form[k])
  Object.assign(form, JSON.parse(JSON.stringify(tp)))
}
function copy() {
  delete form.id
  form.name = `${form.name} (2)`.slice(0, 60)
  form.is_default = false
}
async function save() {
  busy.value = true
  try {
    const saved = await identity.saveTemplate(form)
    edit(saved)
    emit('changed')
    notify.success(t('identity.saved'))
  } catch (e) {
    notify.fromError(e)
  } finally {
    busy.value = false
  }
}
async function remove() {
  if (!(await notify.confirm({ title: t('common.delete'), message: form.name, danger: true }))) return
  busy.value = true
  try {
    await identity.deleteTemplate(form.id)
    edit(props.templates.find((tp) => tp.is_default))
    emit('changed')
  } catch (e) {
    notify.fromError(e)
  } finally {
    busy.value = false
  }
}
onMounted(() => { if (props.templates.length) edit(props.templates[0]) })
</script>

<style scoped>
.tp-preview { display: flex; flex-wrap: wrap; gap: 16px; justify-content: center; padding: 16px; background: var(--cui-tertiary-bg, #f2f4f7); border: 1px solid var(--cui-border-color, #d8dbe0); border-radius: 6px; }
.tp-card { box-shadow: 0 1px 8px rgba(16, 24, 40, 0.16); }
@media (max-width: 420px) { .tp-preview { padding: 6px; } .tp-card { zoom: 0.82; } }
</style>
