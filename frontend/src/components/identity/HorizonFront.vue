<template>
  <!-- Front of the Horizon design: crest panel, category corner tab, five detail rows, QR, photo and contact footer. -->
  <svg class="hz" :viewBox="portrait ? '0 0 593 940' : '0 0 940 593'" role="img" :aria-label="card.full_name">
    <defs>
      <linearGradient :id="`${uid}-navy`" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" style="stop-color: color-mix(in srgb, var(--accent) 72%, #000)" />
        <stop offset="1" style="stop-color: var(--accent)" />
      </linearGradient>
      <clipPath :id="`${uid}-photo`"><rect v-bind="layout.photo" rx="20" /></clipPath>
    </defs>

    <rect width="100%" height="100%" fill="#f6f9fe" />
    <g :transform="layout.watermark" fill="none" stroke="var(--accent)" stroke-width="7" opacity="0.07" stroke-linejoin="round">
      <path d="M0 20 C30 6 62 8 80 28 C98 8 130 6 160 20 V128 C130 116 98 118 80 136 C62 118 30 116 0 128 Z M80 28 V136" />
      <path d="M80 -34 l7 16 17 1 -13 11 4 17 -15 -9 -15 9 4 -17 -13 -11 17 -1 Z" fill="var(--accent)" />
    </g>

    <!-- header -->
    <path :d="layout.header" :fill="`url(#${uid}-navy)`" />
    <path v-if="!portrait" d="M0 0 H206 V112 C206 134 192 146 170 146 H0 Z" fill="#fff" />
    <path v-if="!portrait" d="M0 148 H190 C206 148 212 140 214 128" fill="none" stroke="var(--accent)" stroke-width="4" />
    <path v-if="!portrait" d="M730 0 H758 L696 108 H668 Z M766 0 H776 L714 108 H704 Z" fill="var(--accent)" />
    <g :transform="layout.crest"><CardCrest :logo="school.logo" :colour="portrait ? '#fff' : 'var(--accent)'" /></g>
    <line v-if="!portrait" x1="222" y1="20" x2="222" y2="126" stroke="#fff" stroke-width="2" opacity="0.8" />

    <g fill="#fff" text-anchor="middle">
      <text v-for="(line, i) in nameLines" :key="line" :x="layout.name.x" :y="layout.name.y + i * layout.name.step + (nameLines.length === 1 ? layout.name.step / 2 : 0)" :font-size="layout.name.size" font-weight="800" v-bind="fit(line, layout.name.size, layout.name.max, 0.66)">{{ line }}</text>
      <text v-if="school.motto" :x="layout.name.x" :y="layout.motto" font-size="20" font-style="italic" v-bind="fit(school.motto, 20, layout.name.max - 90, 0.5)">{{ school.motto }}</text>
    </g>
    <g v-if="school.motto" stroke="#fff" stroke-width="2">
      <line :x1="layout.name.x - layout.name.max / 2" :y1="layout.motto - 7" :x2="layout.name.x - layout.name.max / 2 + 34" :y2="layout.motto - 7" />
      <line :x1="layout.name.x + layout.name.max / 2 - 34" :y1="layout.motto - 7" :x2="layout.name.x + layout.name.max / 2" :y2="layout.motto - 7" />
    </g>

    <!-- category tab in the corner -->
    <path :d="layout.tag.path" :fill="second" />
    <text :x="layout.tag.x" :y="layout.tag.y" :font-size="layout.tag.size" font-weight="800" fill="#fff" text-anchor="middle" v-bind="fit(tag, layout.tag.size, layout.tag.max, 0.68)">{{ tag }}</text>

    <g v-for="(f, i) in fields" :key="f.label" :transform="`translate(${layout.fields.x}, ${layout.fields.y + i * layout.fields.step})`" fill="var(--accent)">
      <circle cx="23" cy="23" r="23" />
      <path :d="ICONS[f.icon]" transform="translate(10, 10)" fill="#fff" />
      <rect x="68" y="0" width="2" height="46" opacity="0.450" />
      <text x="90" y="17" font-size="18" font-weight="600">{{ f.label }}:</text>
      <text x="90" y="43" font-size="25" font-weight="800" v-bind="fit(f.value, 25, layout.fields.max)">{{ f.value }}</text>
    </g>
    <line v-if="!portrait" x1="465" y1="178" x2="465" y2="420" stroke="var(--accent)" stroke-width="2" opacity="0.6" />

    <!-- QR code -->
    <g :transform="layout.qr">
      <rect width="170" height="192" rx="14" fill="#fff" stroke="var(--accent)" stroke-width="3" />
      <image v-if="qr" :href="qr" x="13" y="8" width="144" height="144" />
      <g v-else>
        <rect x="16" y="11" width="138" height="138" fill="none" stroke="#98a2b3" stroke-width="2" stroke-dasharray="8 6" />
        <text x="85" y="87" font-size="20" fill="#667085" text-anchor="middle">{{ t('identity.card.preview') }}</text>
      </g>
      <path d="M0 156 H170 V180 C170 188 164 192 156 192 H14 C6 192 0 188 0 180 Z" fill="var(--accent)" />
      <path d="M24 163 l11 4 v7 c0 6-5 10-11 12 c-6-2-11-6-11-12 v-7 Z" fill="#fff" />
      <path d="M19 174 l4 4 7-8" fill="none" stroke="var(--accent)" stroke-width="2.500" />
      <text x="100" y="181" font-size="19" font-weight="700" fill="#fff" text-anchor="middle" v-bind="fit(t('identity.card.verifyId'), 19, 120)">{{ t('identity.card.verifyId') }}</text>
    </g>

    <!-- photograph -->
    <rect v-bind="layout.photo" rx="20" fill="#dfe8f6" />
    <image v-if="card.photo" :href="card.photo" v-bind="layout.photo" preserveAspectRatio="xMidYMid slice" :clip-path="`url(#${uid}-photo)`" />
    <text v-else :x="layout.photo.x + layout.photo.width / 2" :y="layout.photo.y + layout.photo.height / 2 + 20" font-size="64" font-weight="800" fill="#667085" text-anchor="middle">{{ initials }}</text>
    <rect v-bind="layout.photo" rx="20" fill="none" stroke="var(--accent)" stroke-width="4" />

    <!-- name band: school building silhouette on the right, coloured swoosh on the left -->
    <rect x="0" :y="layout.band" width="100%" height="88" :fill="`url(#${uid}-navy)`" />
    <g :transform="`translate(${portrait ? 450 : 760}, ${layout.band + 14})`" fill="#fff" opacity="0.14">
      <path d="M0 26 L90 0 L180 26 V74 H0 Z" />
      <g fill="var(--accent)"><rect v-for="n in 12" :key="n" :x="14 + ((n - 1) % 6) * 27" :y="n > 6 ? 52 : 30" width="13" height="14" /></g>
    </g>
    <path :d="`M0 ${layout.band - 46} C24 ${layout.band + 24} 90 ${layout.band + 70} 200 ${layout.band + 88} H120 C66 ${layout.band + 74} 24 ${layout.band + 46} 0 ${layout.band + 14} Z`" :fill="second" />
    <path :d="`M0 ${layout.band - 46} C10 ${layout.band + 8} 40 ${layout.band + 50} 110 ${layout.band + 88} H92 C44 ${layout.band + 58} 14 ${layout.band + 30} 0 ${layout.band} Z`" fill="#fff" opacity="0.850" />
    <text :x="centre" :y="layout.band + 45" font-size="46" font-weight="800" fill="#fff" text-anchor="middle" v-bind="fit(holder, 46, layout.holderMax, 0.66)">{{ holder }}</text>
    <text :x="centre" :y="layout.band + 75" font-size="20" letter-spacing="7" fill="#fff" text-anchor="middle" v-bind="fit(role, 26, 250)">{{ role }}</text>
    <g stroke="#fff" stroke-width="2">
      <line :x1="centre - 230" :y1="layout.band + 68" :x2="centre - 130" :y2="layout.band + 68" />
      <line :x1="centre + 130" :y1="layout.band + 68" :x2="centre + 230" :y2="layout.band + 68" />
    </g>

    <!-- footer: validity, telephone, place -->
    <rect x="0" :y="layout.band + 88" width="100%" :height="(portrait ? 940 : 593) - layout.band - 88" fill="#e9eef8" />
    <g v-for="item in footer" :key="item.icon" :transform="`translate(${item.x}, ${layout.band + 101})`" fill="var(--accent)">
      <path :d="ICONS[item.icon]" />
      <text x="38" y="21" font-size="19" v-bind="fit(item.text, 19, item.max, 0.55)">{{ item.text }}<tspan v-if="item.strong" dx="7" font-weight="800">{{ item.strong }}</tspan></text>
      <rect v-if="item.divider" :x="item.divider - item.x" y="-3" width="2" height="34" />
    </g>
  </svg>
</template>

<script setup>
import { computed, useId } from 'vue'
import CardCrest from './CardCrest.vue'
import { balancedLines, fit, ICONS, useCardText } from './cardArt'

const props = defineProps({
  card: { type: Object, required: true },
  school: { type: Object, required: true },
  orientation: { type: String, default: 'landscape' },
  qr: { type: String, default: '' },
  /** Corner tab and swoosh colour; the main colour is the card's --accent. */
  second: { type: String, default: '#15943a' },
})

const { t, student, holder, role, initials, validUntil, numberLabel, unitLabel, year } = useCardText(props)
const uid = useId()
const portrait = computed(() => props.orientation === 'portrait')
const centre = computed(() => (portrait.value ? 296 : 466))

const LANDSCAPE = {
  header: 'M190 0 H716 L640 130 Q630 146 610 146 H190 Z',
  crest: 'translate(42, 16) scale(1.05)',
  name: { x: 450, y: 48, step: 40, size: 37, max: 420 },
  motto: 122,
  tag: { path: 'M790 0 H940 V88 H764 C748 88 742 80 750 67 Z', x: 850, y: 55, size: 29, max: 150 },
  fields: { x: 34, y: 172, step: 54, max: 330 },
  watermark: 'translate(300, 230)',
  qr: 'translate(489, 196)',
  photo: { x: 689, y: 132, width: 228, height: 296 },
  band: 445,
  holderMax: 620,
}
const PORTRAIT = {
  header: 'M0 0 H593 V244 C460 268 140 268 0 244 Z',
  crest: 'translate(233, 14)',
  name: { x: 296, y: 165, step: 34, size: 32, max: 520 },
  motto: 232,
  tag: { path: 'M470 0 H593 V52 H450 C440 52 436 46 442 38 Z', x: 522, y: 34, size: 19, max: 112 },
  fields: { x: 26, y: 524, step: 52, max: 270 },
  watermark: 'translate(215, 330)',
  qr: 'translate(402, 560)',
  photo: { x: 184, y: 264, width: 225, height: 244 },
  band: 794,
  holderMax: 540,
}
const layout = computed(() => (portrait.value ? PORTRAIT : LANDSCAPE))

const nameLines = computed(() => balancedLines((props.school.name || '').toUpperCase()))
const tag = computed(() => (student.value ? role.value : String(t('identity.card.staffTag')).toUpperCase()))

const fields = computed(() => [
  { icon: 'person', label: t('identity.fields.name'), value: props.card.full_name || '—' },
  { icon: 'idcard', label: numberLabel.value, value: props.card.number || '—' },
  { icon: 'cap', label: unitLabel.value, value: props.card.unit || '—' },
  { icon: 'calendar', label: t('identity.card.academicYear'), value: year.value },
  // Only schools that use houses see this row.
  ...(props.card.house ? [{ icon: 'home', label: t('identity.card.house'), value: props.card.house }] : []),
])

const footer = computed(() => {
  const phone = (props.school.phones || [])[0]
  const place = (props.school.address_lines || []).at(-1)
  const valid = { icon: 'calendar', text: `${t('identity.card.validUntil')}:`, strong: validUntil.value, max: 215 }
  if (portrait.value) {
    return [
      { ...valid, x: 28, divider: phone ? 325 : 0 },
      ...(phone ? [{ icon: 'phone', text: phone, x: 350, max: 190 }] : []),
    ]
  }
  return [
    { ...valid, x: 34, divider: phone || place ? 312 : 0 },
    ...(phone ? [{ icon: 'phone', text: phone, x: 340, max: 180, divider: place ? 580 : 0 }] : []),
    ...(place ? [{ icon: 'pin', text: place, x: phone ? 604 : 340, max: 280 }] : []),
  ]
})
</script>

<style scoped>
.hz { display: block; width: 100%; height: 100%; font-family: 'Inter', 'Segoe UI', Arial, sans-serif; }
</style>
