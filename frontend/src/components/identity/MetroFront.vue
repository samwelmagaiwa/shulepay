<template>
  <!-- Front of the Spectrum, Emerald and Sunset designs: one layout of detail panels in three colour styles. -->
  <!-- The chip and the holographic seal are printed ornament only; verification is the QR code. -->
  <svg class="mt" :viewBox="portrait ? '0 0 756 1200' : '0 0 1200 756'" role="img" :aria-label="card.full_name">
    <defs>
      <linearGradient :id="`${uid}-head`" x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" style="stop-color: color-mix(in srgb, var(--accent) 70%, #000)" />
        <stop offset="1" style="stop-color: var(--accent)" />
      </linearGradient>
      <linearGradient :id="`${uid}-edge`" x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" :stop-color="look.third" />
        <stop offset="1" :stop-color="second" />
      </linearGradient>
      <linearGradient :id="`${uid}-wing`" x1="0" y1="1" x2="1" y2="0">
        <stop offset="0" :stop-color="look.wing === 'teal' ? look.third : second" />
        <stop offset="1" :stop-color="look.wing === 'teal' ? '#0e8f8a' : '#4aa3a8'" />
      </linearGradient>
      <linearGradient :id="`${uid}-foil`" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" stop-color="#c7e8f3" />
        <stop offset="0.35" stop-color="#e9dcf6" />
        <stop offset="0.65" stop-color="#fdf1cc" />
        <stop offset="1" stop-color="#bfe3d8" />
      </linearGradient>
      <clipPath :id="`${uid}-photo`"><rect v-bind="layout.photo" rx="22" /></clipPath>
    </defs>

    <rect width="100%" height="100%" fill="#f6f8fb" />
    <g fill="none" stroke="var(--accent)" stroke-width="1" opacity="0.08">
      <path v-for="n in 16" :key="n" :d="wave(n)" />
    </g>

    <!-- header -->
    <path v-if="look.wing" :d="layout.wing" :fill="`url(#${uid}-wing)`" />
    <rect v-else x="0" y="72" width="100%" height="34" :fill="`url(#${uid}-edge)`" opacity="0.18" />
    <path :d="layout.header" :fill="`url(#${uid}-head)`" />
    <path :d="layout.edge" fill="none" :stroke="`url(#${uid}-edge)`" stroke-width="10" />
    <g :transform="layout.crest"><CardCrest :logo="school.logo" :colour="second" /></g>
    <g font-weight="800">
      <text v-for="(line, i) in nameLines" :key="line" :x="layout.name.x" :y="layout.name.y + i * 40" :font-size="layout.name.size" fill="#fff" v-bind="fit(line, layout.name.size, layout.name.max, 0.66)">{{ line }}</text>
      <text v-bind="{ ...layout.title, ...fit(title, layout.title.size, layout.name.max, 0.66) }" :font-size="layout.title.size" :fill="second">{{ title }}</text>
    </g>
    <g v-if="layout.pill" :transform="layout.pill">
      <rect width="232" height="36" rx="9" fill="#fff" stroke="#d0d5dd" />
      <text x="116" y="24" font-size="17" font-weight="600" text-anchor="middle" fill="#344054" v-bind="fit(pillText, 17, 214)">{{ pillText }}</text>
    </g>
    <text v-else v-bind="{ ...layout.strip, ...fit(strip, 17, 360) }" font-size="17" font-weight="600" fill="#344054">{{ strip }}</text>
    <line v-if="layout.divider" :x1="layout.divider" y1="222" :x2="layout.divider" y2="560" stroke="var(--accent)" stroke-width="2" opacity="0.25" />
    <g :transform="layout.foil">
      <circle r="44" :fill="`url(#${uid}-foil)`" stroke="#fff" stroke-width="3" />
      <ellipse v-for="a in 6" :key="a" rx="40" ry="15" fill="none" stroke="#8fa3bd" stroke-width="1" :transform="`rotate(${a * 30})`" />
      <circle r="15" fill="#fff" opacity="0.7" />
    </g>

    <!-- photograph in a two colour frame -->
    <rect :x="layout.photo.x - 12" :y="layout.photo.y - 12" :width="layout.photo.width + 24" :height="layout.photo.height + 24" rx="32" fill="#fff" :stroke="`url(#${uid}-edge)`" stroke-width="6" />
    <rect v-bind="layout.photo" rx="22" fill="#dfe8f6" />
    <image v-if="card.photo" :href="card.photo" v-bind="layout.photo" preserveAspectRatio="xMidYMid slice" :clip-path="`url(#${uid}-photo)`" />
    <text v-else :x="layout.photo.x + layout.photo.width / 2" :y="layout.photo.y + layout.photo.height / 2 + 24" font-size="72" font-weight="800" fill="#667085" text-anchor="middle">{{ initials }}</text>

    <!-- school seal and signature line -->
    <g v-if="layout.seal">
      <rect v-bind="layout.seal" rx="18" fill="var(--accent)" opacity="0.06" />
      <g :transform="`translate(${layout.seal.x + layout.seal.width / 2}, ${layout.seal.y + 145})`">
        <g opacity="0.2" fill="none" stroke="var(--accent)">
          <circle r="112" stroke-width="5" />
          <circle r="80" stroke-width="2" />
          <path :id="`${uid}-ring`" d="M-92 0 A92 92 0 0 1 92 0" stroke="none" />
          <text font-size="19" font-weight="800" fill="var(--accent)" stroke="none" text-anchor="middle">
            <textPath :href="`#${uid}-ring`" startOffset="50%" v-bind="fit(schoolName, 19, 270, 0.66)">{{ schoolName }}</textPath>
          </text>
          <g transform="translate(-63, -52)"><CardCrest :logo="school.logo" colour="var(--accent)" /></g>
        </g>
      </g>
    </g>
    <g :transform="layout.sign" text-anchor="middle" fill="#16181d">
      <image v-if="card.signature" :href="card.signature" x="-100" y="-62" width="200" height="60" preserveAspectRatio="xMidYMax meet" />
      <line x1="-105" y1="0" x2="105" y2="0" stroke="#667085" stroke-width="1.500" />
      <text v-if="options.signatory_name" y="26" font-size="21" font-weight="800" v-bind="fit(options.signatory_name, 21, 220)">{{ options.signatory_name }}</text>
      <text :y="options.signatory_name ? 48 : 24" font-size="18" v-bind="fit(options.signatory_title || '', 18, 220, 0.55)">{{ options.signatory_title }}</text>
    </g>

    <!-- detail panels -->
    <g v-for="(f, i) in fields" :key="f.label">
      <rect :x="f.box[0]" :y="f.box[1]" :width="f.box[2]" :height="f.box[3]" rx="12" fill="#fff" stroke="#e4e9f0" stroke-width="1.500" />
      <rect :x="f.box[0]" :y="f.box[1] + 6" width="9" :height="f.box[3] - 12" rx="4.500" :fill="stripes[i % stripes.length]" />
      <path :d="`M${f.box[0] + f.box[2] - 22} ${f.box[1] + f.box[3]} L${f.box[0] + f.box[2]} ${f.box[1] + f.box[3] - 22} V${f.box[1] + f.box[3] - 12} Q${f.box[0] + f.box[2]} ${f.box[1] + f.box[3]} ${f.box[0] + f.box[2] - 12} ${f.box[1] + f.box[3]} Z`" :fill="stripes[i % stripes.length]" />
      <rect v-if="f.big" :x="f.box[0] + 20" :y="f.box[1] + f.box[3] - 6" :width="f.box[2] - 40" height="6" :fill="`url(#${uid}-edge)`" />
      <text :x="f.box[0] + 24" :y="f.box[1] + 26" font-size="18" fill="#3b4252">{{ f.label.toUpperCase() }}:</text>
      <text :x="f.box[0] + 24" :y="f.box[1] + (f.big ? 78 : 56)" :font-size="f.big ? 44 : 27" font-weight="800" :fill="f.big ? 'var(--accent)' : '#16181d'" v-bind="fit(f.value, f.big ? 44 : 27, f.box[2] - 36, 0.64)">{{ f.value }}</text>
    </g>

    <!-- chip and QR code -->
    <g :transform="layout.chip">
      <rect width="80" height="70" rx="12" fill="#e2b64a" />
      <path d="M0 24 H24 V46 H0 M80 24 H56 V46 H80 M24 24 C33 13 47 13 56 24 M24 46 C33 57 47 57 56 46 M40 0 V16 M40 54 V70" fill="none" stroke="#7a5c14" stroke-width="2" />
    </g>
    <g :transform="layout.qr">
      <rect width="120" height="120" rx="8" fill="#fff" />
      <image v-if="qr" :href="qr" x="4" y="4" width="112" height="112" />
      <g v-else>
        <rect x="8" y="8" width="104" height="104" fill="none" stroke="#98a2b3" stroke-width="2" stroke-dasharray="8 6" />
        <text x="60" y="66" font-size="18" fill="#667085" text-anchor="middle">{{ t('identity.card.preview') }}</text>
      </g>
    </g>

    <!-- card number beside the QR code -->
    <g :transform="layout.serial.at">
      <rect :width="layout.serial.width" height="86" rx="12" fill="#fff" stroke="#e4e9f0" stroke-width="1.500" />
      <text x="10" y="24" font-size="14" fill="#3b4252" v-bind="fit(cardNoLabel, 14, layout.serial.width - 16)">{{ cardNoLabel }}:</text>
      <text v-for="(part, i) in serialParts" :key="i" x="10" :y="50 + i * 24" font-size="19" font-weight="800" fill="#16181d" v-bind="fit(part, 19, layout.serial.width - 16, 0.64)">{{ part }}</text>
    </g>

    <!-- footer -->
    <rect x="0" :y="layout.footer" width="100%" height="60" :fill="`url(#${uid}-head)`" />
    <rect x="0" :y="layout.footer - 6" width="100%" height="6" :fill="`url(#${uid}-edge)`" />
    <text :x="layout.accessX" :y="layout.footer + 36" font-size="18" fill="#fff" v-bind="fit(access, 18, portrait ? 700 : 620)" :text-anchor="portrait ? 'middle' : 'start'">{{ access }}</text>
    <text v-if="!portrait && phone" x="1166" :y="layout.footer + 36" font-size="19" fill="#fff" text-anchor="end" v-bind="fit(phone, 19, 210)">{{ phone }}</text>

    <g v-if="barcode" :transform="layout.barcode">
      <rect x="-14" y="-10" width="308" height="80" rx="10" fill="#fff" />
      <svg width="280" height="46" :viewBox="`0 0 ${barcode.width} 10`" preserveAspectRatio="none" fill="#000">
        <rect v-for="bar in barcode.bars" :key="bar.x" :x="bar.x" y="0" :width="bar.width" height="10" />
      </svg>
      <text x="140" y="63" font-size="15" letter-spacing="2" text-anchor="middle" fill="#16181d">{{ barcodeValue }}</text>
    </g>
  </svg>
</template>

<script setup>
import { computed, useId } from 'vue'
import { code39 } from '@/utils/code39'
import CardCrest from './CardCrest.vue'
import { balancedLines, barcodeText, dobText, fit, METRO_LOOKS, useCardText } from './cardArt'

const props = defineProps({
  card: { type: Object, required: true },
  school: { type: Object, required: true },
  options: { type: Object, default: () => ({}) },
  design: { type: String, required: true },
  orientation: { type: String, default: 'landscape' },
  qr: { type: String, default: '' },
  second: { type: String, default: '#ff8a14' },
})

const { t, student, initials, validUntil, numberLabel, unitLabel, year } = useCardText(props)
const uid = useId()
const portrait = computed(() => props.orientation === 'portrait')
const look = computed(() => METRO_LOOKS[props.design])
const stripes = computed(() => [props.second, look.value.third, 'var(--accent)'])

/** Designs with a seal panel on the right keep their fields narrower. */
const layout = computed(() => {
  if (portrait.value) {
    const stacked = nameLines.value.length > 1
    return {
      wing: 'M330 0 H756 V232 H330 Z',
      header: 'M0 0 H600 L520 210 Q508 232 480 232 H0 Z',
      edge: 'M0 232 H480 Q508 232 520 210 L540 158 H756',
      crest: 'translate(26, 46)',
      name: { x: 172, y: stacked ? 84 : 100, size: 34, max: 390 },
      title: { x: 172, y: stacked ? 172 : 152, size: 23 },
      strip: { x: 726, y: 266, 'text-anchor': 'end' },
      foil: 'translate(698, 326)',
      photo: { x: 238, y: 300, width: 280, height: 320 },
      chip: 'translate(70, 425)',
      qr: 'translate(588, 400)',
      seal: null,
      sign: 'translate(560, 1066)',
      serial: { at: 'translate(566, 532)', width: 162 },
      pill: null,
      divider: 0,
      footer: 1140,
      accessX: 378,
      barcode: 'translate(54, 1062)',
    }
  }
  const sealed = look.value.seal
  const two = look.value.twoLines && nameLines.value.length > 1
  return {
    wing: 'M560 0 H1200 V166 H560 Z',
    header: 'M0 0 H720 L616 148 Q600 168 572 168 H0 Z',
    edge: 'M0 168 H572 Q600 168 616 148 L646 106 H1200',
    crest: 'translate(30, 26)',
    name: { x: 176, y: two ? 62 : 80, size: two ? 38 : 40, max: 440 },
    title: { x: 176, y: two ? 142 : 128, size: two ? 23 : 26 },
    strip: { x: 1170, y: 200, 'text-anchor': 'end' },
    foil: 'translate(1110, 62)',
    photo: sealed ? { x: 76, y: 232, width: 262, height: 310 } : { x: 82, y: 232, width: 300, height: 330 },
    chip: sealed ? 'translate(44, 592)' : 'translate(58, 592)',
    qr: sealed ? 'translate(136, 574) scale(0.92)' : 'translate(156, 570)',
    serial: sealed ? { at: 'translate(256, 584)', width: 118 } : { at: 'translate(292, 586)', width: 170 },
    pill: look.value.wing ? null : 'translate(826, 84)',
    divider: look.value.wing ? 0 : 414,
    seal: sealed ? { x: 866, y: 220, width: 300, height: 448 } : null,
    sign: sealed ? 'translate(1016, 590)' : 'translate(1052, 634)',
    footer: 696,
    accessX: 40,
    barcode: sealed ? 'translate(682, 678)' : 'translate(616, 620)',
  }
})

const schoolName = computed(() => (props.school.name || '').toUpperCase())
const nameLines = computed(() => (look.value.twoLines || portrait.value ? balancedLines(schoolName.value) : [schoolName.value]))
const pillText = computed(() => `${t('identity.card.campusId').toUpperCase()} // ${year.value}`)
const cardNoLabel = computed(() => t('identity.card.cardNo').toUpperCase())
/** The serial broken at its last dash, so it can be read in a narrow box. */
const serialParts = computed(() => {
  const serial = props.card.serial_number || '—'
  const cut = serial.lastIndexOf('-')
  return cut > 0 ? [serial.slice(0, cut + 1), serial.slice(cut + 1)] : [serial]
})
const title = computed(() => t(`identity.card.title_${student.value ? 'student' : 'staff'}`).toUpperCase())
const strip = computed(() => `${t('identity.card.official').toUpperCase()} // ${year.value}`)
const access = computed(() => String(t('identity.card.accessLine')).toUpperCase())
const phone = computed(() => (props.school.phones || [])[0] || '')
const barcodeValue = computed(() => barcodeText(props.card))
const barcode = computed(() => code39(barcodeValue.value))

/** Faint security-paper style waves behind the panels. */
const wave = (n) => (portrait.value
  ? `M${756 - n * 16} 240 C${480 - n * 12} ${430 + n * 10} ${880 - n * 8} ${700 + n * 12} ${540 - n * 20} 1140`
  : `M${1200 - n * 15} 170 C${860 - n * 10} ${320 + n * 11} ${1300 - n * 12} ${480 + n * 9} ${960 - n * 18} 696`)

/** [x, y, width, height] of each panel, in the order of the list below. */
const PORTRAIT_BOXES = [[30, 652, 696, 92], [30, 750, 696, 66], [30, 822, 343, 66], [383, 822, 343, 66], [30, 894, 343, 66], [383, 894, 343, 66], [30, 966, 343, 66]]
const SEALED_BOXES = [[388, 222, 452, 100], [388, 334, 452, 74], [388, 420, 220, 74], [620, 420, 220, 74], [388, 506, 220, 74], [620, 506, 220, 74], [388, 592, 220, 74]]
const OPEN_BOXES = [[436, 214, 620, 108], [436, 336, 450, 74], [436, 424, 220, 74], [668, 424, 220, 74], [436, 512, 220, 74], [668, 512, 220, 74], [900, 512, 220, 74]]

const fields = computed(() => {
  const boxes = portrait.value ? PORTRAIT_BOXES : (look.value.seal ? SEALED_BOXES : OPEN_BOXES)
  const dob = props.options.show_dob ? dobText(props.card) : ''
  const blood = props.options.show_blood_group ? props.card.blood_group : ''

  return [
    { label: t('identity.card.nameShort'), value: (props.card.full_name || '—').toUpperCase(), big: true },
    { label: unitLabel.value, value: props.card.unit || '—' },
    { label: numberLabel.value, value: props.card.number || '—' },
    { label: t('identity.card.academicYear'), value: year.value },
    ...(dob ? [{ label: t('identity.card.dobShort'), value: dob }] : []),
    ...(blood ? [{ label: t('identity.card.bloodGroup'), value: blood }] : []),
    { label: t('identity.card.validUntil'), value: validUntil.value },
  ].map((f, i) => ({ ...f, box: boxes[i] }))
})
</script>

<style scoped>
.mt { display: block; width: 100%; height: 100%; font-family: 'Roboto Condensed', 'Inter', 'Segoe UI', Arial, sans-serif; }
</style>
