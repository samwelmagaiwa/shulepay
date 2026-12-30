// Shared by the SVG card fronts (Prestige, Horizon): row icons, text fitting and the values they print.
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/** 26x26 glyphs. */
export const ICONS = {
  person: 'M13 2a5.5 5.5 0 1 1 0 11a5.5 5.5 0 0 1 0-11Z M2 24c0-6 5-9 11-9s11 3 11 9Z',
  cap: 'M13 3 L27 9 L13 15 L-1 9 Z M5 13.5 V19 C8 23 18 23 21 19 V13.5 L13 17 Z M24 11 h2 v10 h-2 Z',
  calendar: 'M4 3h3V1h3v2h6V1h3v2h3a2 2 0 0 1 2 2v17a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z M5 10v12h16V10Z M7 12h3v3H7Z M12 12h3v3h-3Z M17 12h2v3h-2Z M7 17h3v3H7Z M12 17h3v3h-3Z',
  idcard: 'M2 4h22a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z M3 7v12h20V7Z M8 9a2.4 2.4 0 1 1 0 4.8a2.4 2.4 0 0 1 0-4.8Z M4 18c0-2.6 2-3.6 4-3.6s4 1 4 3.6Z M14 10h7v2h-7Z M14 14h7v2h-7Z',
  home: 'M13 2 L26 13 H22 V24 H16 V17 H10 V24 H4 V13 H0 Z',
  phone: 'M6 2 L11 9 L8 12 C10 16 11 17 15 19 L18 16 L25 21 C24 25 21 26 18 25 C10 23 3 16 1 8 C1 5 3 3 6 2 Z',
  pin: 'M13 0C7.5 0 4 4 4 9c0 7 9 17 9 17s9-10 9-17c0-5-3.500-9-9-9Zm0 5.500a3.500 3.500 0 1 1 0 7a3.500 3.500 0 0 1 0-7Z',
}

/** Squeezes text that would run past its space; short text keeps its natural width. */
export function fit(text, size, max, factor = 0.6) {
  return String(text).length * size * factor > max ? { textLength: max, lengthAdjust: 'spacingAndGlyphs' } : {}
}

/**
 * What a card's barcode carries. A long admission number would print bars too thin for a scanner,
 * so those cards carry the shorter card serial instead.
 */
export const barcodeText = (card) => ((card.number || '').length <= 16 && card.number ? card.number : card.serial_number || '')

/** The three styles drawn by MetroFront: their third colour, header wing and whether a seal panel is shown. */
export const METRO_LOOKS = {
  spectrum: { third: '#2f6fe0', wing: '', seal: false },
  emerald: { third: '#17b39a', wing: 'teal', seal: true, twoLines: true },
  sunset: { third: '#e3b23c', wing: 'warm', seal: true },
}

/** Date of birth as dd / mm / yyyy, or nothing. */
export const dobText = (card) => (card.date_of_birth ? card.date_of_birth.slice(0, 10).split('-').reverse().join(' / ') : '')

/** A long school name split into two lines of similar length. */
export function balancedLines(text, max = 18) {
  const words = text.split(/\s+/).filter(Boolean)
  const whole = words.join(' ')
  if (whole.length <= max || words.length < 2) return [whole]
  const cuts = words.slice(1).map((_, i) => [words.slice(0, i + 1).join(' '), words.slice(i + 1).join(' ')])
  return cuts.reduce((best, cut) => (Math.max(...cut.map((l) => l.length)) < Math.max(...best.map((l) => l.length)) ? cut : best))
}

export function useCardText(props) {
  const { t, locale } = useI18n()
  const student = computed(() => props.card.category === 'student')
  const holder = computed(() => (props.card.full_name || '').toUpperCase())

  return {
    t,
    student,
    holder,
    role: computed(() => String(student.value ? t('identity.categories.student') : props.card.designation || t(`identity.categories.${props.card.category}`)).toUpperCase()),
    initials: computed(() => holder.value.split(' ').filter(Boolean).slice(0, 2).map((p) => p[0]).join('')),
    validUntil: computed(() => (props.card.valid_until
      ? new Date(`${props.card.valid_until.slice(0, 10)}T00:00:00`).toLocaleDateString(locale.value === 'sw' ? 'sw' : 'en', { month: 'short', year: 'numeric' })
      : '—')),
    numberLabel: computed(() => t(student.value ? 'identity.card.admissionNoFull' : 'identity.card.staffNo')),
    unitLabel: computed(() => t(student.value ? 'identity.card.classForm' : 'identity.card.department')),
    year: computed(() => props.card.academic_year || (props.card.valid_until || '').slice(0, 4) || '—'),
  }
}
