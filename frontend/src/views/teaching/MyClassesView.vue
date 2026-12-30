<script setup>
/** "My classes": a teacher's own classes and subjects, and how their pupils are doing in them. */
import { ref, computed, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import api from '@/services/api'
import XStats from '@/components/XStats.vue'
import XBar from '@/components/XBar.vue'
import XGrid from '@/components/XGrid.vue'

const { t } = useI18n()
const router = useRouter()

const assignments = ref([])
const totals = ref({ classes: 0, subjects: 0, students: 0 })
const roster = ref(null)
const picked = ref('')
const search = ref('')
const loading = ref(true)
const error = ref('')

const keyOf = a => `${a.school_class_id}-${a.subject_id}`
const failed = e => { error.value = e?.response?.data?.message || t('teaching.loadFailed') }

async function loadRoster() {
  const current = picked.value
  const a = assignments.value.find(x => keyOf(x) === current)
  roster.value = null
  if (!a) return
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/my-teaching/students', { params: { school_class_id: a.school_class_id, subject_id: a.subject_id } })
    // A slower answer for a class that is no longer selected is dropped.
    if (picked.value === current) roster.value = data.data
  } catch (e) {
    if (picked.value === current) failed(e)
  } finally {
    if (picked.value === current) loading.value = false
  }
}

onMounted(async () => {
  try {
    const { data } = await api.get('/my-teaching')
    assignments.value = data.data.assignments
    totals.value = data.data.totals
    if (assignments.value.length) picked.value = keyOf(assignments.value[0])
    else loading.value = false
  } catch (e) {
    failed(e)
    loading.value = false
  }
})

watch(picked, loadRoster)

// ── Grid ─────────────────────────────────────────────────────────────────────
const page = ref(1)
const perPage = ref('50')
const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  const list = roster.value?.students ?? []
  return q ? list.filter(s => `${s.full_name} ${s.admission_number ?? ''}`.toLowerCase().includes(q)) : list
})
const lastPage = computed(() => Math.max(1, Math.ceil(filtered.value.length / Number(perPage.value))))
const currentPage = computed(() => Math.min(page.value, lastPage.value))
const pageRows = computed(() => {
  const size = Number(perPage.value)
  const from = (currentPage.value - 1) * size
  return filtered.value.slice(from, from + size).map((s, i) => ({ ...s, no: from + i + 1 }))
})
const meta = computed(() => ({ total: filtered.value.length, last_page: lastPage.value, per_page: Number(perPage.value), current_page: currentPage.value }))
watch([search, perPage, picked], () => { page.value = 1 })

const genderLabel = g => (g === 'male' ? t('students.male') : g === 'female' ? t('students.female') : '—')

const columns = computed(() => [
  { key: 'no', label: '#', w: '56px', align: 'center' },
  { key: 'full_name', label: t('exams.marks.student'), w: 'minmax(170px, 2fr)' },
  { key: 'admission_number', label: t('exams.marks.admission'), w: 'minmax(110px, 1fr)' },
  { key: 'gender', label: t('teaching.gender'), w: 'minmax(80px, .7fr)', value: r => genderLabel(r.gender) },
  ...(roster.value?.exams ?? []).map(exam => ({ key: `exam-${exam.id}`, label: exam.name, w: 'minmax(180px, 1fr)', align: 'center', value: r => markText(r.marks[exam.id]) })),
  { key: 'average', label: `${t('exams.results.average')} %`, w: 'minmax(100px, .8fr)', align: 'center' },
  { key: 'grade', label: t('exams.marks.grade'), w: '80px', align: 'center' },
])
const minWidth = computed(() => 700 + (roster.value?.exams.length ?? 0) * 180)

function markText(mark) {
  if (!mark) return '—'
  if (mark.absent) return t('exams.results.absentShort')
  if (mark.marks === null) return '—'
  return mark.grade ? `${mark.marks} · ${mark.grade}` : String(mark.marks)
}

const cards = computed(() => [
  { label: t('teaching.classes'), value: totals.value.classes, tone: 'blue' },
  { label: t('teaching.subjects'), value: totals.value.subjects, tone: 'amber' },
  { label: t('teaching.pupils'), value: totals.value.students, tone: 'gray' },
  { label: t('teaching.average'), value: roster.value?.average == null ? '—' : `${roster.value.average}%`, tone: 'green' },
])

// The newest exam still open is the one marks can go into.
const openExam = computed(() => [...(roster.value?.exams ?? [])].reverse().find(e => e.status === 'open'))
function enterMarks() {
  router.push({ path: `/mitihani/${openExam.value.id}/alama`, query: { class: roster.value.class.id, subject: roster.value.subject.id } })
}
</script>

<template>
  <CContainer fluid class="xg-page">
    <XStats :cards="cards" />

    <XBar v-model:per-page="perPage" :meta="meta" @page="p => page = p">
      <template #toolbar>
        <CFormSelect v-if="assignments.length" v-model="picked" size="sm" class="mc-pick" :aria-label="t('teaching.classSubject')">
          <option v-for="a in assignments" :key="keyOf(a)" :value="keyOf(a)">{{ a.class }} · {{ a.subject }} ({{ a.students }})</option>
        </CFormSelect>
        <CButton v-if="openExam" color="success" size="sm" class="text-nowrap" @click="enterMarks">✏️ {{ t('exams.list.enterMarks') }}</CButton>
      </template>
      <template #search>
        <CFormInput v-model="search" size="sm" :placeholder="t('teaching.search')" />
      </template>
    </XBar>

    <CAlert v-if="error" color="danger" class="xg-alert" dismissible @close="error = ''">{{ error }}</CAlert>

    <XGrid
      :columns="columns" :rows="pageRows" row-key="student_id" :loading="loading" :min-width="minWidth"
      :empty="assignments.length ? t('teaching.noPupils') : t('teaching.noClasses')"
    >
      <template #cell-full_name="{ row }"><span class="xg-name">{{ row.full_name }}</span></template>
    </XGrid>
  </CContainer>
</template>

<style scoped>
.xg-page :deep(.mc-pick) { width: 260px; max-width: 100%; }
</style>
