<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { NModal, NIcon, NTag } from 'naive-ui';
import {
    StopwatchOutline,
    TimeOutline,
    LogInOutline,
    LogOutOutline,
    ChevronForwardOutline,
    CheckmarkCircleOutline,
} from '@vicons/ionicons5';
import EvidenceModal from '@/Pages/Attendance/Components/EvidenceModal.vue';
import {
    ATTENDANCE_ACTION_LABELS,
    ATTENDANCE_ACTION_SUBTITLES,
    allowedAttendanceActions,
    attendanceSteps,
} from '@/utils/attendance';

const page = usePage();

const widget = computed(() => page.props.attendance_widget || null);
const record = computed(() => widget.value?.record || null);
const settings = computed(() => widget.value?.settings || {
    breaks_enabled: true,
    require_photo: true,
    require_signature: true,
    require_location: true,
});
const schedule = computed(() => widget.value?.schedule || {
    start: '09:00',
    end: '18:00',
    late_tolerance_minutes: 10,
    early_leave_tolerance_minutes: 10,
});
const locations = computed(() => widget.value?.locations || []);
const canSelectLocation = computed(() => widget.value?.can_select_location === true);

// --- Reloj sincronizado con la hora del servidor ---
const nowTick = ref(Date.now());
const serverOffset = ref(0);
let clockTimer = null;

watch(
    () => widget.value?.server_now,
    (serverNow) => {
        if (serverNow) {
            serverOffset.value = new Date(serverNow).getTime() - Date.now();
        }
    },
    { immediate: true }
);

onMounted(() => {
    clockTimer = setInterval(() => {
        nowTick.value = Date.now();
    }, 1000);
});

onBeforeUnmount(() => {
    if (clockTimer) clearInterval(clockTimer);
});

const pad = (value) => String(value).padStart(2, '0');

