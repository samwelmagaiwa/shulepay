<script setup>
import { ref, computed, onMounted } from 'vue'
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

// One button saves the whole page: the session policy, and for a superadmin the file-link settings too.
const anySaving = computed(() => saving.value || filesSaving.value)
async function saveAll() {
  await save()
  if (auth.isSuperAdmin) await saveFiles()
}

onMounted(() => {
  load()
  if (auth.isSuperAdmin) loadFiles()
})
</script>

<template>
  <div class="container-fluid px-4 py-3">
    <div class="st-page-head mb-3">
      <h4 class="fw-bold mb-1 text-uppercase">{{ t('sessionSettings.title') }}</h4>
      <div class="text-muted small">{{ t('sessionSettings.subtitle') }}</div>
    </div>

    <div class="st-sheet shadow-sm">
      <!-- ── SECTION 1: session timeout ── -->
      <div class="st-bar">{{ t('sessionSettings.section1') }}</div>

      <div class="st-body" style="position:relative;">
        <div v-if="loading" class="st-overlay">
          <div class="spinner-border spinner-border-sm" role="status"></div>
        </div>
        <div class="alert alert-success py-2 small mb-3" v-if="success">✅ {{ success }}</div>
        <div class="alert alert-danger py-2 small mb-3" v-if="error">⚠️ {{ error }}</div>

        <div class="row g-0 st-grid">
          <div class="col-12 col-md-6 st-cell">
            <label class="st-label">{{ t('sessionSettings.idleMinutes') }} <span class="st-req">*</span></label>
            <div class="input-group">
              <input
                v-model.number="idleMinutes"
                type="number"
                class="form-control st-input"
                :class="{ 'is-invalid': fieldErrors.idle_minutes }"
                :min="bounds?.idle_minutes?.min"
                :max="bounds?.idle_minutes?.max"
                :disabled="loading"
              />
              <span class="input-group-text">{{ t('sessionSettings.minutes') }}</span>
            </div>
            <div class="st-hint">
              {{ t('sessionSettings.idleMinutesHint') }}
              <span v-if="bounds">{{ t('sessionSettings.rangeHint', { min: bounds.idle_minutes.min, max: bounds.idle_minutes.max }) }}</span>
            </div>
            <div class="invalid-feedback d-block" v-if="fieldErrors.idle_minutes">{{ fieldErrors.idle_minutes[0] }}</div>
          </div>

          <div class="col-12 col-md-6 st-cell">
            <label class="st-label">{{ t('sessionSettings.warningSeconds') }} <span class="st-req">*</span></label>
            <div class="input-group">
              <input
                v-model.number="warningSeconds"
                type="number"
                class="form-control st-input"
                :class="{ 'is-invalid': fieldErrors.warning_seconds }"
                :min="bounds?.warning_seconds?.min"
                :max="bounds?.warning_seconds?.max"
                :disabled="loading"
              />
              <span class="input-group-text">{{ t('sessionSettings.seconds') }}</span>
            </div>
            <div class="st-hint">
              {{ t('sessionSettings.warningSecondsHint') }}
              <span v-if="bounds">{{ t('sessionSettings.rangeHint', { min: bounds.warning_seconds.min, max: bounds.warning_seconds.max }) }}</span>
            </div>
            <div class="invalid-feedback d-block" v-if="fieldErrors.warning_seconds">{{ fieldErrors.warning_seconds[0] }}</div>
          </div>
        </div>
      </div>

      <!-- ── SECTION 2: private file links (superadmin only) ── -->
      <template v-if="auth.isSuperAdmin">
        <div class="st-bar">{{ t('sessionSettings.section2') }}</div>

        <div class="st-body" style="position:relative;">
          <div v-if="filesLoading" class="st-overlay">
            <div class="spinner-border spinner-border-sm" role="status"></div>
          </div>
          <div class="alert alert-success py-2 small mb-3" v-if="filesSuccess">✅ {{ filesSuccess }}</div>
          <div class="alert alert-danger py-2 small mb-3" v-if="filesError">⚠️ {{ filesError }}</div>

          <div class="row g-0 st-grid">
            <div class="col-12 st-band">{{ t('sessionSettings.filesSubtitle') }}</div>

            <div class="col-12 col-md-6 col-xl-3 st-cell">
              <label class="st-label" for="files-enabled">{{ t('sessionSettings.filesSwitch') }} <span class="st-req">*</span></label>
              <div class="form-check form-switch st-switch">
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
              <div class="st-hint">
                {{ files.enabled ? t('sessionSettings.filesOnHint') : t('sessionSettings.filesOffHint') }}
              </div>
            </div>

            <div class="col-12 col-md-6 col-xl-3 st-cell" v-for="f in fileFields" :key="f.key">
              <label class="st-label">{{ t(f.label) }} <span class="st-req">*</span></label>
              <div class="input-group">
                <input
                  v-model.number="files[f.key]"
                  type="number"
                  class="form-control st-input"
                  :class="{ 'is-invalid': filesErrors[f.key] }"
                  :min="filesBounds?.[f.key]?.min"
                  :max="filesBounds?.[f.key]?.max"
                  :disabled="filesLoading || (f.key === 'link_minutes' && !files.enabled)"
                />
                <span class="input-group-text">{{ t(f.unit) }}</span>
              </div>
              <div class="st-hint">
                {{ t(f.hint) }}
                <span v-if="filesBounds?.[f.key]">{{ t('sessionSettings.rangeHint', { min: filesBounds[f.key].min, max: filesBounds[f.key].max }) }}</span>
              </div>
              <div class="invalid-feedback d-block" v-if="filesErrors[f.key]">{{ filesErrors[f.key][0] }}</div>
            </div>
          </div>
        </div>
      </template>

      <!-- ── One save for the whole page ── -->
      <div class="st-footer">
        <button class="btn st-save w-100" :disabled="anySaving || loading" @click="saveAll">
          <span v-if="anySaving" class="spinner-border spinner-border-sm me-2" role="status"></span>
          {{ t('common.save') }}
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* Sectioned form: navy section bars, a bordered grid of fields, small uppercase labels. */
.st-sheet {
  background: var(--cui-body-bg, #fff);
  border-radius: 10px;
  padding: 24px;
}
.st-bar {
  background: #132a46;
  color: #fff;
  font-weight: 700;
  letter-spacing: .02em;
  text-transform: uppercase;
  padding: 18px 26px;
  border-radius: 6px;
  margin-bottom: 26px;
}
.st-body { margin-bottom: 28px; }
.st-grid {
  border-top: 1px solid var(--cui-border-color, #e3e8ef);
  border-left: 1px solid var(--cui-border-color, #e3e8ef);
}
.st-cell {
  padding: 22px;
  border-right: 1px solid var(--cui-border-color, #e3e8ef);
  border-bottom: 1px solid var(--cui-border-color, #e3e8ef);
}
.st-band {
  background: var(--cui-tertiary-bg, #f0f0f2);
  color: var(--cui-secondary-color, #5b5e6b);
  font-weight: 600;
  padding: 16px 22px;
  border-right: 1px solid var(--cui-border-color, #e3e8ef);
  border-bottom: 1px solid var(--cui-border-color, #e3e8ef);
}
.st-label {
  display: block;
  font-size: .78rem;
  font-weight: 700;
  letter-spacing: .06em;
  text-transform: uppercase;
  color: var(--cui-secondary-color, #5b6b82);
  margin-bottom: 12px;
}
.st-req { color: #e55353; }
.st-input { height: 48px; }
.st-input::placeholder { font-style: italic; }
.st-switch { min-height: 48px; display: flex; align-items: center; gap: .5rem; }
.st-switch .form-check-input { width: 2.6em; height: 1.4em; margin-top: 0; }
.st-hint { font-size: .8rem; color: var(--cui-secondary-color, #6c757d); margin-top: 8px; }
.st-overlay {
  position: absolute; inset: 0; z-index: 10;
  display: flex; align-items: center; justify-content: center;
  background: rgba(255, 255, 255, .6);
}
.st-footer { margin-top: 4px; }
.st-save {
  background: #132a46;
  color: #fff;
  font-weight: 700;
  letter-spacing: .04em;
  text-transform: uppercase;
  padding: 14px;
  border-radius: 8px;
}
.st-save:hover:not(:disabled) { background: #1c3a60; color: #fff; }
.st-save:disabled { background: #132a46; color: #fff; opacity: .7; }
</style>
