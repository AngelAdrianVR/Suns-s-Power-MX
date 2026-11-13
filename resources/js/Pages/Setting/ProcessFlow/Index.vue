<script setup>
import { ref, computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { NTabs, NTabPane, NButton, NIcon } from 'naive-ui';
import { PrintOutline, ListOutline, GitNetworkOutline } from '@vicons/ionicons5';
import FlowSymbol from './Partials/FlowSymbol.vue';
import FlowNode from './Partials/FlowNode.vue';
import {
    ROLE_META,
    SYMBOLS,
    processPhases,
    flowStages,
    exceptionStage,
} from './processFlowData';

const activeTab = ref('texto');

const roleList = computed(() => Object.entries(ROLE_META).map(([key, meta]) => ({ key, ...meta })));
const roleOf = (key) => ROLE_META[key] || ROLE_META.sistema;

const stages = computed(() => [...flowStages, exceptionStage]);

const handlePrint = () => window.print();
</script>

<template>
    <AppLayout title="Diagrama de procesos">
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 w-full">
                <div>
                    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                        Diagrama de procesos
                    </h2>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Flujo operativo completo: visita técnica, orden de servicio, tareas, administración, cobranza y postventa.
                    </p>
                </div>
                <n-button size="small" secondary round type="primary" @click="handlePrint">
                    <template #icon><n-icon><PrintOutline /></n-icon></template>
                    Imprimir
                </n-button>
            </div>
        </template>

        <div class="max-w-6xl mx-auto space-y-4 pb-10">
            <!-- Leyenda de roles -->
            <section class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
                <div class="flex items-center gap-2 mb-3">
                    <div class="w-2 h-2 rounded-full bg-blue-500"></div>
                    <h3 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Roles responsables</h3>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span
                        v-for="role in roleList"
                        :key="role.key"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold ring-1"
                        :class="role.badge"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" :class="role.bar"></span>
                        {{ role.label }}
                    </span>
                </div>
            </section>

            <n-tabs v-model:value="activeTab" type="line" animated size="small">
                <!-- ============================ VISTA TEXTO ============================ -->
                <n-tab-pane name="texto">
                    <template #tab>
                        <span class="inline-flex items-center gap-1.5">
                            <n-icon size="16"><ListOutline /></n-icon> Paso a paso
                        </span>
                    </template>

                    <div class="space-y-4 pt-2">
                        <div
                            v-for="phase in processPhases"
                            :key="phase.id"
                            class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden"
                        >
                            <!-- Encabezado de la fase -->
                            <div class="flex items-start gap-3 p-4 border-b border-gray-100 bg-gray-50/60">
                                <div class="w-8 h-8 shrink-0 rounded-full bg-blue-600 text-white text-sm font-black flex items-center justify-center">
                                    {{ phase.number }}
                                </div>
                                <div class="min-w-0">
                                    <h3 class="font-bold text-gray-800 text-sm sm:text-base leading-snug">{{ phase.title }}</h3>
                                    <p class="text-[11px] sm:text-xs text-gray-500 mt-0.5">{{ phase.goal }}</p>
                                    <div class="flex flex-wrap gap-1.5 mt-2">
                                        <span
                                            v-for="roleKey in phase.roles"
                                            :key="roleKey"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide ring-1"
                                            :class="roleOf(roleKey).badge"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full" :class="roleOf(roleKey).bar"></span>
                                            {{ roleOf(roleKey).label }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Pasos -->
                            <ol class="p-4 space-y-3">
                                <li
                                    v-for="(step, index) in phase.steps"
                                    :key="step.title"
                                    class="flex gap-3"
                                >
                                    <div class="flex flex-col items-center pt-0.5">
                                        <span class="w-5 h-5 shrink-0 rounded-full bg-blue-50 text-blue-600 text-[10px] font-black flex items-center justify-center ring-1 ring-blue-100">
                                            {{ index + 1 }}
                                        </span>
                                        <span
                                            v-if="index < phase.steps.length - 1"
                                            class="flex-1 w-px bg-gray-200 my-1"
                                        ></span>
                                    </div>
                                    <div class="min-w-0 pb-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <p class="text-[13px] font-bold text-gray-800">{{ step.title }}</p>
                                            <span
                                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wide ring-1"
                                                :class="roleOf(step.role).badge"
                                            >{{ roleOf(step.role).label }}</span>
                                        </div>
                                        <p class="text-[11px] sm:text-xs text-gray-500 leading-relaxed mt-0.5">{{ step.desc }}</p>
                                        <p v-if="step.system" class="text-[10px] text-gray-400 mt-1">
                                            <span class="font-semibold text-gray-500">Registro:</span> {{ step.system }}
                                        </p>
                                    </div>
                                </li>
                            </ol>

                            <!-- Ramificaciones -->
                            <div v-if="phase.branches?.length" class="px-4 pb-4 space-y-3">
                                <div
                                    v-for="branch in phase.branches"
                                    :key="branch.condition"
                                    class="rounded-xl border border-amber-100 bg-amber-50/50 p-3"
                                >
                                    <div class="flex items-center gap-2 text-amber-700">
                                        <FlowSymbol type="decision" />
                                        <p class="text-xs font-bold">{{ branch.condition }}</p>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mt-2">
                                        <div class="bg-white rounded-lg border border-emerald-100 p-2">
                                            <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-black uppercase text-emerald-700 bg-emerald-50 ring-1 ring-emerald-200">Sí</span>
                                            <p class="text-[11px] text-gray-600 mt-1 leading-relaxed">{{ branch.yes }}</p>
                                        </div>
                                        <div class="bg-white rounded-lg border border-red-100 p-2">
                                            <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-black uppercase text-red-600 bg-red-50 ring-1 ring-red-200">No</span>
                                            <p class="text-[11px] text-gray-600 mt-1 leading-relaxed">{{ branch.no }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </n-tab-pane>

                <!-- ============================ VISTA DIAGRAMA ============================ -->
                <n-tab-pane name="diagrama">
                    <template #tab>
                        <span class="inline-flex items-center gap-1.5">
                            <n-icon size="16"><GitNetworkOutline /></n-icon> Diagrama
                        </span>
                    </template>

                    <div class="space-y-4 pt-2">
                        <!-- Simbología -->
                        <section class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
                            <div class="flex items-center gap-2 mb-3">
                                <div class="w-2 h-2 rounded-full bg-amber-500"></div>
                                <h3 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Simbología</h3>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                <div
                                    v-for="symbol in SYMBOLS"
                                    :key="symbol.type"
                                    class="flex items-start gap-2 rounded-lg border border-gray-100 bg-gray-50/60 px-2.5 py-2"
                                >
                                    <span class="text-gray-500 mt-0.5">
                                        <FlowSymbol :type="symbol.type" />
                                    </span>
                                    <div>
                                        <p class="text-[11px] font-bold text-gray-700">{{ symbol.label }}</p>
                                        <p class="text-[10px] text-gray-500 leading-snug">{{ symbol.meaning }}</p>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Fases del diagrama -->
                        <section
                            v-for="(stage, index) in stages"
                            :key="stage.id"
                            class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-6"
                        >
                            <header class="flex flex-wrap items-start justify-between gap-2 border-b border-gray-100 pb-3 mb-5">
                                <div class="flex items-start gap-3">
                                    <div class="w-7 h-7 shrink-0 rounded-full bg-gray-800 text-white text-[11px] font-black flex items-center justify-center">
                                        {{ index + 1 }}
                                    </div>
                                    <div>
                                        <h3 class="font-bold text-gray-800 text-sm sm:text-base leading-snug">{{ stage.title }}</h3>
                                        <p class="text-[11px] text-gray-400">{{ stage.subtitle }}</p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <span
                                        v-for="roleKey in stage.roles"
                                        :key="roleKey"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wide ring-1"
                                        :class="roleOf(roleKey).badge"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full" :class="roleOf(roleKey).bar"></span>
                                        {{ roleOf(roleKey).label }}
                                    </span>
                                </div>
                            </header>

                            <div class="flex justify-center">
                                <FlowNode :node="stage.root" />
                            </div>
                        </section>
                    </div>
                </n-tab-pane>
            </n-tabs>
        </div>
    </AppLayout>
</template>
