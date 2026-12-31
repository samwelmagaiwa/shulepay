<template>
  <!-- Front of the Academy design: navy header, two columns of details, QR, barcode and a signature line. -->
  <!-- The chip and the rosettes are printed ornament only; verification is the QR code. -->
  <svg class="ac" :viewBox="portrait ? '0 0 593 940' : '0 0 940 593'" role="img" :aria-label="card.full_name">
    <defs>
      <linearGradient :id="`${uid}-navy`" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" style="stop-color: color-mix(in srgb, var(--accent) 70%, #000)" />
        <stop offset="1" style="stop-color: var(--accent)" />
      </linearGradient>
      <linearGradient :id="`${uid}-foil`" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" stop-color="#c7e8f3" />
        <stop offset="0.35" stop-color="#e9dcf6" />
        <stop offset="0.65" stop-color="#fdf1cc" />
        <stop offset="1" stop-color="#bfe3d8" />
      </linearGradient>
      <linearGradient :id="`${uid}-ring`" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" :stop-color="TEAL" />
        <stop offset="1" :stop-color="second" />
      </linearGradient>
      <clipPath :id="`${uid}-photo`"><rect v-bind="layout.photo" rx="18" /></clipPath>
    </defs>

    <rect width="100%" height="100%" fill="#f7fafc" />
    <g fill="none" stroke="var(--accent)" stroke-width="1" opacity="0.09">
      <path v-for="n in 14" :key="n" :d="wave(n)" />
    </g>

    <!-- header -->
    <path :d="layout.header" :fill="`url(#${uid}-navy)`" />
    <path v-if="portrait" d="M394 130 H593 V152 H374 Z" :fill="second" />
    <path :d="layout.teal" :fill="TEAL" />
    <path v-if="!portrait" d="M0 153 H460 C502 153 506 125 542 125 H940" fill="none" :stroke="second" stroke-width="6" />

    <g :transform="layout.crest"><CardCrest :logo="school.logo" :colour="second" /></g>
    <g font-weight="800">
      <text v-bind="{ ...layout.name, ...fit(schoolName, layout.name.size, layout.name.max, 0.66) }" :font-size="layout.name.size" fill="#fff">{{ schoolName }}</text>
      <text v-bind="{ ...layout.title, ...fit(title.join(' '), layout.title.size, layout.name.max) }" :font-size="layout.title.size" font-weight="600" fill="#fff">
        <tspan :fill="second">{{ title[0] }}</tspan><tspan :dx="layout.title.size * 0.3">{{ title.slice(1).join(' ') }}</tspan>
      </text>
    </g>

    <!-- rosettes -->
    <g v-for="r in layout.rosettes" :key="r" :transform="r" fill="none" :stroke="second" stroke-width="1.5" opacity="0.65">
      <ellipse v-for="a in 9" :key="a" rx="34" ry="13" :transform="`rotate(${a * 20})`" />
      <circle r="17" />
    </g>
    <g :transform="layout.foil">
      <rect width="72" height="80" rx="10" :fill="`url(#${uid}-foil)`" opacity="0.85" />
      <path d="M36 15 L56 23 V42 C56 55 47 62 36 66 C25 62 16 55 16 42 V23 Z" fill="none" stroke="#7a8aa0" stroke-width="2.500" />
      <path d="M36 28 l4 8 8 1 -6 6 2 8 -8 -4 -8 4 2 -8 -6 -6 8 -1 Z" fill="#7a8aa0" />
    </g>

    <!-- photograph -->
    <rect v-bind="layout.photo" rx="18" fill="#dfe8f6" />
    <image v-if="card.photo" :href="card.photo" v-bind="layout.photo" preserveAspectRatio="xMidYMid slice" :clip-path="`url(#${uid}-photo)`" />
    <text v-else :x="layout.photo.x + layout.photo.width / 2" :y="layout.photo.y + layout.photo.height / 2 + 20" font-size="60" font-weight="800" fill="#667085" text-anchor="middle">{{ initials }}</text>
    <rect v-bind="layout.photo" rx="18" fill="none" :stroke="`url(#${uid}-ring)`" stroke-width="5" />

    <!-- details -->
    <g v-for="f in fields" :key="f.label" :fill="f.big ? 'var(--accent)' : '#16181d'">
      <text :x="f.x" :y="f.y" font-size="17" fill="#3b4252">{{ f.label.toUpperCase() }}:</text>
      <text :x="f.x" :y="f.y + (f.big ? 38 : 30)" :font-size="f.big ? 32 : 22" font-weight="800" v-bind="fit(f.value, f.big ? 32 : 22, f.max, 0.66)">{{ f.value }}</text>
    </g>

    <!-- chip -->
    <g :transform="layout.chip">
      <rect width="74" height="66" rx="11" :fill="second" opacity="0.9" />
      <path d="M0 22 H22 V44 H0 M74 22 H52 V44 H74 M22 22 C30 12 44 12 52 22 M22 44 C30 54 44 54 52 44 M37 0 V14 M37 52 V66" fill="none" stroke="#6b5416" stroke-width="2" />
    </g>

    <!-- QR code -->
    <g :transform="layout.qr">
      <rect width="100" height="100" fill="#fff" />
      <image v-if="qr" :href="qr" width="100" height="100" />
      <g v-else>
        <rect x="3" y="3" width="94" height="94" fill="none" stroke="#98a2b3" stroke-width="2" stroke-dasharray="7 5" />
        <text x="50" y="56" font-size="15" fill="#667085" text-anchor="middle">{{ t('identity.card.preview') }}</text>
      </g>
    </g>

    <g v-if="!portrait" transform="translate(482, 458) scale(0.82)">
      <rect width="72" height="66" rx="10" :fill="`url(#${uid}-foil)`" />
      <path d="M36 12 L54 19 V36 C54 47 46 53 36 57 C26 53 18 47 18 36 V19 Z" fill="none" stroke="#7a8aa0" stroke-width="2.500" />
    </g>

    <!-- signature line: left blank for a real signature -->
    <g :transform="layout.sign" text-anchor="middle" fill="#16181d">
      <image v-if="card.signature" :href="card.signature" x="-80" y="-48" width="160" height="46" preserveAspectRatio="xMidYMax meet" />
      <line x1="-82" y1="0" x2="82" y2="0" stroke="#667085" stroke-width="1.500" />
      <text v-if="options.signatory_name" y="21" font-size="18" font-weight="800" v-bind="fit(options.signatory_name, 18, 168)">{{ options.signatory_name }}</text>
      <text :y="options.signatory_name ? 40 : 19" font-size="15" v-bind="fit(options.signatory_title || '', 15, 168, 0.55)">{{ options.signatory_title }}</text>
    </g>

    <!-- validity and barcode -->
    <template v-if="!portrait">
      <rect x="0" y="541" width="940" height="5" :fill="second" />
      <rect x="0" y="546" width="940" height="47" :fill="TEAL" />
      <path d="M288 546 H666 L646 593 H268 Z" fill="#fff" />
      <g fill="#fff" font-size="19" font-weight="800">
        <text x="28" y="577" v-bind="fit(valid, 19, 232)">{{ valid }}</text>
        <text x="916" y="577" text-anchor="end" v-bind="fit(access, 19, 244)">{{ access }}</text>
      </g>
    </template>
    <template v-else>
      <path d="M0 746 H150 L128 784 H0 Z" :fill="TEAL" />
      <path d="M458 746 H593 V770 H444 Z" :fill="second" />
      <path d="M172 746 H478 L456 786 H150 Z" :fill="TEAL" />
      <text x="314" y="774" font-size="22" font-weight="800" fill="#fff" text-anchor="middle" v-bind="fit(valid, 22, 280)">{{ valid }}</text>
      <path d="M0 800 H62 L0 890 Z" fill="var(--accent)" />
      <text x="296" y="923" font-size="17" fill="#0b7f99" text-anchor="middle" v-bind="fit(access, 17, 420)">{{ access }}</text>
    </template>

    <g v-if="barcode" :transform="layout.barcode.at">
      <svg :width="layout.barcode.width" :height="layout.barcode.height" :viewBox="`0 0 ${barcode.width} 10`" preserveAspectRatio="none" fill="#000">
        <rect v-for="bar in barcode.bars" :key="bar.x" :x="bar.x" y="0" :width="bar.width" height="10" />
      </svg>
      <text :x="layout.barcode.width / 2" :y="layout.barcode.height + 12" font-size="12" letter-spacing="2" text-anchor="middle" fill="#16181d">{{ barcodeValue }}</text>
    </g>
  </svg>
</template>

<script setup>
import { computed, useId } from 'vue'
import { code39 } from '@/utils/code39'
import CardCrest from './CardCrest.vue'
import { barcodeText, dobText, fit, useCardText } from './cardArt'

const props = defineProps({
  card: { type: Object, required: true },
  school: { type: Object, required: true },
  options: { type: Object, default: () => ({}) },
  orientation: { type: String, default: 'landscape' },
  qr: { type: String, default: '' },
  /** Gold lines and crest; the main colour is the card's --accent. */
  second: { type: String, default: '#d9a62e' },
})

const TEAL = '#12a5c4'
const { t, student, initials, validUntil, numberLabel, unitLabel, year } = useCardText(props)
const uid = useId()
const portrait = computed(() => props.orientation === 'portrait')

const LANDSCAPE = {
  header: 'M0 0 H940 V122 H542 C506 122 502 150 460 150 H0 Z',
  teal: 'M518 128 H940 V144 H502 Z',
  crest: 'translate(22, 22) scale(0.95)',
  name: { x: 150, y: 74, size: 38, max: 690 },
  title: { x: 150, y: 114, size: 27 },
  rosettes: ['translate(886, 60)'],
  foil: 'translate(824, 262)',
  photo: { x: 34, y: 190, width: 188, height: 238 },
  chip: 'translate(34, 454)',
  qr: 'translate(134, 438)',
  sign: 'translate(826, 482)',
  barcode: { at: 'translate(304, 550)', width: 330, height: 27 },
}
const PORTRAIT = {
  header: 'M0 0 H593 V128 H420 C390 128 385 154 355 154 H0 Z',
  teal: 'M0 154 H355 C372 154 378 146 386 152 H593 V168 H0 Z',
  crest: 'translate(16, 20) scale(0.88)',
  name: { x: 132, y: 66, size: 32, max: 440 },
  title: { x: 132, y: 108, size: 23 },
  rosettes: ['translate(528, 196)'],
  foil: 'translate(496, 620)',
  photo: { x: 28, y: 214, width: 196, height: 284 },
  chip: 'translate(30, 528)',
  qr: 'translate(30, 626)',
  sign: 'translate(488, 846)',
  barcode: { at: 'translate(56, 816)', width: 318, height: 48 },
}
const layout = computed(() => (portrait.value ? PORTRAIT : LANDSCAPE))

const schoolName = computed(() => (props.school.name || '').toUpperCase())
const title = computed(() => t(`identity.card.title_${student.value ? 'student' : 'staff'}`).toUpperCase().split(' '))
const valid = computed(() => `${t('identity.card.validUntil')}: ${validUntil.value}`.toUpperCase())
const access = computed(() => String(t('identity.card.accessLine')).toUpperCase())
const barcodeValue = computed(() => barcodeText(props.card))
const barcode = computed(() => code39(barcodeValue.value))

/** Faint security-paper style waves behind the details. */
const wave = (n) => (portrait.value
  ? `M${593 - n * 14} 160 C${380 - n * 10} ${330 + n * 8} ${700 - n * 6} ${520 + n * 10} ${430 - n * 16} ${930}`
  : `M${940 - n * 12} 140 C${680 - n * 8} ${250 + n * 9} ${1020 - n * 10} ${380 + n * 7} ${760 - n * 14} 545`)

const fields = computed(() => {
  const dob = props.options.show_dob ? dobText(props.card) : ''
  const name = { label: t('identity.card.nameShort'), value: (props.card.full_name || '—').toUpperCase(), big: true }
  const unit = { label: unitLabel.value, value: props.card.unit || '—' }
  const batch = { label: t('identity.card.academicYear'), value: year.value }
  const number = { label: numberLabel.value, value: props.card.number || '—' }
  const serial = { label: t('identity.card.cardNo'), value: props.card.serial_number || '—' }
  const extra = [
    ...(dob ? [{ label: t('identity.card.dobShort'), value: dob }] : []),
    ...(props.options.show_blood_group && props.card.blood_group ? [{ label: t('identity.card.bloodGroup'), value: props.card.blood_group }] : []),
  ]

  if (portrait.value) {
    return [name, unit, batch, number, ...extra, serial].map((f, i) => ({ ...f, x: 250, y: [244, 320, 396, 472, 548, 624, 696][i], max: 322 }))
  }
  return [
    ...[name, unit, batch].map((f, i) => ({ ...f, x: 254, y: [218, 304, 378][i], max: 305 })),
    { ...serial, x: 254, y: 470, max: 300 },
    ...[number, ...extra].map((f, i) => ({ ...f, x: 582, y: [218, 304, 378][i], max: 232 })),
  ]
})
</script>

<style scoped>
.ac { display: block; width: 100%; height: 100%; font-family: 'Roboto Condensed', 'Inter', 'Segoe UI', Arial, sans-serif; }
</style>
