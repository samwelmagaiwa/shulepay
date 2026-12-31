<template>
  <CModal :visible="visible" @close="$emit('close')">
    <CModalHeader><CModalTitle>{{ t('identity.signature.title') }}</CModalTitle></CModalHeader>
    <CModalBody>
      <div v-if="current" class="text-center border rounded bg-white p-3 mb-3">
        <img :src="current" :alt="t('identity.signature.title')" class="sm-preview" />
      </div>
      <label class="form-label" for="signature-file">{{ t('identity.signature.upload') }}</label>
      <input id="signature-file" type="file" class="form-control" accept="image/jpeg,image/png,image/webp" :disabled="busy" @change="choose" />
      <div v-if="error" class="text-danger small mt-2">{{ error }}</div>
    </CModalBody>
    <CModalFooter>
      <CSpinner v-if="busy" size="sm" />
      <CButton v-if="current" color="danger" variant="outline" :disabled="busy" @click="remove">{{ t('common.delete') }}</CButton>
      <CButton color="secondary" variant="outline" @click="$emit('close')">{{ t('printing.close') }}</CButton>
    </CModalFooter>
  </CModal>
</template>

<script setup>
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import identity from '@/services/identity'
import { useNotify } from '@/composables/useNotify'
import { photoProblem, preparePhoto } from '@/utils/photo'

const props = defineProps({ visible: Boolean })
defineEmits(['close'])

const { t } = useI18n()
const notify = useNotify()
const current = ref('')
const error = ref('')
const busy = ref(false)

async function send(request) {
  busy.value = true
  try {
    current.value = (await request()).signature || ''
  } catch (e) {
    error.value = e.response?.data?.errors?.signature?.[0] || ''
    if (!error.value) notify.fromError(e)
  } finally {
    busy.value = false
  }
}

async function choose(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return
  error.value = photoProblem(file, t)
  if (error.value) return
  const prepared = await preparePhoto(file)
  if (!prepared) {
    error.value = t('photoUpload.wrongType')
    return
  }
  await send(() => identity.saveSignature(prepared))
}

const remove = () => send(() => identity.deleteSignature())

watch(() => props.visible, (open) => {
  if (!open) return
  error.value = ''
  send(() => identity.signature())
})
</script>

<style scoped>
.sm-preview { max-width: 100%; max-height: 120px; }
</style>
