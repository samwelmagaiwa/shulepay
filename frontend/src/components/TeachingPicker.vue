<script setup>
/**
 * Picks the classes and subjects a teacher takes: one row per class, its subjects as ticks.
 * The value is a list of "classId-subjectId" keys.
 */
import { computed } from 'vue'

const props = defineProps({
  modelValue: { type: Array, required: true },
  /** [{ id, label, subject_ids }] from GET /class-subjects */
  classes: { type: Array, required: true },
  /** [{ id, name }] */
  subjects: { type: Array, required: true },
})
const emit = defineEmits(['update:modelValue'])

const names = computed(() => Object.fromEntries(props.subjects.map(s => [s.id, s.name])))
const rows = computed(() => props.classes
  .map(c => ({ ...c, keys: c.subject_ids.filter(id => names.value[id]).map(id => ({ id, key: `${c.id}-${id}` })) }))
  .filter(c => c.keys.length))
const chosen = computed(() => new Set(props.modelValue))

const allOn = row => row.keys.every(k => chosen.value.has(k.key))

function set(keys, on) {
  const next = new Set(chosen.value)
  keys.forEach(k => (on ? next.add(k) : next.delete(k)))
  emit('update:modelValue', [...next])
}
</script>

<template>
  <div class="tp">
    <div v-for="row in rows" :key="row.id" class="tp-row">
      <label class="tp-class">
        <input type="checkbox" class="form-check-input" :checked="allOn(row)" @change="set(row.keys.map(k => k.key), $event.target.checked)" />
        <span>{{ row.label }}</span>
      </label>
      <div class="tp-subjects">
        <label v-for="k in row.keys" :key="k.key" class="tp-subject" :class="{ 'is-on': chosen.has(k.key) }">
          <input type="checkbox" class="form-check-input" :checked="chosen.has(k.key)" @change="set([k.key], $event.target.checked)" />
          <span>{{ names[k.id] }}</span>
        </label>
      </div>
    </div>
  </div>
</template>

<style scoped>
.tp { border: 1px solid var(--cui-border-color, #dee2e6); border-radius: 8px; max-height: 260px; overflow-y: auto; }
.tp-row { display: grid; grid-template-columns: minmax(110px, 170px) 1fr; border-bottom: 1px solid var(--cui-border-color, #dee2e6); }
.tp-row:last-child { border-bottom: 0; }
.tp-class { display: flex; align-items: center; gap: 8px; padding: 8px 10px; margin: 0; font-weight: 600; border-right: 1px solid var(--cui-border-color, #dee2e6); background: var(--cui-tertiary-bg, #f8f9fa); cursor: pointer; }
.tp-subjects { display: flex; flex-wrap: wrap; gap: 6px; padding: 8px 10px; }
.tp-subject { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; margin: 0; border: 1px solid var(--cui-border-color, #dee2e6); border-radius: 999px; font-size: 13px; cursor: pointer; }
.tp-subject.is-on { border-color: #007f3e; background: rgba(0, 127, 62, .08); font-weight: 600; }
.tp input { flex: none; margin: 0; }
@media (max-width: 480px) {
  .tp-row { grid-template-columns: 1fr; }
  .tp-class { border-right: 0; border-bottom: 1px solid var(--cui-border-color, #dee2e6); }
}
</style>
