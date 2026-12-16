<script setup>
import { computed } from 'vue';
import FlowSymbol from './FlowSymbol.vue';
import { ROLE_META } from '../processFlowData';

const props = defineProps({
    node: { type: Object, required: true },
});

const CARD_BY_TYPE = {
    start: 'bg-gray-50 border-gray-300',
    end: 'bg-gray-50 border-gray-300',
    process: 'bg-white border-gray-200',
    decision: 'bg-amber-50/70 border-amber-300',
    document: 'bg-slate-50 border-slate-300',
    connector: 'bg-indigo-50/60 border-indigo-200',
    note: 'bg-gray-50 border-dashed border-gray-300',
};

const ICON_BY_TYPE = {
    start: 'text-gray-500',
    end: 'text-gray-500',
    process: 'text-blue-500',
    decision: 'text-amber-500',
    document: 'text-slate-500',
    connector: 'text-indigo-500',
    note: 'text-gray-400',
};

const TONE_BY_BRANCH = {
    yes: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    no: 'bg-red-50 text-red-600 ring-red-200',
    warn: 'bg-amber-50 text-amber-700 ring-amber-200',
};

const cardClass = computed(() => CARD_BY_TYPE[props.node.type] || CARD_BY_TYPE.process);
const iconClass = computed(() => ICON_BY_TYPE[props.node.type] || ICON_BY_TYPE.process);
const roleMeta = computed(() => ROLE_META[props.node.role] || null);
const hasBranches = computed(() => Array.isArray(props.node.branches) && props.node.branches.length > 0);

const branchGridClass = computed(() => {
    const count = props.node.branches?.length || 0;
    if (count >= 4) return 'grid-cols-1 md:grid-cols-2 xl:grid-cols-4';
    if (count === 3) return 'grid-cols-1 md:grid-cols-3';
    return 'grid-cols-1 md:grid-cols-2';
});

const branchBarClass = computed(() => {
    const count = props.node.branches?.length || 0;
    if (count >= 4) return 'left-[12.5%] right-[12.5%]';
    if (count === 3) return 'left-[16.666%] right-[16.666%]';
    return 'left-1/4 right-1/4';
});
</script>

<template>
    <div class="flex flex-col items-center w-full">
        <!-- Nodo -->
        <div class="w-full max-w-sm rounded-xl border px-3 py-2.5 shadow-sm" :class="cardClass">
            <div class="flex items-start gap-2">
                <span :class="iconClass">
                    <FlowSymbol :type="node.type" />
                </span>
                <div class="min-w-0">
                    <p class="text-[13px] font-bold text-gray-800 leading-snug">{{ node.title }}</p>
                    <p v-if="node.desc" class="text-[11px] text-gray-500 leading-snug mt-0.5">{{ node.desc }}</p>
                    <span
                        v-if="roleMeta"
                        class="inline-flex items-center gap-1 mt-1.5 px-1.5 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wide ring-1"
                        :class="roleMeta.badge"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" :class="roleMeta.bar"></span>
                        {{ roleMeta.label }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Flecha al siguiente nodo o a las ramas -->
        <div v-if="hasBranches || node.next" class="flex flex-col items-center">
            <div class="w-px h-4 bg-gray-300"></div>
            <svg viewBox="0 0 10 6" class="w-2.5 h-1.5 text-gray-400" fill="currentColor" aria-hidden="true">
                <path d="M0 0 L5 6 L10 0 Z" />
            </svg>
        </div>

        <!-- Ramificaciones -->
        <template v-if="hasBranches">
            <div class="relative w-full">
                <div class="hidden md:block absolute top-0 h-px bg-gray-300" :class="branchBarClass"></div>
                <div class="grid w-full gap-x-4 gap-y-5 items-start" :class="branchGridClass">
                    <div v-for="branch in node.branches" :key="branch.label" class="flex flex-col items-center w-full">
                        <div class="hidden md:block w-px h-3 bg-gray-300"></div>
                        <span
                            class="px-2 py-0.5 rounded-full text-[10px] font-bold ring-1 whitespace-nowrap"
                            :class="TONE_BY_BRANCH[branch.tone] || TONE_BY_BRANCH.yes"
                        >{{ branch.label }}</span>
                        <div class="w-px h-3 bg-gray-300"></div>
                        <FlowNode :node="branch.node" />
                    </div>
                </div>
            </div>

            <!-- Reencuentro de las ramas y continuación -->
            <template v-if="node.next">
                <div class="flex flex-col items-center my-1">
                    <div class="w-px h-3 bg-gray-200"></div>
                    <span class="text-[8px] uppercase tracking-wider text-gray-400">continúa</span>
                    <div class="w-px h-3 bg-gray-300"></div>
                </div>
                <FlowNode :node="node.next" />
            </template>
        </template>

        <!-- Flujo lineal -->
        <template v-else-if="node.next">
            <FlowNode :node="node.next" />
        </template>
    </div>
</template>
