<script setup>
import { computed } from 'vue';
import Chip from './Chip.vue';
import { AVAILABILITY, DEAL, RECOMMENDATION, VERIFICATION } from '@/utils/labels';

const props = defineProps({
    kind: { type: String, required: true }, // availability | verification | deal | recommendation
    value: String,
});
const maps = { availability: AVAILABILITY, verification: VERIFICATION, deal: DEAL, recommendation: RECOMMENDATION };
const def = computed(() => maps[props.kind]?.[props.value]);
</script>

<template>
    <Chip v-if="def" :tone="def.tone" :icon="def.icon" :label="def.label" />
</template>
