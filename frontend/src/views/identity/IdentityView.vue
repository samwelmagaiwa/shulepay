<template>
  <CContainer fluid class="xg-page">
    <div class="d-flex flex-wrap gap-1 border-bottom mb-3 pb-2" role="tablist">
      <button v-for="k in TABS" :key="k" type="button" role="tab" :aria-selected="tab === k" class="xg-tb-btn" :class="{ 'is-active': tab === k }" @click="open(k)">
        {{ t(`identity.tabs.${k}`) }}
      </button>
    </div>

    <DashboardPanel v-if="tab === 'dashboard'" ref="dashboard" :can-manage="canManage" @register="registering = true" @open="personId = $event" @open-status="openStatus" />
    <DirectoryPanel v-else-if="tab === 'directory'" ref="directory" :can-manage="canManage" :can-approve="canApprove" :can-sign="canSign" :initial-status="status"
                    @register="registering = true" @open="personId = $event" @print="print" />
    <TemplatesPanel v-else-if="tab === 'templates' && templates.length" :templates="templates" :can-approve="canApprove" @changed="loadTemplates" />
    <ReportsPanel v-else-if="tab === 'reports'" />
    <AuditPanel v-else-if="tab === 'audit'" />

    <RegisterModal :visible="registering" :templates="templates" @close="registering = false" @saved="registered" />
    <PersonModal :id="personId" :templates="templates" :can-manage="canManage" :version="version" @close="personId = null" @print="print" @changed="refresh" />
    <CardPrint v-if="printing" :cards="printing.cards" :school="printing.school" :templates="templates" @close="printing = null" />
  </CContainer>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import DashboardPanel from '@/components/identity/DashboardPanel.vue'
import DirectoryPanel from '@/components/identity/DirectoryPanel.vue'
import TemplatesPanel from '@/components/identity/TemplatesPanel.vue'
import ReportsPanel from '@/components/identity/ReportsPanel.vue'
import AuditPanel from '@/components/identity/AuditPanel.vue'
import RegisterModal from '@/components/identity/RegisterModal.vue'
import PersonModal from '@/components/identity/PersonModal.vue'
import CardPrint from '@/components/identity/CardPrint.vue'
import identity from '@/services/identity'
import { useAuthStore } from '@/stores/auth'
import { canApproveIdentity, canManageIdentity, canSignIdentity } from '@/utils/identityRoles'
import { useNotify } from '@/composables/useNotify'

const TABS = ['dashboard', 'directory', 'templates', 'reports', 'audit']

const { t } = useI18n()
const auth = useAuthStore()
const notify = useNotify()
const canManage = computed(() => canManageIdentity(auth.role))
const canApprove = computed(() => canApproveIdentity(auth.role))
const canSign = computed(() => canSignIdentity(auth.role))
const route = useRoute()

const tab = ref('dashboard')
const status = ref('')
const templates = ref([])
const registering = ref(false)
const personId = ref(null)
const printing = ref(null)
const version = ref(0)
const dashboard = ref(null)
const directory = ref(null)

function open(key) {
  status.value = ''
  tab.value = key
}
function openStatus(value) {
  status.value = value
  tab.value = 'directory'
}
function refresh() {
  dashboard.value?.load()
  directory.value?.load()
}
function registered(id) {
  registering.value = false
  personId.value = id
  refresh()
}
async function print(ids) {
  try {
    const res = await identity.print(ids)
    if (res.skipped.length) notify.warning(res.skipped[0].reason, { items: res.skipped.slice(0, 10).map((s) => s.name) })
    if (!res.cards.length) return
    personId.value = null
    printing.value = { cards: res.cards, school: res.school }
    version.value++
    refresh()
  } catch (e) {
    notify.fromError(e)
  }
}
async function loadTemplates() {
  try {
    templates.value = await identity.templates()
  } catch (e) {
    notify.fromError(e)
  }
}
onMounted(loadTemplates)
// A notice about cards opens the list they are in.
watch(() => route.query.status, (value) => { if (['pending_approval', 'approved'].includes(value)) openStatus(value) }, { immediate: true })
</script>
