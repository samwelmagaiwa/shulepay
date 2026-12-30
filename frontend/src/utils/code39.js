// Code 39 barcode (the symbology read by ordinary library and attendance scanners), drawn without a library.
// Each character is nine elements, bar and space alternating, three of them wide.
const PATTERNS = {
  0: 'nnnwwnwnn', 1: 'wnnwnnnnw', 2: 'nnwwnnnnw', 3: 'wnwwnnnnn', 4: 'nnnwwnnnw', 5: 'wnnwwnnnn', 6: 'nnwwwnnnn', 7: 'nnnwnnwnw', 8: 'wnnwnnwnn', 9: 'nnwwnnwnn',
  A: 'wnnnnwnnw', B: 'nnwnnwnnw', C: 'wnwnnwnnn', D: 'nnnnwwnnw', E: 'wnnnwwnnn', F: 'nnwnwwnnn', G: 'nnnnnwwnw', H: 'wnnnnwwnn', I: 'nnwnnwwnn', J: 'nnnnwwwnn',
  K: 'wnnnnnnww', L: 'nnwnnnnww', M: 'wnwnnnnwn', N: 'nnnnwnnww', O: 'wnnnwnnwn', P: 'nnwnwnnwn', Q: 'nnnnnnwww', R: 'wnnnnnwwn', S: 'nnwnnnwwn', T: 'nnnnwnwwn',
  U: 'wwnnnnnnw', V: 'nwwnnnnnw', W: 'wwwnnnnnn', X: 'nwnnwnnnw', Y: 'wwnnwnnnn', Z: 'nwwnwnnnn',
  '-': 'nwnnnnwnw', '.': 'wwnnnnwnn', ' ': 'nwwnnnwnn', $: 'nwnwnwnnn', '/': 'nwnwnnnwn', '+': 'nwnnnwnwn', '%': 'nnnwnwnwn',
  '*': 'nwnnwnwnn',
}
const WIDE = 2.5

/** Bars of `value` as { x, width } in narrow-bar units, or null if it holds a character Code 39 cannot carry. */
export function code39(value) {
  const text = String(value ?? '').toUpperCase()
  if (!text || [...text].some((c) => c === '*' || !PATTERNS[c])) return null

  const bars = []
  let x = 0
  for (const char of `*${text}*`) {
    ;[...PATTERNS[char]].forEach((size, i) => {
      const width = size === 'w' ? WIDE : 1
      if (i % 2 === 0) bars.push({ x, width })
      x += width
    })
    x += 1 // gap between characters
  }
  return { bars, width: x - 1 }
}
