<template>
  <!-- One side of a CR80 card (85.60 x 53.98 mm), drawn in millimetres so the preview is the print. -->
  <div class="idc" :class="[`idc--${orientation}`, `idc--${design}`, `idc--${side}`]" :style="{ '--accent': accent, '--head': headColor }">
    <!-- Campus: big school name over its address, crest in the middle, the holder's name across the foot. -->
    <template v-if="side === 'front' && design === 'campus'">
      <header class="cmp-head">
        <div class="cmp-school" :class="{ 'is-long': (school.name || '').length > 22 }">{{ school.name }}</div>
        <div class="cmp-rule" />
        <div class="cmp-address">{{ (school.address_lines || []).join(', ') || school.motto || (school.phones || [])[0] }}</div>
      </header>
      <div class="cmp-body">
        <div class="cmp-left">
          <div class="cmp-unit">{{ card.unit || card.designation }}</div>
          <div class="cmp-role">{{ card.category === 'student' ? t('identity.categories.student') : card.designation }}</div>
          <figure v-if="barcode" class="cmp-barcode">
            <svg :viewBox="`0 0 ${barcode.width} 10`" preserveAspectRatio="none" role="img" :aria-label="barcodeText(card)">
              <rect v-for="bar in barcode.bars" :key="bar.x" :x="bar.x" y="0" :width="bar.width" height="10" />
            </svg>
            <figcaption>*{{ barcodeText(card) }}*</figcaption>
          </figure>
          <div v-else class="cmp-number">{{ card.number }}</div>
        </div>
        <div class="cmp-crest">
          <img v-if="school.logo" :src="school.logo" alt="" />
          <span v-else>{{ (school.name || '').split(' ').filter(Boolean).slice(0, 3).map((w) => w[0]).join('') }}</span>
        </div>
        <div class="cmp-right">
          <div class="cmp-year">{{ card.academic_year || date(card.valid_until).slice(-4) }}</div>
          <div class="cmp-photo">
            <img v-if="card.photo" :src="card.photo" alt="" />
            <span v-else>{{ initials }}</span>
          </div>
          <div v-if="options.show_dob && card.date_of_birth" class="cmp-dob">{{ t('identity.card.dobShort') }} {{ date(card.date_of_birth) }}</div>
        </div>
      </div>
      <footer class="cmp-name" :class="{ 'is-long': (card.full_name || '').length > 22 }">{{ card.full_name }}</footer>
    </template>

    <PrestigeFront v-else-if="side === 'front' && design === 'prestige'" :card="card" :school="school" :orientation="orientation" :qr="qr" :second="headColor" />

    <HorizonFront v-else-if="side === 'front' && design === 'horizon'" :card="card" :school="school" :orientation="orientation" :qr="qr" :second="headColor" />

    <AcademyFront v-else-if="side === 'front' && design === 'academy'" :card="card" :school="school" :options="options" :orientation="orientation" :qr="qr" :second="headColor" />

    <MetroFront v-else-if="side === 'front' && METRO_LOOKS[design]" :card="card" :school="school" :options="options" :design="design" :orientation="orientation" :qr="qr" :second="headColor" />

    <template v-else-if="side === 'front'">
      <header class="idc-head">
        <img v-if="school.logo" :src="school.logo" alt="" class="idc-logo" />
        <div class="idc-school">
          <div class="idc-school-name" :class="{ 'is-long': (school.name || '').length > 30 }">{{ school.name }}</div>
          <div v-if="school.motto" class="idc-motto">{{ school.motto }}</div>
        </div>
      </header>
      <div class="idc-ribbon">{{ t(`identity.card.title_${card.category === 'student' ? 'student' : 'staff'}`) }}</div>

      <div class="idc-body">
        <div class="idc-photo">
          <img v-if="card.photo" :src="card.photo" alt="" />
          <span v-else>{{ initials }}</span>
        </div>
        <div class="idc-info">
          <div class="idc-name" :class="{ 'is-long': (card.full_name || '').length > 22 }">{{ card.full_name }}</div>
          <div class="idc-role">{{ card.category === 'student' ? t('identity.categories.student') : (card.designation || t(`identity.categories.${card.category}`)) }}</div>
          <dl class="idc-fields">
            <dt>{{ t(card.category === 'student' ? 'identity.card.admissionNo' : 'identity.card.staffNo') }}</dt>
            <dd class="idc-strong">{{ card.number || '—' }}</dd>
            <template v-if="card.unit">
              <dt>{{ t(card.category === 'student' ? 'identity.card.class' : 'identity.card.department') }}</dt>
              <dd>{{ card.unit }}</dd>
            </template>
            <template v-if="card.academic_year">
              <dt>{{ t('identity.card.year') }}</dt>
              <dd>{{ card.academic_year }}</dd>
            </template>
            <template v-if="options.show_dob && card.date_of_birth">
              <dt>{{ t('identity.card.dob') }}</dt>
              <dd>{{ date(card.date_of_birth) }}</dd>
            </template>
          </dl>
        </div>
      </div>

      <footer class="idc-foot">
        <span class="idc-serial">{{ card.serial_number || '—' }}</span>
        <span>{{ t('identity.card.validUntil') }} <b>{{ date(card.valid_until) }}</b></span>
      </footer>
    </template>

    <template v-else>
      <div class="idc-band" />
      <div class="idc-back">
        <div class="idc-back-text">
          <dl class="idc-fields">
            <template v-if="options.show_blood_group && card.blood_group">
              <dt>{{ t('identity.card.bloodGroup') }}</dt>
              <dd class="idc-strong">{{ card.blood_group }}</dd>
            </template>
            <template v-if="options.show_emergency && card.emergency_phone">
              <dt>{{ t('identity.card.emergency') }}</dt>
              <dd>{{ [card.emergency_name, card.emergency_phone].filter(Boolean).join(' · ') }}</dd>
            </template>
          </dl>
          <p class="idc-terms">{{ options.back_text }}</p>
          <!-- The campus front has no room for these, so they are printed here. -->
          <p v-if="design === 'campus'" class="idc-terms">
            <b class="idc-serial">{{ card.serial_number || '—' }}</b> · {{ t('identity.card.validUntil') }} <b>{{ date(card.valid_until) }}</b>
          </p>
        </div>
        <div class="idc-qr">
          <img v-if="qr" :src="qr" alt="" />
          <span v-else>{{ t('identity.card.preview') }}</span>
          <small>{{ t('identity.card.scan') }}</small>
        </div>
      </div>
      <div class="idc-contacts">
        <div class="idc-strong">{{ school.name }}</div>
        <div>{{ (school.address_lines || []).join(', ') }}</div>
        <div>{{ [...(school.phones || []).slice(0, 2), school.email, school.website].filter(Boolean).join('  |  ') }}</div>
      </div>
      <div class="idc-sign" :class="{ 'is-signed': card.signature }"><span><img v-if="card.signature" :src="card.signature" alt="" class="idc-signature" />{{ options.signatory_title }}</span></div>
    </template>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { code39 } from '@/utils/code39'
