<script setup>
import { ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import { useAuthStore } from '@/stores/auth'

const { t } = useI18n()

const idleMinutes    = ref(30)
const warningSeconds = ref(60)
const bounds         = ref(null)
const loading        = ref(false)
const saving         = ref(false)
const success        = ref('')
const error           = ref('')
const fieldErrors     = ref({})

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/session-settings')
    idleMinutes.value    = data.idle_minutes
    warningSeconds.value = data.warning_seconds
    bounds.value          = data.bounds
  } catch {
    error.value = t('sessionSettings.loadFailed')
  } finally {
    loading.value = false
  }
}

async function save() {
  saving.value = true
  success.value = ''
  error.value = ''
  fieldErrors.value = {}
  try {
    const { data } = await api.put('/session-settings', {
      idle_minutes: idleMinutes.value,
      warning_seconds: warningSeconds.value,
    })
    idleMinutes.value    = data.idle_minutes
    warningSeconds.value = data.warning_seconds
    bounds.value           = data.bounds
    success.value = t('sessionSettings.saved')
    setTimeout(() => { success.value = '' }, 3000)
  } catch (e) {
    fieldErrors.value = e.response?.data?.errors || {}
    const first = Object.values(fieldErrors.value)[0]
    error.value = (Array.isArray(first) ? first[0] : first)
               || e.response?.data?.message
               || t('sessionSettings.saveFailed')
  } finally {
    saving.value = false
  }
}

// ── Private file links (superadmin only) ─────────────────────────────
// Signed links to student photos, supplier bills/documents and asset photos.
// Saved values are used by the server from the next request on.
const auth          = useAuthStore()
const files         = ref({ enabled: true, link_minutes: 60, browser_cache_seconds: 600, requests_per_minute: 300 })
const filesBounds   = ref(null)
const filesLoading  = ref(false)
const filesSaving   = ref(false)
const filesSuccess  = ref('')
const filesError    = ref('')
const filesErrors   = ref({})

function applyFiles(data) {
  files.value = {
    enabled: data.enabled,
    link_minutes: data.link_minutes,
    browser_cache_seconds: data.browser_cache_seconds,
    requests_per_minute: data.requests_per_minute,
  }
  filesBounds.value = data.bounds
}

async function loadFiles() {
  filesLoading.value = true
  filesError.value = ''
  try {
    const { data } = await api.get('/superadmin/private-file-settings')
    applyFiles(data)
  } catch {
    filesError.value = t('sessionSettings.loadFailed')
  } finally {
    filesLoading.value = false
  }
}

async function saveFiles() {
  filesSaving.value = true
  filesSuccess.value = ''
  filesError.value = ''
  filesErrors.value = {}
  try {
    const { data } = await api.put('/superadmin/private-file-settings', files.value)
    applyFiles(data)
    filesSuccess.value = t('sessionSettings.saved')
    setTimeout(() => { filesSuccess.value = '' }, 3000)
  } catch (e) {
    filesErrors.value = e.response?.data?.errors || {}
    const first = Object.values(filesErrors.value)[0]
    filesError.value = (Array.isArray(first) ? first[0] : first)
                    || e.response?.data?.message
                    || t('sessionSettings.saveFailed')
  } finally {
    filesSaving.value = false
  }
}

// Keys written out in full so the i18n checker can see every one of them.
const fileFields = [
  { key: 'link_minutes',          label: 'sessionSettings.files_link_minutes',          hint: 'sessionSettings.files_link_minutesHint',          unit: 'sessionSettings.minutes' },
  { key: 'browser_cache_seconds', label: 'sessionSettings.files_browser_cache_seconds', hint: 'sessionSettings.files_browser_cache_secondsHint', unit: 'sessionSettings.seconds' },
  { key: 'requests_per_minute',   label: 'sessionSettings.files_requests_per_minute',   hint: 'sessionSettings.files_requests_per_minuteHint',   unit: 'sessionSettings.perMinute' },
]

onMounted(() => {
  load()
  if (auth.isSuperAdmin) loadFiles()
})
</script>

