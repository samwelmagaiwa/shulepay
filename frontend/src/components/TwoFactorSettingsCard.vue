<template>
  <CCard class="border-0 shadow-sm">
    <CCardBody class="p-4">
      <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
        <div>
          <h6 class="fw-bold mb-1">{{ t('twofa.settingsTitle') }}</h6>
          <div class="small text-body-secondary">{{ t('twofa.settingsHint') }}</div>
        </div>
        <CBadge v-if="loaded" :color="enabled ? 'success' : 'secondary'" class="flex-shrink-0">
          {{ enabled ? t('twofa.statusOn') : t('twofa.statusOff') }}
        </CBadge>
      </div>

      <CAlert v-if="error" color="danger" class="py-2 small mt-3" dismissible @close="error = ''">{{ error }}</CAlert>
      <CAlert v-if="success" color="success" class="py-2 small mt-3" dismissible @close="success = ''">{{ success }}</CAlert>

      <div v-if="!loaded" class="text-center py-2"><CSpinner size="sm" /></div>

      <!-- Off: turning on sends a code to the phone; 2FA only switches on once that code is entered. -->
      <template v-else-if="!enabled">
        <div v-if="!phone" class="small text-warning-emphasis mt-3">{{ t('twofa.needPhone') }}</div>

        <template v-if="mode === 'verify'">
          <div v-if="info" class="small text-body-secondary mt-3 mb-2">{{ info }}</div>
          <CFormLabel class="fw-semibold small" for="twofa-enable-code">{{ t('twofa.codeLabel') }}</CFormLabel>
          <CFormInput
            id="twofa-enable-code"
            :model-value="code"
            size="sm"
            inputmode="numeric"
            autocomplete="one-time-code"
            :placeholder="t('twofa.codePlaceholder')"
            @update:model-value="onCode"
          />
          <div class="d-flex flex-wrap gap-2 mt-3">
            <CButton color="success" size="sm" :disabled="busy || !codeValid" @click="verifyEnable">
              <CSpinner v-if="busy" size="sm" class="me-1" />
              {{ t('twofa.confirmEnable') }}
            </CButton>
            <CButton color="secondary" variant="outline" size="sm" :disabled="busy || resendIn > 0" @click="startEnable">
              {{ resendIn > 0 ? t('twofa.resendIn', { s: resendIn }) : t('twofa.resend') }}
            </CButton>
            <CButton color="link" size="sm" :disabled="busy" @click="reset">{{ t('common.cancel') }}</CButton>
          </div>
        </template>

        <CButton v-else color="success" size="sm" class="mt-3" :disabled="busy" @click="startEnable">
          <CSpinner v-if="busy" size="sm" class="me-1" />
          {{ t('twofa.turnOn') }}
        </CButton>
      </template>

      <!-- On: turning off needs the current password, so a stolen session cannot strip the second factor. -->
      <template v-else>
        <template v-if="mode === 'disable'">
          <CFormLabel class="fw-semibold small mt-3" for="twofa-disable-password">{{ t('changePassword.current') }}</CFormLabel>
          <CFormInput
            id="twofa-disable-password"
            v-model="currentPassword"
            type="password"
            size="sm"
            autocomplete="current-password"
            :placeholder="t('changePassword.currentPlaceholder')"
          />
          <div v-if="fieldError" class="text-danger small mt-1">{{ fieldError }}</div>
          <div class="d-flex flex-wrap gap-2 mt-3">
            <CButton color="danger" size="sm" :disabled="busy || !currentPassword" @click="disable">
              <CSpinner v-if="busy" size="sm" class="me-1" />
              {{ t('twofa.confirmDisable') }}
            </CButton>
            <CButton color="link" size="sm" :disabled="busy" @click="reset">{{ t('common.cancel') }}</CButton>
          </div>
        </template>

        <CButton v-else color="danger" variant="outline" size="sm" class="mt-3" @click="mode = 'disable'">
          {{ t('twofa.turnOff') }}
        </CButton>
      </template>
    </CCardBody>
  </CCard>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'

const { t } = useI18n()

const RESEND_SECONDS = 60

const loaded          = ref(false)
const enabled         = ref(false)
const phone           = ref(null)
const mode            = ref('idle')   // 'idle' | 'verify' (turning on) | 'disable' (turning off)
const code            = ref('')
const currentPassword = ref('')
const busy            = ref(false)
const error           = ref('')
const success         = ref('')
const info            = ref('')
const fieldError      = ref('')
const resendIn        = ref(0)
let resendTimer       = null

const codeValid = computed(() => /^\d{6}$/.test(code.value))

function messageOf(e, fallback) {
  const data = e?.response?.data
  const first = data?.errors && Object.values(data.errors)[0]?.[0]
  return first || data?.message || fallback
}

function startResendTimer() {
  clearInterval(resendTimer)
  resendIn.value = RESEND_SECONDS
  resendTimer = setInterval(() => {
    resendIn.value = Math.max(0, resendIn.value - 1)
    if (resendIn.value === 0) clearInterval(resendTimer)
  }, 1000)
}

function reset() {
  mode.value            = 'idle'
  code.value            = ''
  currentPassword.value = ''
  info.value            = ''
  fieldError.value      = ''
  error.value           = ''
}

function onCode(value) {
  code.value = String(value ?? '').replace(/\D/g, '').slice(0, 6)
}

async function load() {
  try {
    const { data } = await api.get('/settings/profile')
    enabled.value = !!data['2fa_enabled']
    phone.value   = data.phone || null
  } catch (e) {
    error.value = messageOf(e, t('twofa.loadFailed'))
  } finally {
    loaded.value = true
  }
}

// Asks the server to send a code. The server refuses (422) with its own message when SMS is
// switched off or there is no phone, and 2FA stays off.
async function startEnable() {
  busy.value    = true
  error.value   = ''
  success.value = ''
  try {
    const { data } = await api.post('/settings/toggle-2fa')
    if (data?.requires_verification) {
      mode.value = 'verify'
      code.value = ''
      info.value = data.message || t('twofa.codeSent')
      startResendTimer()
    } else {
      enabled.value = !!data?.enabled
    }
  } catch (e) {
    error.value = messageOf(e, t('twofa.sendFailed'))
  } finally {
    busy.value = false
  }
}

async function verifyEnable() {
  if (!codeValid.value) return
  busy.value  = true
  error.value = ''
  try {
    const { data } = await api.post('/settings/verify-2fa-enable', { code: code.value })
    enabled.value = !!data?.enabled
    reset()
    clearInterval(resendTimer)
    resendIn.value = 0
    success.value  = data?.message || t('twofa.enabled')
  } catch (e) {
    error.value = e?.response?.status === 429 ? t('twofa.tooMany') : messageOf(e, t('twofa.codeWrong'))
    code.value  = ''
  } finally {
    busy.value = false
  }
}

async function disable() {
  busy.value       = true
  error.value      = ''
  fieldError.value = ''
  success.value    = ''
  try {
    const { data } = await api.post('/settings/toggle-2fa', { current_password: currentPassword.value })
    enabled.value = !!data?.enabled
    reset()
    success.value = data?.message || t('twofa.disabled')
  } catch (e) {
    const pwError = e?.response?.data?.errors?.current_password?.[0]
    if (pwError) fieldError.value = pwError
    else error.value = messageOf(e, t('common.saveError'))
  } finally {
    busy.value = false
  }
}

onMounted(load)
onBeforeUnmount(() => clearInterval(resendTimer))
</script>