import { barcodeText, METRO_LOOKS } from './cardArt'
import AcademyFront from './AcademyFront.vue'
import HorizonFront from './HorizonFront.vue'
import MetroFront from './MetroFront.vue'
import PrestigeFront from './PrestigeFront.vue'

const props = defineProps({
  card: { type: Object, required: true },
  school: { type: Object, required: true },
  template: { type: Object, required: true },
  orientation: { type: String, default: 'landscape' },
  side: { type: String, default: 'front' },
  /** data: URI of the QR code; empty in previews */
  qr: { type: String, default: '' },
})

const { t } = useI18n()
const design = computed(() => props.template.design || 'executive')
const options = computed(() => props.template.options || {})
const accent = computed(() => options.value.colors?.[props.card.category] || '#1d4ed8')
const headColor = computed(() => options.value.header_color || '#ffcc00')
const barcode = computed(() => code39(barcodeText(props.card)))
const initials = computed(() => (props.card.full_name || '?').split(' ').filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase())
const date = (v) => (v ? v.slice(0, 10).split('-').reverse().join('/') : '—')
</script>

<style scoped>
.idc {
  --ink: #101828;
  --muted: #667085;
  position: relative;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  box-sizing: border-box;
  background: #fff;
  color: var(--ink);
  font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
  line-height: 1.2;
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
.idc--landscape { width: 85.6mm; height: 53.98mm; }
.idc--portrait { width: 53.98mm; height: 85.6mm; }
.idc * { box-sizing: border-box; margin: 0; padding: 0; }

.idc-head { display: flex; align-items: center; gap: 2mm; padding: 2.2mm 3mm; min-height: 11mm; }
.idc-logo { width: 8mm; height: 8mm; object-fit: contain; border-radius: 1mm; background: #fff; padding: 0.4mm !important; }
.idc-school { min-width: 0; flex: 1; }
.idc-school-name { font-size: 3.3mm; font-weight: 800; text-transform: uppercase; letter-spacing: 0.1mm; }
.idc-school-name.is-long { font-size: 2.6mm; }
.idc-motto { font-size: 1.8mm; opacity: 0.8; font-style: italic; margin-top: 0.3mm !important; }
.idc-ribbon { font-size: 1.9mm; font-weight: 700; letter-spacing: 0.6mm; text-transform: uppercase; text-align: center; padding: 0.9mm 0; }

.idc-body { flex: 1; display: flex; gap: 3mm; padding: 2mm 3mm 0; min-height: 0; }
.idc-photo { width: 20mm; height: 25mm; flex: none; border: 0.5mm solid var(--accent); border-radius: 1.6mm; overflow: hidden; display: flex; align-items: center; justify-content: center; background: #f2f4f7; font-size: 6mm; font-weight: 700; color: var(--muted); }
.idc-photo img { width: 100%; height: 100%; object-fit: cover; }
.idc-info { min-width: 0; flex: 1; }
.idc-name { font-size: 3.6mm; font-weight: 800; text-transform: uppercase; }
.idc-name.is-long { font-size: 2.8mm; }
.idc-role { font-size: 2.1mm; font-weight: 700; color: var(--accent); text-transform: uppercase; letter-spacing: 0.25mm; margin: 0.5mm 0 1.4mm !important; }
.idc-fields { display: grid; grid-template-columns: auto 1fr; gap: 0.7mm 2mm; font-size: 2.1mm; }
.idc-fields dt { color: var(--muted); font-weight: 500; white-space: nowrap; }
.idc-fields dd { font-weight: 600; min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.idc-strong { font-weight: 800 !important; }
.idc-foot { display: flex; justify-content: space-between; align-items: center; gap: 2mm; padding: 1.2mm 3mm; font-size: 1.9mm; }
.idc-serial { font-family: 'Consolas', 'Courier New', monospace; letter-spacing: 0.2mm; font-weight: 700; }

/* Executive: full colour header and footer. */
.idc--executive .idc-head { background: linear-gradient(120deg, var(--accent), color-mix(in srgb, var(--accent) 62%, #0b1020)); color: #fff; }
.idc--executive .idc-ribbon { background: color-mix(in srgb, var(--accent) 12%, #fff); color: var(--accent); }
.idc--executive .idc-foot { background: #101828; color: #fff; border-top: 0.8mm solid var(--accent); }
.idc--executive .idc-band { height: 7mm; background: linear-gradient(120deg, var(--accent), color-mix(in srgb, var(--accent) 62%, #0b1020)); }

/* Modern: a colour spine down the left edge. */
.idc--modern { border-left: 3.2mm solid var(--accent); }
.idc--modern .idc-head { border-bottom: 0.2mm solid #e4e7ec; }
.idc--modern .idc-school-name { color: var(--accent); }
.idc--modern .idc-ribbon { text-align: left; padding-left: 3mm !important; color: var(--muted); }
.idc--modern .idc-photo { border-radius: 3mm; border-width: 0.3mm; }
.idc--modern .idc-foot { border-top: 0.2mm solid #e4e7ec; }
.idc--modern .idc-band { height: 2mm; background: #101828; }

/* Classic: white with fine rules. */
.idc--classic .idc-head { border-top: 2mm solid var(--accent); border-bottom: 0.4mm solid var(--accent); justify-content: center; text-align: center; }
.idc--classic .idc-school { flex: initial; }
.idc--classic .idc-ribbon { color: var(--accent); }
.idc--classic .idc-photo { border-radius: 0.6mm; border-color: #d0d5dd; }
.idc--classic .idc-foot { border-top: 0.4mm solid var(--accent); }
.idc--classic .idc-band { height: 2mm; background: var(--accent); }

/* Spectrum, Emerald and Sunset (the front is MetroFront.vue). */
.idc--spectrum, .idc--emerald, .idc--sunset { border-radius: 3mm; }
.idc--spectrum .idc-band, .idc--emerald .idc-band, .idc--sunset .idc-band { height: 7mm; background: var(--accent); border-bottom: 1.2mm solid var(--head); }

/* Academy (the front is AcademyFront.vue). */
.idc--academy { border-radius: 3mm; }
.idc--academy .idc-band { height: 7mm; background: var(--accent); border-bottom: 1.2mm solid var(--head); }

/* Horizon (the front is HorizonFront.vue). */
.idc--horizon { border-radius: 3mm; }
.idc--horizon .idc-band { height: 7mm; background: var(--accent); border-bottom: 1.2mm solid var(--head); }

/* Prestige (the front is PrestigeFront.vue). */
.idc--prestige { border-radius: 3mm; }
.idc--prestige .idc-band { height: 7mm; background: var(--accent); border-bottom: 1.2mm solid var(--head); }

/* Campus. */
.idc--campus { border-radius: 3mm; }
.idc--campus .idc-band { height: 6mm; background: var(--head); }
.cmp-head { background: var(--head); color: #2f2f33; text-align: center; padding: 3mm 3mm 2mm; min-height: 20.5mm; display: flex; flex-direction: column; justify-content: center; }
.cmp-school { font-size: 6mm; font-weight: 800; text-transform: uppercase; line-height: 1.05; }
.cmp-school.is-long { font-size: 4mm; }
.cmp-rule { width: 72%; margin: 1.6mm auto 1.2mm !important; border-top: 0.2mm solid rgba(47, 47, 51, 0.55); }
.cmp-address { font-size: 2.6mm; font-weight: 700; text-transform: uppercase; }
.cmp-body { flex: 1; display: flex; align-items: center; justify-content: space-between; gap: 1.5mm; padding: 0.8mm 3.5mm; min-height: 0; }
.cmp-left { width: 30mm; text-align: center; }
.cmp-unit { font-size: 3.2mm; font-weight: 800; }
.cmp-role { font-size: 2.6mm; color: color-mix(in srgb, var(--head) 72%, #000); margin-bottom: 2.4mm !important; }
.cmp-barcode svg { display: block; width: 100%; height: 7.5mm; fill: #000; }
.cmp-barcode figcaption { font-size: 1.6mm; letter-spacing: 0.2mm; margin-top: 0.3mm !important; }
.cmp-number { font-size: 2.6mm; font-weight: 700; }
.cmp-crest { width: 19mm; height: 20mm; display: flex; align-items: center; justify-content: center; }
.cmp-crest img { max-width: 100%; max-height: 100%; object-fit: contain; }
.cmp-crest span { width: 16mm; height: 19mm; display: flex; align-items: center; justify-content: center; border: 0.9mm solid var(--accent); border-radius: 2mm 2mm 8mm 8mm; color: var(--accent); font-size: 4.2mm; font-weight: 800; }
.cmp-right { width: 20mm; text-align: center; }
.cmp-year { font-size: 2.5mm; font-weight: 800; color: var(--accent); margin-bottom: 0.6mm !important; }
.cmp-photo { width: 16mm; height: 18.6mm; margin: 0 auto !important; border: 0.2mm solid #d0d5dd; overflow: hidden; display: flex; align-items: center; justify-content: center; background: #f2f4f7; font-size: 5mm; font-weight: 700; color: var(--muted); }
.cmp-photo img { width: 100%; height: 100%; object-fit: cover; }
.cmp-dob { font-size: 1.7mm; margin-top: 0.5mm !important; }
.cmp-name { background: var(--accent); color: #fff; text-align: center; font-size: 4.8mm; font-weight: 800; text-transform: uppercase; padding: 1.6mm 2mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cmp-name.is-long { font-size: 3.4mm; }
.idc--portrait .cmp-body { flex-direction: column; justify-content: space-evenly; }
.idc--portrait .cmp-right { order: -1; }
.idc--portrait .cmp-crest { display: none; }
.idc--portrait .cmp-left { width: 44mm; }
.idc--portrait .cmp-role { margin-bottom: 1.2mm !important; }
.idc--portrait .cmp-school.is-long { font-size: 3.4mm; }
.idc--portrait .cmp-name { white-space: normal; font-size: 3.8mm; }

/* Portrait: centred, photo above the name. */
.idc--portrait .idc-head { flex-direction: column; text-align: center; gap: 1mm; padding-top: 3mm; }
.idc--portrait .idc-school { flex: initial; }
.idc--portrait .idc-body { flex-direction: column; align-items: center; text-align: center; gap: 1.8mm; }
.idc--portrait .idc-info { width: 100%; flex: initial; }
.idc--portrait .idc-fields { text-align: left; justify-content: center; grid-template-columns: auto auto; }
.idc--portrait .idc-foot { flex-direction: column; gap: 0.4mm; }

.idc-back { flex: 1; display: flex; gap: 3mm; padding: 2.4mm 3mm 0; min-height: 0; }
.idc-back-text { flex: 1; min-width: 0; }
.idc-back .idc-fields dd { white-space: normal; }
.idc-terms { font-size: 1.85mm; color: var(--muted); margin-top: 1.6mm !important; text-align: justify; }
.idc-qr { flex: none; width: 21mm; text-align: center; }
.idc-qr img, .idc-qr span { width: 21mm; height: 21mm; display: flex; align-items: center; justify-content: center; }
.idc-qr span { border: 0.3mm dashed #98a2b3; font-size: 2.2mm; color: var(--muted); text-transform: uppercase; }
.idc-qr small { display: block; font-size: 1.6mm; color: var(--muted); margin-top: 0.6mm; }
.idc-contacts { padding: 1mm 3mm; font-size: 1.8mm; color: var(--muted); }
.idc-contacts .idc-strong { color: var(--ink); }
.idc-sign { display: flex; justify-content: flex-end; padding: 2.6mm 3mm 2mm; font-size: 1.7mm; color: var(--muted); }
.idc-sign span { position: relative; border-top: 0.2mm solid #98a2b3; padding-top: 0.5mm !important; min-width: 24mm; text-align: center; }
/* The signature sits on the line, in room made for it above. */
.idc-sign.is-signed { padding-top: 6mm; }
.idc-signature { position: absolute; left: 0; right: 0; bottom: 100%; margin: 0 auto; max-width: 24mm; height: 5.5mm; object-fit: contain; object-position: bottom; }
.idc--portrait .idc-back { flex-direction: column; align-items: center; }
.idc--portrait .idc-back-text { flex: initial; width: 100%; }
.idc--portrait .idc-contacts { text-align: center; }
.idc--portrait .idc-sign { justify-content: center; }
</style>