<template>
  <div class="container-fluid px-4 py-3">
    <!-- Session timeout and private file links side by side; stacked on narrow screens -->
    <div class="row g-4">
    <div class="col-12 col-xl-6 d-flex flex-column">
    <div class="mb-3 settings-head">
      <h5 class="fw-bold mb-1">{{ t('sessionSettings.title') }}</h5>
      <div class="text-muted small">{{ t('sessionSettings.subtitle') }}</div>
    </div>

    <div class="card border-0 shadow-sm flex-grow-1">
      <div class="card-body p-4" style="position:relative;">
        <div class="alert alert-success py-2 small mb-3" v-if="success">✅ {{ success }}</div>
        <div class="alert alert-danger py-2 small mb-3" v-if="error">⚠️ {{ error }}</div>
        <div
          v-if="loading"
          class="d-flex align-items-center justify-content-center"
          style="position:absolute;inset:0;background:rgba(255,255,255,.75);z-index:10;border-radius:inherit;"
        >
          <div class="text-center text-muted">
            <div class="spinner-border spinner-border-sm mb-1" role="status"></div>
            <div class="small">{{ t('common.loading') }}</div>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-12">
            <label class="form-label fw-semibold mb-1">{{ t('sessionSettings.idleMinutes') }}</label>
            <div class="input-group" style="max-width:220px;">
              <input
                v-model.number="idleMinutes"
                type="number"
                class="form-control"
                :class="{ 'is-invalid': fieldErrors.idle_minutes }"
                :min="bounds?.idle_minutes?.min"
                :max="bounds?.idle_minutes?.max"
                :disabled="loading"
              />
              <span class="input-group-text">{{ t('sessionSettings.minutes') }}</span>
            </div>
            <div class="form-text">
              {{ t('sessionSettings.idleMinutesHint') }}
              <span v-if="bounds">{{ t('sessionSettings.rangeHint', { min: bounds.idle_minutes.min, max: bounds.idle_minutes.max }) }}</span>
            </div>
            <div class="invalid-feedback d-block" v-if="fieldErrors.idle_minutes">{{ fieldErrors.idle_minutes[0] }}</div>
          </div>

          <div class="col-12">
            <label class="form-label fw-semibold mb-1">{{ t('sessionSettings.warningSeconds') }}</label>
            <div class="input-group" style="max-width:220px;">
              <input
                v-model.number="warningSeconds"
                type="number"
                class="form-control"
                :class="{ 'is-invalid': fieldErrors.warning_seconds }"
                :min="bounds?.warning_seconds?.min"
                :max="bounds?.warning_seconds?.max"
                :disabled="loading"
              />
              <span class="input-group-text">{{ t('sessionSettings.seconds') }}</span>
            </div>
            <div class="form-text">
              {{ t('sessionSettings.warningSecondsHint') }}
              <span v-if="bounds">{{ t('sessionSettings.rangeHint', { min: bounds.warning_seconds.min, max: bounds.warning_seconds.max }) }}</span>
            </div>
            <div class="invalid-feedback d-block" v-if="fieldErrors.warning_seconds">{{ fieldErrors.warning_seconds[0] }}</div>
          </div>
        </div>

        <div class="mt-4">
          <button class="btn btn-primary" :disabled="saving || loading" @click="save">
            <span v-if="saving" class="spinner-border spinner-border-sm me-1" role="status"></span>
            {{ t('common.save') }}
          </button>
        </div>
      </div>
    </div>

    </div>

    <!-- Private file links: superadmin only -->
    <div v-if="auth.isSuperAdmin" class="col-12 col-xl-6 d-flex flex-column">
      <div class="mb-3 settings-head">
        <h5 class="fw-bold mb-1">{{ t('sessionSettings.filesTitle') }}</h5>
        <div class="text-muted small">{{ t('sessionSettings.filesSubtitle') }}</div>
      </div>

      <div class="card border-0 shadow-sm flex-grow-1">
        <div class="card-body p-4" style="position:relative;">
          <div class="alert alert-success py-2 small mb-3" v-if="filesSuccess">✅ {{ filesSuccess }}</div>
          <div class="alert alert-danger py-2 small mb-3" v-if="filesError">⚠️ {{ filesError }}</div>
          <div
            v-if="filesLoading"
            class="d-flex align-items-center justify-content-center"
            style="position:absolute;inset:0;background:rgba(255,255,255,.75);z-index:10;border-radius:inherit;"
          >
            <div class="text-center text-muted">
              <div class="spinner-border spinner-border-sm mb-1" role="status"></div>
              <div class="small">{{ t('common.loading') }}</div>
            </div>
          </div>

          <div class="form-check form-switch mb-1">
            <input
              id="files-enabled"
              v-model="files.enabled"
              class="form-check-input"
              type="checkbox"
              role="switch"
              :disabled="filesLoading"
            />
            <label class="form-check-label fw-semibold" for="files-enabled">
              {{ files.enabled ? t('sessionSettings.filesOn') : t('sessionSettings.filesOff') }}
            </label>
          </div>
          <div class="form-text mb-3">
            {{ files.enabled ? t('sessionSettings.filesOnHint') : t('sessionSettings.filesOffHint') }}
          </div>

          <div class="row g-3">
            <div class="col-12" v-for="f in fileFields" :key="f.key">
              <label class="form-label fw-semibold mb-1">{{ t(f.label) }}</label>
              <div class="input-group" style="max-width:240px;">
                <input
                  v-model.number="files[f.key]"
                  type="number"
                  class="form-control"
                  :class="{ 'is-invalid': filesErrors[f.key] }"
                  :min="filesBounds?.[f.key]?.min"
                  :max="filesBounds?.[f.key]?.max"
                  :disabled="filesLoading || (f.key === 'link_minutes' && !files.enabled)"
                />
                <span class="input-group-text">{{ t(f.unit) }}</span>
              </div>
              <div class="form-text">
                {{ t(f.hint) }}
                <span v-if="filesBounds?.[f.key]">{{ t('sessionSettings.rangeHint', { min: filesBounds[f.key].min, max: filesBounds[f.key].max }) }}</span>
              </div>
              <div class="invalid-feedback d-block" v-if="filesErrors[f.key]">{{ filesErrors[f.key][0] }}</div>
            </div>
          </div>

          <div class="mt-4">
            <button class="btn btn-primary" :disabled="filesSaving || filesLoading" @click="saveFiles">
              <span v-if="filesSaving" class="spinner-border spinner-border-sm me-1" role="status"></span>
              {{ t('common.save') }}
            </button>
          </div>
        </div>
      </div>
    </div>
    </div>
  </div>
</template>

<style scoped>
/* Titles above the two cards keep the same height side by side, so the cards line up. */
@media (min-width: 1200px) {
  .settings-head { min-height: 4.5rem; }
}
</style>
