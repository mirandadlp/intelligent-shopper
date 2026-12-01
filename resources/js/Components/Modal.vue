<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Modal } from 'bootstrap';

const props = defineProps({ show: Boolean, title: String, size: { type: String, default: '' } });
const emit = defineEmits(['close']);
const el = ref(null);
let instance = null;

onMounted(() => {
    instance = new Modal(el.value);
    el.value.addEventListener('hidden.bs.modal', () => emit('close'));
    if (props.show) instance.show();
});
onBeforeUnmount(() => { instance?.hide(); instance?.dispose(); });
watch(() => props.show, (v) => (v ? instance?.show() : instance?.hide()));
</script>

<template>
    <Teleport to="body">
        <div ref="el" class="modal fade" tabindex="-1" aria-hidden="true" :aria-label="title">
            <div class="modal-dialog modal-dialog-centered" :class="size ? `modal-${size}` : ''">
                <div class="modal-content">
                    <div class="modal-header border-0 pb-0 px-4 pt-4">
                        <h2 class="modal-title h5">{{ title }}</h2>
                        <button type="button" class="btn-close" aria-label="Close" @click="emit('close')"></button>
                    </div>
                    <div class="modal-body px-4"><slot /></div>
                    <div v-if="$slots.footer" class="modal-footer border-0 px-4 pb-4"><slot name="footer" /></div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
