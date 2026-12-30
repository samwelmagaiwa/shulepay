<template>
  <!-- The school's logo, or a plain book-and-shield crest when it has none. Drawn in a 126x112 box. -->
  <image v-if="logo" :href="logo" width="126" height="112" preserveAspectRatio="xMidYMid meet" />
  <g v-else fill="none" :stroke="colour" stroke-width="5" stroke-linejoin="round">
    <path d="M63 4 L108 20 V62 C108 88 88 102 63 110 C38 102 18 88 18 62 V20 Z" />
    <path d="M36 54 C46 48 56 50 63 57 C70 50 80 48 90 54 V78 C80 73 70 74 63 81 C56 74 46 73 36 78 Z M63 57 V81" stroke-width="3.500" />
    <path d="M63 22 l4 8 9 1 -7 6 2 9 -8 -5 -8 5 2 -9 -7 -6 9 -1 Z" :fill="colour" stroke="none" />
  </g>
</template>

<script setup>
defineProps({
  logo: { type: String, default: '' },
  colour: { type: String, default: '#fff' },
})
</script>