const clockLabel = computed(() => {
    const date = new Date(nowTick.value + serverOffset.value);
    return `${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
});

// --- Acciones del día ---
const availableActions = computed(() => allowedAttendanceActions(record.value, settings.value));
const nextAction = computed(() => availableActions.value[0] || null);
const steps = computed(() => attendanceSteps(record.value, settings.value));
const completedSteps = computed(() => steps.value.filter((step) => step.done).length);
const totalSteps = computed(() => steps.value.length);

const progressPercentage = computed(() => {
    if (!totalSteps.value) return 0;
    return Math.round((completedSteps.value / totalSteps.value) * 100);
});

const progressDash = computed(() => `${progressPercentage.value} ${100 - progressPercentage.value}`);

const buttonLabel = computed(() => {
    if (nextAction.value) {
        return ATTENDANCE_ACTION_LABELS[nextAction.value];
    }

    if (record.value?.check_out_iso) {
        return 'Jornada finalizada';
    }

    return 'Registrar asistencia';
});

const daySummary = computed(() => {
    if (completedSteps.value === 0) return 'Aún no registras nada';
    if (completedSteps.value === totalSteps.value) return 'Jornada completa';
    return `${completedSteps.value} de ${totalSteps.value} registros completados`;
});

const isStepActionable = (step) => {
    return !step.done && availableActions.value.includes(step.key);
};

const stepIcon = (step) => {
    if (step.done) return CheckmarkCircleOutline;

    switch (step.key) {
        case 'check-in':
            return LogInOutline;
        case 'check-out':
            return LogOutOutline;
        default:
            return TimeOutline;
    }
};

// --- Modales ---
const showModal = ref(false);
const showEvidenceModal = ref(false);
const evidenceAction = ref('check-in');
const showSteps = ref(true);

const openEvidence = (action) => {
    if (!action) return;
    evidenceAction.value = action;
    showModal.value = false;
    showEvidenceModal.value = true;
};
</script>

<template>
    <div v-if="widget" class="flex items-center gap-2">
        <!-- Fecha (solo pantallas grandes) -->
        <div class="hidden xl:flex items-center gap-2 px-3 py-2 rounded-xl bg-white border border-gray-200 text-xs text-gray-500 whitespace-nowrap">
            <span class="w-2 h-2 rounded-full bg-green-500"></span>
            <span class="capitalize">{{ widget.date_label }}</span>
        </div>

        <!-- Botón principal -->
        <button
            type="button"
            class="group flex items-center gap-2 pl-1 pr-2 py-1 rounded-2xl bg-gradient-to-r from-indigo-600 to-violet-500 text-white shadow-sm hover:shadow-md transition-all focus:outline-none focus:ring-2 focus:ring-indigo-300"
            @click="showModal = true"
        >
            <span class="w-8 h-8 rounded-xl bg-white/15 flex items-center justify-center flex-shrink-0">
                <n-icon :component="StopwatchOutline" size="18" />
            </span>
            <span class="text-xs font-semibold whitespace-nowrap hidden sm:inline">
                {{ buttonLabel }}
            </span>
            <span class="text-[11px] font-mono font-semibold bg-white/15 rounded-lg px-2 py-1 whitespace-nowrap">
                {{ clockLabel }}
            </span>
        </button>

        <!-- Modal rápido de asistencia -->
        <n-modal
            v-model:show="showModal"
            preset="card"
            :bordered="false"
            style="width: 470px; max-width: 94vw;"
            :content-style="{ paddingTop: '8px' }"
        >
            <template #header>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                        <n-icon :component="StopwatchOutline" size="22" />
                    </div>
                    <div class="leading-tight">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.18em] text-gray-400">Asistencia</p>
                        <p class="text-base font-bold text-gray-800">Registrar asistencia</p>
                        <p class="text-xs text-gray-500 capitalize">{{ widget.date_label }}</p>
                    </div>
                </div>
            </template>

            <div class="space-y-3">
                <!-- Acción principal sugerida -->
                <button
                    v-if="nextAction"
                    type="button"
                    class="w-full flex items-center justify-between gap-3 rounded-2xl border-2 border-indigo-200 bg-gradient-to-r from-indigo-50 to-blue-50 px-3 py-3 hover:border-indigo-300 hover:shadow-sm transition-all text-left"
                    @click="openEvidence(nextAction)"
                >
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center flex-shrink-0">
                            <n-icon :component="stepIcon({ key: nextAction })" size="20" />
                        </div>
                        <div>
                            <p class="text-sm font-bold text-gray-800">{{ ATTENDANCE_ACTION_LABELS[nextAction] }}</p>
                            <p class="text-xs text-gray-500">{{ ATTENDANCE_ACTION_SUBTITLES[nextAction] }}</p>
                        </div>
                    </div>
                    <n-icon :component="ChevronForwardOutline" size="18" class="text-indigo-500" />
                </button>

                <div
                    v-else
                    class="flex items-center gap-3 rounded-2xl border border-green-200 bg-green-50 p-3"
                >
                    <n-icon :component="CheckmarkCircleOutline" size="22" class="text-green-600" />
                    <div>
                        <p class="text-sm font-bold text-green-800">Jornada finalizada</p>
                        <p class="text-xs text-green-700">Has completado todos los registros de hoy.</p>
                    </div>
                </div>

                <!-- Hora del servidor -->
                <div class="flex items-center gap-1.5 px-1 text-[11px] text-gray-500">
                    <n-icon :component="TimeOutline" class="text-gray-400" />
                    <span class="font-mono font-semibold text-gray-700">{{ clockLabel }}</span>
                    <span class="text-gray-400">hora del servidor</span>
                </div>

                <!-- Tu día -->
                <div class="rounded-2xl border border-gray-200 bg-gray-50/60 p-3">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <!-- Progreso circular -->
                            <div class="relative w-10 h-10 flex-shrink-0">
                                <svg viewBox="0 0 36 36" class="w-10 h-10 -rotate-90">
                                    <circle
                                        cx="18"
                                        cy="18"
                                        r="15.5"
                                        fill="none"
                                        stroke="#e5e7eb"
                                        stroke-width="3"
                                    />
                                    <circle
                                        cx="18"
                                        cy="18"
                                        r="15.5"
                                        fill="none"
                                        stroke="#4f46e5"
                                        stroke-width="3"
                                        stroke-linecap="round"
                                        pathLength="100"
                                        :stroke-dasharray="progressDash"
                                    />
                                </svg>
                                <span class="absolute inset-0 flex items-center justify-center text-[10px] font-bold text-gray-700">
                                    {{ completedSteps }}/{{ totalSteps }}
                                </span>
                            </div>
                            <div>
                                <p class="text-sm font-bold text-gray-800">Tu día</p>
                                <p class="text-xs text-gray-500">{{ daySummary }}</p>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="text-xs font-semibold text-indigo-600 hover:text-indigo-700"
                            @click="showSteps = !showSteps"
                        >
                            {{ showSteps ? 'Ocultar' : 'Mostrar' }}
                        </button>
                    </div>

                    <div v-show="showSteps" class="mt-3 divide-y divide-gray-200/70">
                        <button
                            v-for="step in steps"
                            :key="step.key"
                            type="button"
                            :disabled="!isStepActionable(step)"
                            class="w-full flex items-center justify-between gap-2 py-2.5 text-left transition-colors rounded-lg px-1"
                            :class="isStepActionable(step) ? 'hover:bg-indigo-50 cursor-pointer' : 'cursor-default'"
                            @click="isStepActionable(step) && openEvidence(step.key)"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span
                                    class="w-7 h-7 rounded-lg flex items-center justify-center flex-shrink-0"
                                    :class="step.done
                                        ? 'bg-green-100 text-green-600'
                                        : isStepActionable(step)
                                            ? 'bg-indigo-100 text-indigo-600'
                                            : 'bg-gray-100 text-gray-400'"
                                >
                                    <n-icon :component="stepIcon(step)" size="16" />
                                </span>
                                <span
                                    class="text-xs truncate"
                                    :class="step.done || isStepActionable(step) ? 'font-semibold text-gray-800' : 'text-gray-400'"
                                >
                                    {{ step.label }}
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5 flex-shrink-0">
                                <template v-if="step.done">
                                    <span class="text-xs font-mono font-semibold text-gray-700">{{ step.time }}</span>
                                    <n-icon :component="CheckmarkCircleOutline" size="15" class="text-green-500" />
                                </template>
                                <template v-else-if="isStepActionable(step)">
                                    <n-tag size="tiny" round :bordered="false" type="info">Registrar</n-tag>
                                    <n-icon :component="ChevronForwardOutline" size="14" class="text-indigo-500" />
                                </template>
                                <span v-else class="text-xs text-gray-400">—</span>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Pie de horario -->
                <div class="flex flex-wrap items-center justify-between gap-2 px-1 text-[11px] text-gray-500">
                    <div class="flex items-center gap-1.5">
                        <n-icon :component="TimeOutline" class="text-gray-400" />
                        Horario laboral {{ schedule.start }} - {{ schedule.end }}
                    </div>
                    <span v-if="settings.breaks_enabled" class="text-indigo-500 font-medium">
                        Break/comida opcional
                    </span>
                </div>
            </div>
        </n-modal>

        <EvidenceModal
            v-model:show="showEvidenceModal"
            :action="evidenceAction"
            :settings="settings"
            :schedule="schedule"
            :can-select-location="canSelectLocation"
            :locations="locations"
        />
    </div>
</template>
