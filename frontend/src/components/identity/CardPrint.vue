<template>
  <Teleport to="body">
    <div class="print-root">
      <div class="print-toolbar no-print">
        <div class="fw-semibold">{{ t('identity.print.title', { count: cards.length }) }}</div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <select v-model="templateId" class="form-select form-select-sm w-auto" :aria-label="t('identity.templates.title')">
            <option v-for="tp in templates" :key="tp.id" :value="tp.id">{{ tp.name }}</option>
          </select>
          <div class="btn-group" role="group">
            <button type="button" class="btn btn-sm" :class="orientation === 'portrait' ? 'btn-secondary' : 'btn-outline-secondary'" @click="orientation = 'portrait'">▯ {{ t('printing.portrait') }}</button>
            <button type="button" class="btn btn-sm" :class="orientation === 'landscape' ? 'btn-secondary' : 'btn-outline-secondary'" @click="orientation = 'landscape'">▭ {{ t('printing.landscape') }}</button>
          </div>
          <select v-model="paper" class="form-select form-select-sm w-auto" :aria-label="t('identity.print.paper')">
            <option value="pvc">{{ t('identity.print.pvc') }}</option>
            <option value="a4">{{ t('identity.print.a4') }}</option>
          </select>
          <button type="button" class="btn btn-primary" :disabled="!ready" @click="print">🖨 {{ t('printing.print') }}</button>
          <button type="button" class="btn btn-outline-secondary" @click="$emit('close')">{{ t('printing.close') }}</button>
        </div>
      </div>

      <component :is="'style'">{{ pageRule }}</component>

      <div v-if="template" class="cp-sheet" :class="`cp-${paper}`">
        <template v-for="(card, i) in cards" :key="card.card_id">
          <div v-for="side in ['front', 'back']" :key="side" class="cp-card" :class="{ 'cp-last': i === cards.length - 1 && side === 'back' }">
            <IdCardFace :card="card" :school="school" :template="template" :orientation="orientation" :side="side" :qr="codes[card.card_id]" />
          </div>
        </template>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import QRCode from 'qrcode'
import IdCardFace from './IdCardFace.vue'

const props = defineProps({
  cards: { type: Array, required: true },
  school: { type: Object, required: true },
  templates: { type: Array, required: true },
})
defineEmits(['close'])

const { t } = useI18n()
const first = props.templates.find((tp) => tp.is_default) || props.templates[0]
const templateId = ref(first?.id)
const template = computed(() => props.templates.find((tp) => tp.id === templateId.value))
const orientation = ref(first?.orientation || 'landscape')
const paper = ref('pvc')
const codes = ref({})
const ready = ref(false)

// A card printer takes one card face per page at exactly CR80; office printers get an A4 sheet to cut.
const pageRule = computed(() => {
  const size = paper.value === 'a4' ? 'A4 portrait' : orientation.value === 'portrait' ? '53.98mm 85.6mm' : '85.6mm 53.98mm'
  return `@media print { @page { size: ${size}; margin: ${paper.value === 'a4' ? '10mm' : '0'}; } }`
})

const print = () => window.print()

onMounted(async () => {
  document.body.classList.add('print-open')
  for (const card of props.cards) {
    codes.value[card.card_id] = await QRCode.toDataURL(window.location.origin + card.verify_path, { errorCorrectionLevel: 'M', margin: 1, width: 480 })
  }
  ready.value = true
})
onBeforeUnmount(() => document.body.classList.remove('print-open'))
</script>

<style scoped>
.cp-sheet { display: flex; flex-wrap: wrap; gap: 4mm; justify-content: center; padding: 8mm; }
.cp-card { box-shadow: 0 1px 6px rgba(16, 24, 40, 0.18); }
@media print {
  .cp-sheet { padding: 0; }
  .cp-card { box-shadow: none; break-inside: avoid; }
  .cp-pvc { display: block; }
  .cp-pvc .cp-card { break-after: page; }
  .cp-pvc .cp-card.cp-last { break-after: auto; }
  .cp-a4 .cp-card { outline: 0.2mm dashed #98a2b3; }
}
</style>
