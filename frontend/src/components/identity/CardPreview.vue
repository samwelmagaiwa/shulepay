<template>
  <div>
    <div class="d-flex flex-wrap gap-2 mb-2">
      <select v-model="templateId" class="form-select form-select-sm w-auto" :aria-label="t('identity.templates.title')">
        <option v-for="tp in templates" :key="tp.id" :value="tp.id">{{ tp.name }}</option>
      </select>
      <div class="btn-group" role="group">
        <button type="button" class="btn btn-sm" :class="orientation === 'portrait' ? 'btn-secondary' : 'btn-outline-secondary'" @click="orientation = 'portrait'">▯ {{ t('printing.portrait') }}</button>
        <button type="button" class="btn btn-sm" :class="orientation === 'landscape' ? 'btn-secondary' : 'btn-outline-secondary'" @click="orientation = 'landscape'">▭ {{ t('printing.landscape') }}</button>
      </div>
    </div>
    <div v-if="template" class="cpv">
      <div v-for="side in ['front', 'back']" :key="side" class="cpv-card">
        <IdCardFace :card="card" :school="school" :template="template" :orientation="orientation" :side="side" />
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import IdCardFace from './IdCardFace.vue'

// Both faces of one card with a choice of template and layout. It only shows; the choice is not saved.
const props = defineProps({
  card: { type: Object, required: true },
  school: { type: Object, required: true },
  templates: { type: Array, required: true },
})

const { t } = useI18n()
const templateId = ref(null)
const orientation = ref('landscape')
const template = computed(() => props.templates.find((tp) => tp.id === templateId.value))

watch(() => props.templates, (list) => {
  if (!template.value) templateId.value = (list.find((tp) => tp.is_default) || list[0])?.id ?? null
}, { immediate: true })
watch(templateId, () => { orientation.value = template.value?.orientation || 'landscape' }, { immediate: true })
</script>

<style scoped>
.cpv { display: flex; flex-wrap: wrap; gap: 14px; justify-content: center; padding: 14px; background: var(--cui-tertiary-bg, #f2f4f7); border: 1px solid #c8d3e0; border-radius: 4px; }
.cpv-card { zoom: 1.12; box-shadow: 0 1px 8px rgba(16, 24, 40, 0.16); }
@media (max-width: 420px) { .cpv { padding: 6px; } .cpv-card { zoom: 0.82; } }
</style>
