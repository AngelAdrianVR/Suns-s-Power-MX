<script setup>
import { reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AttendanceLocationsManager from './Components/AttendanceLocationsManager.vue';
import { NButton, NIcon, NSwitch, NTag, NTimePicker, NInputNumber, createDiscreteApi } from 'naive-ui';
import { TimeOutline, SaveOutline, BusinessOutline } from '@vicons/ionicons5';

const props = defineProps({
    sections: { type: Array, default: () => [] },
    schedule: {
        type: Object,
        default: () => ({
            start: '09:00',
            end: '18:00',
            late_tolerance_minutes: 10,
            early_leave_tolerance_minutes: 10,
        }),
    },
    canManageLocations: { type: Boolean, default: false },
    locations: { type: Array, default: () => [] },
});

const { notification } = createDiscreteApi(['notification']);

const state = reactive({});

props.sections.forEach((section) => {
    (section.items || []).forEach((item) => {
        state[item.key] = Boolean(item.value);
    });
});

const scheduleForm = reactive({
    start: props.schedule?.start || '09:00',
    end: props.schedule?.end || '18:00',
    late_tolerance_minutes: Number(props.schedule?.late_tolerance_minutes ?? 10),
    early_leave_tolerance_minutes: Number(props.schedule?.early_leave_tolerance_minutes ?? 10),
});

watch(
    () => props.schedule,
    (value) => {
        if (!value) return;
        scheduleForm.start = value.start || '09:00';
        scheduleForm.end = value.end || '18:00';
        scheduleForm.late_tolerance_minutes = Number(value.late_tolerance_minutes ?? 10);
        scheduleForm.early_leave_tolerance_minutes = Number(value.early_leave_tolerance_minutes ?? 10);
    },
    { deep: true }
);

const saving = ref(false);

const HIDDEN_ITEM_KEYS = ['attendance.breaks_enabled'];
const SECRET_REVEAL_CLICKS = 5;

const sectionIconClicks = reactive({});
const revealedSections = reactive({});

const sectionItems = (section) => {
    if (revealedSections[section.key]) return section.items || [];
    return (section.items || []).filter((item) => !HIDDEN_ITEM_KEYS.includes(item.key));
};

const handleSectionIconClick = (sectionKey) => {
    sectionIconClicks[sectionKey] = (sectionIconClicks[sectionKey] || 0) + 1;

    if (sectionIconClicks[sectionKey] >= SECRET_REVEAL_CLICKS) {
        revealedSections[sectionKey] = true;
    }
};

const save = () => {
    if (!scheduleForm.start || !scheduleForm.end) {
        notification.warning({
            title: 'Jornada incompleta',
            content: 'Define la hora de inicio y la hora de fin de la jornada laboral.',
            duration: 3500,
        });
        return;
    }

    saving.value = true;

    router.put(route('settings.general.update'), {
        settings: { ...state },
        schedule: {
            start: scheduleForm.start,
            end: scheduleForm.end,
            late_tolerance_minutes: Number(scheduleForm.late_tolerance_minutes ?? 0),
            early_leave_tolerance_minutes: Number(scheduleForm.early_leave_tolerance_minutes ?? 0),
        },
    }, {
        preserveScroll: true,
        onSuccess: () => {
            notification.success({
                title: 'Configuración guardada',
                content: 'Los cambios se aplicaron correctamente.',
                duration: 3000,
            });
        },
        onError: () => {
            notification.error({
                title: 'Error',
                content: 'No se pudo guardar la configuración. Intenta nuevamente.',
                duration: 4000,
            });
        },
        onFinish: () => {
            saving.value = false;
        },
    });
};
</script>

<template>
    <AppLayout title="Configuraciones generales">
        <div class="space-y-5 py-1 max-w-5xl">
            <!-- Encabezado -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-blue-600">
                        Configuraciones
                    </p>
                    <h1 class="text-2xl font-bold text-gray-800">Configuraciones generales</h1>
                    <p class="text-sm text-gray-500">
                        Ajustes generales del sistema organizados por sección.
                    </p>
                </div>

                <n-button type="primary" :loading="saving" @click="save">
                    <template #icon><n-icon :component="SaveOutline" /></template>
                    Guardar cambios
                </n-button>
            </div>

            <!-- Secciones -->
            <div
                v-for="section in sections"
                :key="section.key"
                class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden"
            >
                <div class="flex items-center gap-3 px-5 py-4 border-b border-gray-100 bg-gray-50/60">
                    <button
                        type="button"
                        class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center cursor-default select-none focus:outline-none"
                        aria-label="Icono de sección"
                        @click="handleSectionIconClick(section.key)"
                    >
                        <n-icon :component="BusinessOutline" size="20" />
                    </button>
                    <div>
                        <h2 class="text-sm font-bold text-gray-800">{{ section.title }}</h2>
                        <p class="text-xs text-gray-500">{{ section.description }}</p>
                    </div>
                </div>

                <div class="divide-y divide-gray-100">
                    <div
                        v-for="item in sectionItems(section)"
                        :key="item.key"
                        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 px-5 py-4"
                    >
                        <div class="pr-4">
                            <div class="flex items-center gap-2 flex-wrap">
                                <p class="text-sm font-semibold text-gray-800">{{ item.label }}</p>
                                <n-tag
                                    size="tiny"
                                    round
                                    :bordered="false"
                                    :type="state[item.key] ? 'success' : 'default'"
                                >
                                    {{ state[item.key] ? 'Activo' : 'Inactivo' }}
                                </n-tag>
                            </div>
                            <p class="text-xs text-gray-500 mt-1 max-w-2xl">{{ item.description }}</p>
                        </div>

                        <n-switch v-model:value="state[item.key]" size="large" />
                    </div>
                </div>

                <div
                    v-if="section.key === 'human_resources'"
                    class="px-5 py-4 bg-blue-50/30 border-t border-blue-100 space-y-3"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-gray-800">Jornada laboral</p>
                            <p class="text-xs text-gray-500">
                                La misma jornada y tolerancias aplican a todos los usuarios del sistema.
                            </p>
                        </div>
                        <n-tag size="tiny" round :bordered="false" type="info">Aplica a todos</n-tag>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                                Hora de inicio
                            </label>
                            <n-time-picker
                                v-model:formatted-value="scheduleForm.start"
                                value-format="HH:mm"
                                format="HH:mm"
                                :clearable="false"
                                class="w-full"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                                Hora de fin
                            </label>
                            <n-time-picker
                                v-model:formatted-value="scheduleForm.end"
                                value-format="HH:mm"
                                format="HH:mm"
                                :clearable="false"
                                class="w-full"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                                Tolerancia de entrada (min)
                            </label>
                            <n-input-number
                                v-model:value="scheduleForm.late_tolerance_minutes"
                                :min="0"
                                :max="720"
                                :step="1"
                                class="w-full"
                            />
                            <p class="text-[11px] text-gray-400 mt-1">0 = sin tolerancia</p>
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                                Tolerancia salida anticipada (min)
                            </label>
                            <n-input-number
                                v-model:value="scheduleForm.early_leave_tolerance_minutes"
                                :min="0"
                                :max="720"
                                :step="1"
                                class="w-full"
                            />
                            <p class="text-[11px] text-gray-400 mt-1">0 = sin tolerancia</p>
                        </div>
                    </div>
                </div>

                <AttendanceLocationsManager
                    v-if="section.key === 'human_resources' && props.canManageLocations"
                    :locations="props.locations"
                />

                <div
                    v-if="section.key === 'human_resources'"
                    class="flex flex-wrap items-center gap-x-2 gap-y-1 px-5 py-3 bg-blue-50/40 border-t border-blue-100 text-xs text-blue-800"
                >
                    <n-icon :component="TimeOutline" />
                    Horario laboral configurado: <strong>{{ scheduleForm.start || '—' }} - {{ scheduleForm.end || '—' }}</strong>
                    <span class="text-blue-600/70">
                        · Tolerancia entrada {{ scheduleForm.late_tolerance_minutes ?? 0 }} min
                        · Tolerancia salida anticipada {{ scheduleForm.early_leave_tolerance_minutes ?? 0 }} min
                    </span>
                </div>
            </div>

            <div class="flex justify-end">
                <n-button type="primary" :loading="saving" @click="save">
                    <template #icon><n-icon :component="SaveOutline" /></template>
                    Guardar cambios
                </n-button>
            </div>
        </div>
    </AppLayout>
</template>
