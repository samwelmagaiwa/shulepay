<template>
  <!-- Front of the Prestige design. Drawn as one SVG so curves and positions are identical on screen and on the card. -->
  <svg class="pf" :viewBox="portrait ? '0 0 593 940' : '0 0 940 593'" role="img" :aria-label="card.full_name">
    <defs>
      <linearGradient :id="`${uid}-navy`" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" style="stop-color: color-mix(in srgb, var(--accent) 78%, #000)" />
        <stop offset="1" style="stop-color: var(--accent)" />
      </linearGradient>
      <clipPath :id="`${uid}-photo`"><rect v-bind="layout.photo" rx="18" /></clipPath>
    </defs>

    <rect width="100%" height="100%" fill="#f7f9fd" />
    <!-- faint open book behind the details -->
    <g :transform="layout.watermark" fill="none" stroke="var(--accent)" stroke-width="7" opacity="0.07" stroke-linejoin="round">
      <path d="M0 20 C30 6 62 8 80 28 C98 8 130 6 160 20 V128 C130 116 98 118 80 136 C62 118 30 116 0 128 Z M80 28 V136" />
      <path d="M80 -34 l7 16 17 1 -13 11 4 17 -15 -9 -15 9 4 -17 -13 -11 17 -1 Z" fill="var(--accent)" />
    </g>

    <!-- header and its gold swoosh -->
    <path :d="layout.header" :fill="`url(#${uid}-navy)`" />
    <path :d="layout.swoosh" :fill="second" />
    <path :d="layout.swooshEdge" fill="none" :stroke="second" stroke-width="3" />

    <g :transform="layout.crest"><CardCrest :logo="school.logo" /></g>
    <line v-if="!portrait" x1="210" y1="28" x2="210" y2="126" stroke="#fff" stroke-width="2.5" />
    <g fill="#fff" :text-anchor="portrait ? 'middle' : 'start'">
      <text v-bind="{ ...layout.name, ...fit(schoolName, layout.name.size, layout.name.max) }" :font-size="layout.name.size" font-weight="800">{{ schoolName }}</text>
      <text v-bind="{ ...layout.address, ...fit(address, 21, layout.address.max) }" font-size="21">{{ address }}</text>
    </g>

    <!-- "identity card" tab -->
    <g :transform="layout.tab">
      <path d="M18 0 H388 L366 46 H18 C4 46 0 36 0 23 C0 10 4 0 18 0 Z" fill="var(--accent)" />
      <path d="M394 0 H412 L390 46 H372 Z" :fill="second" />
      <text x="26" y="32" font-size="25" font-weight="800" fill="#fff" v-bind="fit(title, 25, 326, 0.66)">{{ title }}</text>
    </g>

    <g v-for="(f, i) in fields" :key="f.label" :transform="`translate(${layout.fields.x}, ${layout.fields.y + i * layout.fields.step})`" fill="var(--accent)">
      <circle cx="22" cy="24" r="23" />
      <path :d="ICONS[f.icon]" transform="translate(9, 11)" fill="#fff" />
      <rect x="62" y="0" width="2" height="50" opacity="0.45" />
      <text x="84" y="18" font-size="21" font-weight="600">{{ f.label }}:</text>
      <text x="84" y="48" font-size="28" font-weight="800" v-bind="fit(f.value, 28, layout.fields.max)">{{ f.value }}</text>
    </g>

    <!-- QR code -->
    <g :transform="layout.qr">
      <rect width="160" height="184" rx="12" fill="#fff" stroke="var(--accent)" stroke-width="3" />
      <image v-if="qr" :href="qr" x="11" y="7" width="138" height="138" />
      <g v-else>
        <rect x="14" y="10" width="132" height="132" fill="none" stroke="#98a2b3" stroke-width="2" stroke-dasharray="8 6" />
        <text x="80" y="83" font-size="20" fill="#667085" text-anchor="middle">{{ t('identity.card.preview') }}</text>
      </g>
      <path d="M0 150 H160 V172 C160 180 156 184 148 184 H12 C4 184 0 180 0 172 Z" fill="var(--accent)" />
      <text x="80" y="174" font-size="18" font-weight="700" fill="#fff" text-anchor="middle" v-bind="fit(t('identity.card.scan'), 18, 148)">{{ t('identity.card.scan') }}</text>
    </g>

    <!-- photograph -->
    <rect v-bind="layout.photo" rx="18" fill="#dfe8f6" />
    <image v-if="card.photo" :href="card.photo" v-bind="layout.photo" preserveAspectRatio="xMidYMid slice" :clip-path="`url(#${uid}-photo)`" />
    <text v-else :x="layout.photo.x + layout.photo.width / 2" :y="layout.photo.y + layout.photo.height / 2 + 20" font-size="64" font-weight="800" fill="#667085" text-anchor="middle">{{ initials }}</text>
    <rect v-bind="layout.photo" rx="18" fill="none" stroke="var(--accent)" stroke-width="4" />

    <!-- name band -->
    <rect x="0" :y="layout.band.y" width="100%" height="90" :fill="`url(#${uid}-navy)`" />
    <path :d="layout.tail" :fill="second" />
    <path :d="layout.tailCover" fill="#f7f9fd" />
    <text :x="layout.band.centre" :y="layout.band.y + 46" font-size="44" font-weight="800" fill="#fff" text-anchor="middle" v-bind="fit(holder, 44, layout.band.max, 0.66)">{{ holder }}</text>
    <text :x="layout.band.centre" :y="layout.band.y + 77" font-size="21" letter-spacing="7" fill="#fff" text-anchor="middle" v-bind="fit(role, 27, 250)">{{ role }}</text>
    <g stroke="#fff" stroke-width="2">
      <line :x1="layout.band.centre - 230" :y1="layout.band.y + 70" :x2="layout.band.centre - 138" :y2="layout.band.y + 70" />
      <line :x1="layout.band.centre + 138" :y1="layout.band.y + 70" :x2="layout.band.centre + 230" :y2="layout.band.y + 70" />
    </g>

    <!-- footer -->
    <rect x="0" :y="layout.footer" width="100%" height="70" fill="#e9eef8" />
    <g :transform="`translate(0, ${layout.footer})`" fill="var(--accent)">
      <path d="M44 14 L60 20 V32 C60 41 53 46 44 49 C35 46 28 41 28 32 V20 Z" />
      <path d="M36 31 l6 6 11 -12" fill="none" stroke="#fff" stroke-width="4" />
      <text x="72" y="39" font-size="20">{{ t('identity.card.validUntil') }}: <tspan font-weight="800">{{ validUntil }}</tspan></text>
      <rect :x="layout.divider" y="14" width="2" height="34" />
      <text :x="layout.divider + 20" y="39" font-size="20" v-bind="fit(cardNo, 20, layout.cardMax, 0.57)">{{ t('identity.card.cardNo') }}: <tspan font-weight="800">{{ card.serial_number || '—' }}</tspan></text>
      <text v-if="!portrait && school.motto" x="916" y="39" font-size="19" font-style="italic" text-anchor="end" v-bind="fit(school.motto, 19, 250, 0.5)">{{ school.motto }}</text>
    </g>
  </svg>
</template>

<script setup>
import { computed, useId } from 'vue'
import CardCrest from './CardCrest.vue'
import { fit, ICONS, useCardText } from './cardArt'

const props = defineProps({
  card: { type: Object, required: true },
  school: { type: Object, required: true },
  orientation: { type: String, default: 'landscape' },
  qr: { type: String, default: '' },
  /** The gold stripe colour; the main colour is the card's --accent. */
  second: { type: String, default: '#f2b705' },
})

const { t, student, holder, role, initials, validUntil, numberLabel, unitLabel, year } = useCardText(props)
const uid = useId()
const portrait = computed(() => props.orientation === 'portrait')

const LANDSCAPE = {
  header: 'M0 0 H940 V34 C820 62 700 130 540 146 C420 152 200 148 0 146 Z',
  swoosh: 'M520 149 C690 140 790 70 940 34 V66 C820 92 740 150 600 152 Z',
  swooshEdge: 'M0 149 C200 151 420 155 540 149',
  crest: 'translate(52, 20)',
  name: { x: 243, y: 76, size: 42, max: 570 },
  address: { x: 244, y: 110, max: 560 },
  tab: 'translate(20, 164)',
  fields: { x: 34, y: 232, step: 70, max: 370 },
  watermark: 'translate(335, 275)',
  qr: 'translate(496, 208)',
  photo: { x: 690, y: 146, width: 226, height: 288 },
  band: { y: 447, centre: 470, max: 700 },
  tail: 'M0 392 C16 462 70 520 200 537 H120 C60 525 20 500 0 466 Z',
  tailCover: 'M0 392 C10 455 45 505 130 537 H0 Z',
  footer: 537,
  divider: 292,
  cardMax: 300,
}
const PORTRAIT = {
  header: 'M0 0 H593 V206 C500 232 380 246 0 240 Z',
  swoosh: 'M300 243 C420 240 500 224 593 206 V232 C520 246 440 250 370 248 Z',
  swooshEdge: 'M0 243 C150 245 250 248 320 244',
  crest: 'translate(233, 18)',
  name: { x: 296, y: 180, size: 34, max: 545 },
  address: { x: 296, y: 214, max: 540 },
  tab: 'translate(92, 545)',
  fields: { x: 30, y: 610, step: 60, max: 270 },
  watermark: 'translate(215, 380)',
  qr: 'translate(405, 603)',
  photo: { x: 176, y: 258, width: 241, height: 272 },
  band: { y: 794, centre: 296, max: 550 },
  tail: 'M0 760 C10 810 40 860 120 884 H70 C34 872 12 854 0 830 Z',
  tailCover: 'M0 760 C6 806 26 852 76 884 H0 Z',
  footer: 884,
  divider: 268,
  cardMax: 290,
}
const layout = computed(() => (portrait.value ? PORTRAIT : LANDSCAPE))

const schoolName = computed(() => (props.school.name || '').toUpperCase())
const address = computed(() => ((props.school.address_lines || []).join(', ') || (props.school.phones || [])[0] || '').toUpperCase())
const title = computed(() => t(`identity.card.title_${student.value ? 'student' : 'staff'}`).toUpperCase())
const cardNo = computed(() => `${t('identity.card.cardNo')}: ${props.card.serial_number || '—'}`)
const fields = computed(() => [
  { icon: 'person', label: numberLabel.value, value: props.card.number || '—' },
  { icon: 'cap', label: unitLabel.value, value: props.card.unit || '—' },
  { icon: 'calendar', label: t('identity.card.academicYear'), value: year.value },
])
</script>

<style scoped>
.pf { display: block; width: 100%; height: 100%; font-family: 'Inter', 'Segoe UI', Arial, sans-serif; }
</style>
