<template>
  <div class="tp-gallery">
    <button v-for="tp in templates" :key="tp.id" type="button" class="tp-tile" :class="{ active: form.id === tp.id }" :aria-pressed="form.id === tp.id" @click="edit(tp)">
      <span class="tp-thumb">
        <span class="tp-mini" :class="`tp-mini--${tp.orientation}`" aria-hidden="true"><IdCardFace :card="sample" :school="school" :template="tp" :orientation="tp.orientation" side="front" /></span>
      </span>
      <span class="tp-name">{{ tp.name }}</span>
      <span v-if="tp.is_default" class="xg-pill xg-pill--green">{{ t('identity.templates.default') }}</span>
    </button>
    <button v-if="canApprove && form.options" type="button" class="tp-tile tp-tile--new" @click="copy">＋ {{ t('identity.templates.new') }}</button>
  </div>

  <CRow v-if="form.options" class="g-2">
    <CCol xl="6">
      <CForm @submit.prevent="save">
        <fieldset :disabled="!canApprove" class="xg-form">
          <label for="tp-name">{{ t('common.name') }}</label>
          <div><CFormInput id="tp-name" v-model="form.name" size="sm" maxlength="60" required /></div>

          <label for="tp-design">{{ t('identity.templates.design') }}</label>
          <div>
            <CFormSelect id="tp-design" v-model="form.design" size="sm">
              <option v-for="d in DESIGNS" :key="d" :value="d">{{ t(`identity.templates.designs.${d}`) }}</option>
            </CFormSelect>
          </div>

          <label for="tp-orientation">{{ t('printing.orientation') }}</label>
          <div>
            <CFormSelect id="tp-orientation" v-model="form.orientation" size="sm">
              <option value="landscape">{{ t('printing.landscape') }}</option>
              <option value="portrait">{{ t('printing.portrait') }}</option>
            </CFormSelect>
          </div>

          <span class="xg-form-label">{{ t('identity.templates.colors') }}</span>
          <div class="d-flex flex-wrap gap-3">
            <label v-if="!['executive', 'modern', 'classic'].includes(form.design)" class="tp-colour">
              <input v-model="form.options.header_color" type="color" class="form-control form-control-color" />
              {{ t('identity.templates.secondColor') }}
            </label>
            <label v-for="c in CATEGORIES" :key="c" class="tp-colour">
              <input v-model="form.options.colors[c]" type="color" class="form-control form-control-color" />
              {{ t(`identity.categories.${c}`) }}
            </label>
          </div>

          <label for="tp-back">{{ t('identity.templates.backText') }}</label>
          <div><CFormTextarea id="tp-back" v-model="form.options.back_text" rows="2" maxlength="400" /></div>

          <label for="tp-title">{{ t('identity.templates.signatory') }}</label>
          <div><CFormInput id="tp-title" v-model="form.options.signatory_title" size="sm" maxlength="60" /></div>

          <template v-if="['academy', 'spectrum', 'emerald', 'sunset'].includes(form.design)">
            <label for="tp-signer">{{ t('identity.templates.signatoryName') }}</label>
            <div><CFormInput id="tp-signer" v-model="form.options.signatory_name" size="sm" maxlength="80" /></div>
          </template>

          <span class="xg-form-label">{{ t('identity.templates.show') }}</span>
          <div class="d-flex flex-wrap gap-3">
            <CFormCheck id="tp-dob" v-model="form.options.show_dob" :label="t('identity.card.dob')" />
            <CFormCheck id="tp-blood" v-model="form.options.show_blood_group" :label="t('identity.card.bloodGroup')" />
            <CFormCheck id="tp-emergency" v-model="form.options.show_emergency" :label="t('identity.card.emergency')" />
            <CFormCheck id="tp-default" v-model="form.is_default" :label="t('identity.templates.default')" />
          </div>
        </fieldset>
        <div v-if="canApprove" class="d-flex gap-2 mt-2">
          <CButton color="primary" size="sm" type="submit" :disabled="busy || !form.name">{{ t('common.save') }}</CButton>
          <CButton v-if="form.id && !form.is_default" color="danger" variant="outline" size="sm" :disabled="busy" @click="remove">{{ t('common.delete') }}</CButton>
        </div>
      </CForm>
    </CCol>

    <CCol xl="6">
      <div class="tp-side">
        <div class="xg-toolbar">
          <span class="fw-semibold small">{{ form.name }}</span>
          <select v-model="sampleCategory" class="form-select form-select-sm w-auto" :aria-label="t('identity.fields.category')">
            <option v-for="c in CATEGORIES" :key="c" :value="c">{{ t(`identity.categories.${c}`) }}</option>
          </select>
        </div>
        <div class="tp-preview">
          <div v-for="side in ['front', 'back']" :key="side" class="tp-card">
            <IdCardFace :card="sample" :school="school" :template="form" :orientation="form.orientation" :side="side" />
          </div>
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

const DESIGNS = ['executive', 'modern', 'classic', 'campus', 'prestige', 'horizon', 'academy', 'spectrum', 'emerald', 'sunset']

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
.tp-gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 8px; margin-bottom: 10px; }
.tp-tile { display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 8px 6px; background: #fff; border: 1px solid #c8d3e0; border-radius: 6px; cursor: pointer; font-size: 12px; }
.tp-tile:hover { background: #e8f0fe; }
.tp-tile.active { border: 2px solid #1565c0; background: #e8f0fe; padding: 7px 5px; }
.tp-tile--new { justify-content: center; border-style: dashed; color: #1565c0; font-weight: 600; min-height: 132px; }
.tp-thumb { display: flex; align-items: center; justify-content: center; height: 100px; }
.tp-mini { display: block; pointer-events: none; text-align: left; box-shadow: 0 1px 5px rgba(16, 24, 40, 0.18); }
.tp-mini--landscape { zoom: 0.42; }
.tp-mini--portrait { zoom: 0.3; }
.tp-name { font-weight: 600; text-align: center; }
.tp-colour { display: flex; flex-direction: column; align-items: center; font-size: 11px; max-width: 78px; text-align: center; line-height: 1.2; gap: 2px; }
.tp-side { position: sticky; top: 8px; }
.tp-preview { display: flex; flex-wrap: wrap; gap: 14px; justify-content: center; padding: 14px; background: var(--cui-tertiary-bg, #f2f4f7); border: 1px solid #c8d3e0; border-radius: 0 0 4px 4px; }
.tp-card { box-shadow: 0 1px 8px rgba(16, 24, 40, 0.16); }
@media (max-width: 420px) { .tp-preview { padding: 6px; } .tp-card { zoom: 0.82; } }
</style>
