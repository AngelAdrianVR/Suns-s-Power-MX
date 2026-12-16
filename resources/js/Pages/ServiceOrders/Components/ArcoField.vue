<script setup>
defineProps({
    modelValue: { type: String, default: '' },
    placeholder: { type: String, default: '' },
    minWidth: { type: Number, default: 120 },
    editing: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'remove']);
</script>

<template>
    <span class="arco-field">
        <input
            :value="modelValue"
            class="field-input"
            :style="{ minWidth: minWidth + 'px' }"
            :placeholder="placeholder"
            @input="emit('update:modelValue', $event.target.value)"
        />
        <button
            v-if="editing"
            type="button"
            class="field-remove print:hidden"
            title="Eliminar este campo"
            @click="emit('remove')"
        >×</button>
    </span>
</template>
