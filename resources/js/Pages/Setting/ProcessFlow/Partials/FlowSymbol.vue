<script setup>
defineProps({
    type: { type: String, default: 'process' },
});
</script>

<template>
    <svg viewBox="0 0 32 24" class="w-7 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6"
         stroke-linejoin="round" aria-hidden="true">
        <template v-if="type === 'start' || type === 'end'">
            <rect x="2" y="4" width="28" height="16" rx="8" />
        </template>
        <template v-else-if="type === 'decision'">
            <path d="M16 2 L30 12 L16 22 L2 12 Z" />
        </template>
        <template v-else-if="type === 'document'">
            <path d="M3 3 H29 V21 H3 Z" />
            <path d="M21 3 V10 H29" />
        </template>
        <template v-else-if="type === 'connector'">
            <circle cx="16" cy="12" r="9" />
        </template>
        <template v-else-if="type === 'note'">
            <path d="M3 3 H29 V21 H3 Z" stroke-dasharray="3 3" />
        </template>
        <template v-else-if="type === 'arrow'">
            <path d="M4 12 H26" />
            <path d="M20 6 L27 12 L20 18" />
        </template>
        <template v-else>
            <rect x="3" y="4" width="26" height="16" rx="2" />
        </template>
    </svg>
</template>
