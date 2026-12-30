<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount, h } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import EvidenceModal from './Components/EvidenceModal.vue';
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';
import {
    NButton,
    NIcon,
    NSelect,
    NDatePicker,
    NDataTable,
    NTag,
    NAvatar,
    NPagination,
    NModal,
    NEmpty,
    createDiscreteApi,
} from 'naive-ui';
import {
    ATTENDANCE_ACTION_LABELS,
    allowedAttendanceActions,
} from '@/utils/attendance';
import {
    TimeOutline,
    LocationOutline,
    CameraOutline,
    CreateOutline,
    DocumentTextOutline,
    DownloadOutline,
    RefreshOutline,
    CheckmarkCircleOutline,
    AlertCircleOutline,
    PersonOutline,
    CalendarOutline,
    MapOutline,
    LogInOutline,
    LogOutOutline,
} from '@vicons/ionicons5';

const props = defineProps({
    today: { type: Object, default: null },
    myRecords: { type: Array, default: () => [] },
    records: { type: Object, default: null },
    filters: { type: Object, default: () => ({}) },
    collaborators: { type: Array, default: () => [] },
    stats: { type: Object, default: null },
    schedule: { type: Object, default: () => ({ start: '09:00', end: '18:00', late_tolerance_minutes: 10 }) },
    settings: {
        type: Object,
        default: () => ({
            breaks_enabled: true,
            require_photo: true,
            require_signature: true,
            require_location: true,
        }),
    },
    serverNow: { type: String, default: () => new Date().toISOString() },
    canClock: { type: Boolean, default: false },
    canViewPanel: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    canExport: { type: Boolean, default: false },
    canSelectLocation: { type: Boolean, default: false },
    locations: { type: Array, default: () => [] },
    incidentOptions: { type: Array, default: () => [] },
});

const { notification } = createDiscreteApi(['notification']);

const pad = (value) => String(value).padStart(2, '0');

// --- Reloj sincronizado con la hora del servidor ---
const nowTick = ref(Date.now());
const serverOffset = new Date(props.serverNow).getTime() - Date.now();
const serverNow = computed(() => new Date(nowTick.value + serverOffset));
let clockTimer = null;

onMounted(() => {
    clockTimer = setInterval(() => {
        nowTick.value = Date.now();
    }, 1000);
});

onBeforeUnmount(() => {
    if (clockTimer) clearInterval(clockTimer);
});

const clockLabel = computed(() => {
    const date = serverNow.value;
    return `${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
});

const dateLabel = computed(() => {
    const text = serverNow.value.toLocaleDateString('es-MX', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
    return text.charAt(0).toUpperCase() + text.slice(1);
});

const elapsedLabel = computed(() => {
    if (!props.today || props.today.status !== 'en_jornada' || !props.today.check_in_iso) return null;

    const seconds = Math.max(
        0,
        Math.floor((serverNow.value.getTime() - new Date(props.today.check_in_iso).getTime()) / 1000)
    );
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const secs = seconds % 60;

    return `${pad(hours)}:${pad(minutes)}:${pad(secs)}`;
});

const breakElapsedLabel = computed(() => {
    if (!props.today || props.today.status !== 'en_break' || !props.today.break_start_iso) return null;

    const seconds = Math.max(
        0,
        Math.floor((serverNow.value.getTime() - new Date(props.today.break_start_iso).getTime()) / 1000)
    );
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const secs = seconds % 60;

    return `${pad(hours)}:${pad(minutes)}:${pad(secs)}`;
});

const evidenceHint = computed(() => {
    const items = [];
    if (props.settings?.require_photo !== false) items.push('fotografía');
    if (props.settings?.require_location !== false) items.push('ubicación');
    if (props.settings?.require_signature !== false) items.push('firma');

    if (items.length === 0) return 'Presiona el botón para iniciar tu jornada.';
    if (items.length === 1) return `Captura tu ${items[0]} para iniciar tu jornada.`;
    return `Captura tu ${items.slice(0, -1).join(', ')} y ${items[items.length - 1]} para iniciar tu jornada.`;
});

// --- Modal de evidencia (entrada, break o salida) ---
const showEvidenceModal = ref(false);
const evidenceAction = ref('check-in');
const evidenceTargetUser = ref(null);

const allowedActions = computed(() => allowedAttendanceActions(props.today, props.settings));

const actionButtonType = (action) => {
    switch (action) {
        case 'check-in':
            return 'success';
        case 'break-start':
            return 'warning';
        case 'break-end':
            return 'info';
        default:
            return 'primary';
    }
};

const actionIcon = (action) => {
    switch (action) {
        case 'check-in':
            return LogInOutline;
        case 'check-out':
            return LogOutOutline;
        default:
            return TimeOutline;
    }
};

const openEvidenceModal = (action, target = null) => {
    evidenceAction.value = action;
    evidenceTargetUser.value = target;
    showEvidenceModal.value = true;
};

// --- Gestión de asistencia de terceros (permiso attendance.manage) ---
const showManageModal = ref(false);
const manageForm = reactive({ collaborator_id: null, action: null });

const manageActions = computed(() => {
    const actions = ['check-in'];

    if (props.settings?.breaks_enabled !== false) {
        actions.push('break-start', 'break-end');
    }

    actions.push('check-out');

    return actions.map((action) => ({
        value: action,
        label: ATTENDANCE_ACTION_LABELS[action],
    }));
});

const openManageModal = () => {
    manageForm.collaborator_id = null;
    manageForm.action = null;
    showManageModal.value = true;
};

const continueManage = () => {
    if (!manageForm.collaborator_id || !manageForm.action) {
        notification.warning({
            title: 'Datos incompletos',
            content: 'Selecciona un colaborador y la acción a registrar.',
            duration: 3000,
        });
        return;
    }

    const collaborator = props.collaborators.find((item) => item.value === manageForm.collaborator_id);
    if (!collaborator) return;

    showManageModal.value = false;
    openEvidenceModal(manageForm.action, { id: collaborator.value, name: collaborator.label });
};

// --- Filtros del panel de RR. HH. ---
const toDateInput = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const startOfCurrentWeek = () => {
    const today = new Date();
    const day = today.getDay();
    const daysFromMonday = day === 0 ? -6 : 1 - day;
    return new Date(today.getFullYear(), today.getMonth(), today.getDate() + daysFromMonday);
};
const defaultDateFrom = () => toDateInput(startOfCurrentWeek());
const defaultDateTo = () => {
    const monday = startOfCurrentWeek();
    return toDateInput(new Date(monday.getFullYear(), monday.getMonth(), monday.getDate() + 5));
};

const filters = reactive({
    collaborator_id: props.filters.collaborator_id ?? null,
    date_from: props.filters.date_from ?? defaultDateFrom(),
    date_to: props.filters.date_to ?? defaultDateTo(),
    incident: props.filters.incident ?? null,
});

const dateRange = ref(
    filters.date_from && filters.date_to ? [filters.date_from, filters.date_to] : null
);

const cleanFilters = () => {
    const params = {};

    if (filters.collaborator_id) params.collaborator_id = filters.collaborator_id;
    if (filters.date_from) params.date_from = filters.date_from;
    if (filters.date_to) params.date_to = filters.date_to;
    if (filters.incident) params.incident = filters.incident;

    return params;
};

const applyFilters = (extra = {}) => {
    router.get(route('attendance.index'), { ...cleanFilters(), ...extra }, {
        preserveState: true,
        replace: true,
        preserveScroll: true,
    });
};

const onCollaboratorChange = (value) => {
    filters.collaborator_id = value;
    applyFilters();
};

const onIncidentChange = (value) => {
    filters.incident = value;
    applyFilters();
};

const onDateRangeUpdate = (value) => {
    if (Array.isArray(value) && value.length === 2) {
        filters.date_from = value[0];
        filters.date_to = value[1];
    } else {
        filters.date_from = defaultDateFrom();
        filters.date_to = defaultDateTo();
        dateRange.value = [filters.date_from, filters.date_to];
    }
    applyFilters();
};

const clearFilters = () => {
    filters.collaborator_id = null;
    filters.incident = null;
    filters.date_from = defaultDateFrom();
    filters.date_to = defaultDateTo();
    dateRange.value = [filters.date_from, filters.date_to];
    applyFilters();
};

const goToPage = (page) => {
    applyFilters({ page });
};

const exportReport = (format) => {
    const routeName = format === 'excel' ? 'attendance.export.excel' : 'attendance.export.pdf';
    window.open(route(routeName, cleanFilters()), '_blank');
};

// --- Detalle de registro ---
const showDetailModal = ref(false);
const selectedRecord = ref(null);

const openDetail = (record) => {
    selectedRecord.value = record;
    showDetailModal.value = true;
};

const statusTagType = (status) => {
    switch (status) {
        case 'en_jornada':
            return 'info';
        case 'en_break':
            return 'warning';
        case 'completada':
            return 'success';
        case 'sin_salida':
            return 'error';
        default:
            return 'default';
    }
};

// --- Columnas de la tabla de RR. HH. ---
const columns = computed(() => [
    {
        title: 'Colaborador',
        key: 'user',
        minWidth: 190,
        render: (row) => h('div', { class: 'flex items-center gap-2' }, [
            h(NAvatar, { round: true, size: 'small', src: row.user?.photo }),
            h('span', { class: 'font-medium text-gray-800 text-sm' }, row.user?.name || '—'),
        ]),
    },
    {
        title: 'Fecha',
        key: 'work_date',
        width: 105,
    },
    {
        title: 'Entrada',
        key: 'check_in_at',
        width: 110,
        render: (row) => h('div', { class: 'flex flex-col gap-1 items-start' }, [
            h('span', { class: 'font-medium text-gray-800' }, row.check_in_at || '—'),
            row.is_late
                ? h(NTag, { type: 'warning', size: 'small', bordered: false }, { default: () => 'Retardo' })
                : null,
        ]),
    },
    {
        title: 'Salida',
        key: 'check_out_at',
        width: 115,
        render: (row) => h('div', { class: 'flex flex-col gap-1 items-start' }, [
            h('span', { class: 'font-medium text-gray-800' }, row.check_out_at || '—'),
            row.left_early
                ? h(NTag, { type: 'error', size: 'small', bordered: false }, { default: () => 'Anticipada' })
                : null,
        ]),
    },
    {
        title: 'Jornada',
        key: 'worked_label',
        width: 130,
        render: (row) => h('div', { class: 'flex flex-col' }, [
            h('span', { class: 'font-medium text-gray-800' }, row.worked_label || (row.status === 'en_jornada' ? 'En curso' : '—')),
            row.overtime_label
                ? h('span', { class: 'text-[11px] text-blue-600' }, `+${row.overtime_label} extra`)
                : null,
        ]),
    },
    {
        title: 'Incidencias',
        key: 'incidents',
        minWidth: 180,
        render: (row) => {
            if (!row.incidents || row.incidents.length === 0) {
                return h(NTag, { type: 'success', size: 'small', bordered: false }, { default: () => 'Sin incidencia' });
            }

            return h(
                'div',
                { class: 'flex flex-wrap gap-1' },
                row.incidents.map((incident) =>
                    h(NTag, { type: 'warning', size: 'small', bordered: false }, { default: () => incident })
                )
            );
        },
    },
    {
        title: 'Evidencia',
        key: 'evidence',
        width: 100,
        render: (row) => h(
            NButton,
            { size: 'tiny', secondary: true, onClick: () => openDetail(row) },
            { default: () => 'Ver' }
        ),
    },
]);

const selectedIncidentLabel = computed(() => {
    return props.incidentOptions.find((option) => option.value === filters.incident)?.label || 'Todos';
});
</script>

<template>
    <AppLayout title="Asistencias">
        <div class="space-y-5 py-1">
            <!-- Encabezado -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-blue-600">
                        Recursos Humanos
                    </p>
                    <h1 class="text-2xl font-bold text-gray-800">Asistencias y control de jornada</h1>
                    <p class="text-sm text-gray-500">
                        Registro de entrada, salida y jornada laboral con evidencia verificable · Preparado para normativa 2027
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-2 px-3 py-2 rounded-xl bg-white border border-gray-100 shadow-sm text-xs text-gray-600">
                        <n-icon :component="TimeOutline" class="text-blue-500" />
                        <span class="font-semibold text-gray-800">{{ clockLabel }}</span>
                        <span class="text-gray-400">·</span>
                        <span>{{ dateLabel }}</span>
                    </div>
                    <div class="flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-gray-100 shadow-sm text-xs text-gray-600">
                        <n-icon :component="CalendarOutline" class="text-blue-500" />
                        Jornada {{ schedule.start }} - {{ schedule.end }}
                    </div>
                </div>
            </div>

            <!-- Mi jornada -->
            <div v-if="canClock" class="grid grid-cols-1 xl:grid-cols-3 gap-4">
                <div class="xl:col-span-2 bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div class="space-y-1">
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-400 flex items-center gap-1">
                                Mi jornada de hoy
                                <PermissionTooltip permission="attendance.clock" placement="top" :size="11" />
                            </p>

                            <template v-if="!today">
                                <h2 class="text-xl font-bold text-gray-800">Sin registro de entrada</h2>
                                <p class="text-sm text-gray-500">
                                    {{ evidenceHint }}
                                </p>
                            </template>

                            <template v-else-if="today.status === 'en_jornada'">
                                <h2 class="text-xl font-bold text-gray-800">
                                    Jornada en curso
                                    <span class="ml-2 font-mono text-blue-600">{{ elapsedLabel }}</span>
                                </h2>
                                <p class="text-sm text-gray-500">
                                    Entrada registrada a las {{ today.check_in_at }}
                                    <span v-if="today.is_late" class="text-amber-600 font-medium">· Retardo</span>
                                </p>
                            </template>

                            <template v-else-if="today.status === 'en_break'">
                                <h2 class="text-xl font-bold text-gray-800">
                                    En break / comida
                                    <span class="ml-2 font-mono text-amber-600">{{ breakElapsedLabel }}</span>
                                </h2>
                                <p class="text-sm text-gray-500">
                                    Entrada {{ today.check_in_at }} · Break iniciado a las {{ today.break_start_at }}
                                </p>
                            </template>

                            <template v-else>
                                <h2 class="text-xl font-bold text-gray-800">
                                    Jornada completada
                                    <span class="ml-2 text-green-600">{{ today.worked_label || '—' }}</span>
                                </h2>
                                <p class="text-sm text-gray-500">
                                    Entrada {{ today.check_in_at }} · Salida {{ today.check_out_at }}
                                    <span v-if="today.break_label">· Break {{ today.break_label }}</span>
                                    <span v-if="today.overtime_label" class="text-blue-600">· +{{ today.overtime_label }} extra</span>
                                    <span v-if="today.is_late" class="text-amber-600">· Retardo</span>
                                    <span v-if="today.left_early" class="text-red-500">· Salida anticipada</span>
                                </p>
                            </template>
                        </div>

                        <div class="flex flex-col sm:items-end gap-2">
                            <n-tag
                                v-if="today"
                                :type="statusTagType(today.status)"
                                round
                                :bordered="false"
                            >
                                {{ today.status_label }}
                            </n-tag>

                            <div class="flex flex-wrap gap-2">
                                <n-button
                                    v-for="action in allowedActions"
                                    :key="action"
                                    :type="actionButtonType(action)"
                                    size="large"
                                    @click="openEvidenceModal(action)"
                                >
                                    <template #icon><n-icon :component="actionIcon(action)" /></template>
                                    {{ ATTENDANCE_ACTION_LABELS[action] }}
                                </n-button>

                                <n-button
                                    v-if="today && allowedActions.length === 0"
                                    size="large"
                                    secondary
                                    disabled
                                >
                                    <template #icon><n-icon :component="CheckmarkCircleOutline" /></template>
                                    Jornada finalizada
                                </n-button>

                                <n-button
                                    v-if="today"
                                    size="large"
                                    secondary
                                    @click="openDetail(today)"
                                >
                                    Ver evidencia
                                </n-button>
                            </div>
                        </div>
                    </div>

                    <!-- Resumen de evidencia de hoy (solo evidencias habilitadas) -->
                    <div
                        v-if="(settings?.require_photo !== false) || (settings?.require_location !== false) || (settings?.require_signature !== false) || settings?.breaks_enabled"
                        class="mt-4 pt-4 border-t border-gray-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 text-xs text-gray-600"
                    >
                        <div v-if="settings?.require_photo !== false" class="flex items-center gap-2">
                            <n-icon :component="CameraOutline" :class="today?.evidence?.check_in_photo ? 'text-green-500' : 'text-gray-300'" />
                            Fotografía {{ today?.evidence?.check_in_photo ? 'capturada' : 'pendiente' }}
                        </div>
                        <div v-if="settings?.require_location !== false" class="flex items-center gap-2">
                            <n-icon :component="LocationOutline" :class="today?.check_in_location ? 'text-green-500' : 'text-gray-300'" />
                            Geolocalización {{ today?.check_in_location ? 'registrada' : 'pendiente' }}
                        </div>
                        <div v-if="settings?.require_signature !== false" class="flex items-center gap-2">
                            <n-icon :component="CreateOutline" :class="today?.evidence?.check_in_signature ? 'text-green-500' : 'text-gray-300'" />
                            Firma digital {{ today?.evidence?.check_in_signature ? 'capturada' : 'pendiente' }}
                        </div>
                        <div v-if="settings?.breaks_enabled" class="flex items-center gap-2">
                            <n-icon :component="TimeOutline" :class="today?.break_start_iso ? 'text-green-500' : 'text-gray-300'" />
                            Break {{ today?.break_end_iso ? `completado (${today.break_label})` : today?.break_start_iso ? 'en curso' : 'no registrado' }}
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
                    <div class="flex items-center justify-between mb-3">
                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Mis últimos registros</p>
                        <n-icon :component="DocumentTextOutline" class="text-gray-300" />
                    </div>

                    <div v-if="myRecords.length === 0" class="text-sm text-gray-400 py-6 text-center">
                        Aún no tienes registros de asistencia.
                    </div>

                    <div v-else class="space-y-2 max-h-64 overflow-y-auto pr-1">
                        <button
                            v-for="record in myRecords"
                            :key="record.id"
                            type="button"
                            class="w-full text-left rounded-xl border border-gray-100 hover:border-blue-200 hover:bg-blue-50/40 transition-colors px-3 py-2"
                            @click="openDetail(record)"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-gray-800">{{ record.work_date }}</span>
                                <n-tag :type="statusTagType(record.status)" size="tiny" :bordered="false">
                                    {{ record.status_label }}
                                </n-tag>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] text-gray-500">
                                <span>Entrada {{ record.check_in_at || '—' }}</span>
                                <span>Salida {{ record.check_out_at || '—' }}</span>
                                <span v-if="record.worked_label" class="text-gray-700 font-medium">{{ record.worked_label }}</span>
                            </div>
                            <div v-if="record.incidents && record.incidents.length" class="mt-1 flex flex-wrap gap-1">
                                <n-tag
                                    v-for="incident in record.incidents"
                                    :key="incident"
                                    type="warning"
                                    size="tiny"
                                    :bordered="false"
                                >
                                    {{ incident }}
                                </n-tag>
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Panel de RR. HH. -->
            <template v-if="canViewPanel && records">
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-4">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-bold text-gray-800 flex items-center gap-1.5">
                                Panel de RR. HH.
                                <PermissionTooltip
                                    permission="attendance.index"
                                    message="Requiere permiso: attendance.index o attendance.manage"
                                    placement="top"
                                    :size="12"
                                />
                            </h2>
                            <p class="text-xs text-gray-500">
                                Consulta registros por colaborador y fecha, filtra incidencias y exporta reportes.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <PermissionTooltip permission="attendance.manage" placement="bottom" :size="12" />
                            <n-button v-if="canManage" type="primary" @click="openManageModal">
                                <template #icon><n-icon :component="LogInOutline" /></template>
                                Registrar asistencia
                            </n-button>
                            <PermissionTooltip permission="attendance.export" placement="bottom" :size="12" />
                            <n-button v-if="canExport" type="success" secondary @click="exportReport('excel')">
                                <template #icon><n-icon :component="DownloadOutline" /></template>
                                Exportar Excel
                            </n-button>
                            <n-button v-if="canExport" type="error" secondary @click="exportReport('pdf')">
                                <template #icon><n-icon :component="DownloadOutline" /></template>
                                Exportar PDF
                            </n-button>
                        </div>
                    </div>

                    <!-- Filtros -->
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                                Colaborador
                            </label>
                            <n-select
                                :value="filters.collaborator_id"
                                :options="collaborators"
                                placeholder="Todos los colaboradores"
                                clearable
                                filterable
                                size="small"
                                @update:value="onCollaboratorChange"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                                Fecha
                            </label>
                            <n-date-picker
                                v-model:formatted-value="dateRange"
                                type="daterange"
                                value-format="yyyy-MM-dd"
                                clearable
                                size="small"
                                class="w-full"
                                @update:formatted-value="onDateRangeUpdate"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                                Incidencias
                            </label>
                            <n-select
                                :value="filters.incident"
                                :options="incidentOptions"
                                placeholder="Todas"
                                clearable
                                size="small"
                                @update:value="onIncidentChange"
                            />
                        </div>

                        <div class="flex items-end">
                            <n-button size="small" secondary block @click="clearFilters">
                                <template #icon><n-icon :component="RefreshOutline" /></template>
                                Limpiar filtros
                            </n-button>
                        </div>
                    </div>

                    <!-- Resumen -->
                    <div v-if="stats" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div class="rounded-xl bg-blue-50/60 border border-blue-100 p-3">
                            <p class="text-[11px] uppercase tracking-wide text-blue-700/70 font-semibold">Registros</p>
                            <p class="text-2xl font-bold text-blue-900">{{ stats.total }}</p>
                        </div>
                        <div class="rounded-xl bg-gray-50 border border-gray-100 p-3">
                            <p class="text-[11px] uppercase tracking-wide text-gray-500 font-semibold">Colaboradores</p>
                            <p class="text-2xl font-bold text-gray-800">{{ stats.collaborators }}</p>
                        </div>
                        <div class="rounded-xl bg-green-50/60 border border-green-100 p-3">
                            <p class="text-[11px] uppercase tracking-wide text-green-700/70 font-semibold">En jornada</p>
                            <p class="text-2xl font-bold text-green-800">{{ stats.in_progress }}</p>
                        </div>
                        <div class="rounded-xl bg-amber-50/60 border border-amber-100 p-3">
                            <p class="text-[11px] uppercase tracking-wide text-amber-700/70 font-semibold">Incidencias</p>
                            <p class="text-2xl font-bold text-amber-800">{{ stats.incidents }}</p>
                        </div>
                    </div>
                </div>

                <!-- Tabla -->
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <p class="text-xs text-gray-500">
                            Mostrando registros de <span class="font-semibold text-gray-700">{{ filters.date_from }}</span>
                            al <span class="font-semibold text-gray-700">{{ filters.date_to }}</span>
                            · Incidencia: <span class="font-semibold text-gray-700">{{ selectedIncidentLabel }}</span>
                        </p>
                        <span class="text-xs text-gray-400">{{ records.total }} resultado(s)</span>
                    </div>

                    <n-data-table
                        :columns="columns"
                        :data="records.data"
                        :bordered="false"
                        :single-line="false"
                        size="small"
                        :scroll-x="900"
                    >
                        <template #empty>
                            <n-empty description="Sin registros para los filtros seleccionados" />
                        </template>
                    </n-data-table>

                    <div v-if="records.last_page > 1" class="mt-4 flex justify-center">
                        <n-pagination
                            :page="records.current_page"
                            :page-count="records.last_page"
                            @update:page="goToPage"
                        />
                    </div>
                </div>
            </template>

            <!-- Modal de detalle y evidencia -->
            <n-modal
                v-model:show="showDetailModal"
                preset="card"
                :bordered="false"
                style="width: 820px; max-width: 95vw;"
                title="Detalle de asistencia"
            >
                <div v-if="selectedRecord" class="space-y-4 max-h-[72vh] overflow-y-auto pr-1 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-gray-50 border border-gray-100 p-3">
                        <div class="flex items-center gap-2">
                            <n-avatar round size="small" :src="selectedRecord.user?.photo" />
                            <div>
                                <p class="font-semibold text-gray-800">{{ selectedRecord.user?.name }}</p>
                                <p class="text-xs text-gray-500">{{ selectedRecord.work_date }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <n-tag v-if="selectedRecord.worked_label" type="info" size="small" :bordered="false">
                                Jornada {{ selectedRecord.worked_label }}
                            </n-tag>
                            <n-tag :type="statusTagType(selectedRecord.status)" size="small" :bordered="false">
                                {{ selectedRecord.status_label }}
                            </n-tag>
                        </div>
                    </div>

                    <div v-if="selectedRecord.incidents && selectedRecord.incidents.length" class="flex flex-wrap items-center gap-1.5">
                        <n-icon :component="AlertCircleOutline" class="text-amber-500" />
                        <n-tag
                            v-for="incident in selectedRecord.incidents"
                            :key="incident"
                            type="warning"
                            size="small"
                            :bordered="false"
                        >
                            {{ incident }}
                        </n-tag>
                        <span v-if="selectedRecord.overtime_label" class="text-xs text-blue-600 ml-1">
                            Tiempo extra: {{ selectedRecord.overtime_label }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Evidencia de entrada -->
                        <div class="rounded-2xl border border-gray-100 p-3 space-y-3">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-bold uppercase tracking-wider text-gray-500">Entrada</p>
                                <span class="text-sm font-semibold text-gray-800">{{ selectedRecord.check_in_at || '—' }}</span>
                            </div>

                            <div v-if="selectedRecord.check_in_location" class="text-xs text-gray-600 space-y-1">
                                <div class="flex items-start gap-1.5">
                                    <n-icon :component="LocationOutline" class="text-blue-500 mt-0.5" />
                                    <div>
                                        <p v-if="selectedRecord.check_in_location.name" class="font-semibold text-gray-800">
                                            {{ selectedRecord.check_in_location.name }}
                                        </p>
                                        <p class="font-medium text-gray-800">
                                            {{ selectedRecord.check_in_location.latitude }}, {{ selectedRecord.check_in_location.longitude }}
                                        </p>
                                        <p class="text-gray-400">
                                            Precisión: {{ selectedRecord.check_in_location.accuracy !== null ? `${Math.round(selectedRecord.check_in_location.accuracy)} m` : 'N/D' }}
                                        </p>
                                        <a
                                            :href="selectedRecord.check_in_location.maps_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="inline-flex items-center gap-1 text-blue-600 hover:underline"
                                        >
                                            <n-icon :component="MapOutline" /> Ver en Google Maps
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <p v-else class="text-xs text-gray-400">Sin geolocalización registrada.</p>

                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <p class="text-[11px] text-gray-400 mb-1">Fotografía</p>
                                    <a
                                        v-if="selectedRecord.evidence?.check_in_photo"
                                        :href="selectedRecord.evidence.check_in_photo"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        <img
                                            :src="selectedRecord.evidence.check_in_photo"
                                            alt="Fotografía de entrada"
                                            class="w-full h-28 object-cover rounded-lg border border-gray-200"
                                        />
                                    </a>
                                    <div v-else class="w-full h-28 rounded-lg bg-gray-50 border border-dashed border-gray-200 flex items-center justify-center text-[11px] text-gray-400">
                                        Sin foto
                                    </div>
                                </div>
                                <div>
                                    <p class="text-[11px] text-gray-400 mb-1">Firma digital</p>
                                    <a
                                        v-if="selectedRecord.evidence?.check_in_signature"
                                        :href="selectedRecord.evidence.check_in_signature"
                                        target="_blank"
                                        rel="noopener"
                                        class="block bg-white border border-gray-200 rounded-lg p-1"
                                    >
                                        <img
                                            :src="selectedRecord.evidence.check_in_signature"
                                            alt="Firma de entrada"
                                            class="w-full h-24 object-contain"
                                        />
                                    </a>
                                    <div v-else class="w-full h-28 rounded-lg bg-gray-50 border border-dashed border-gray-200 flex items-center justify-center text-[11px] text-gray-400">
                                        Sin firma
                                    </div>
                                </div>
                            </div>

                            <div v-if="selectedRecord.check_in_ip || selectedRecord.check_in_device" class="text-[11px] text-gray-400 space-y-0.5 break-words">
                                <p v-if="selectedRecord.check_in_ip">IP: {{ selectedRecord.check_in_ip }}</p>
                                <p v-if="selectedRecord.check_in_device" class="line-clamp-2">{{ selectedRecord.check_in_device }}</p>
                            </div>
                        </div>

                        <!-- Evidencia de salida -->
                        <div class="rounded-2xl border border-gray-100 p-3 space-y-3">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-bold uppercase tracking-wider text-gray-500">Salida</p>
                                <span class="text-sm font-semibold text-gray-800">{{ selectedRecord.check_out_at || '—' }}</span>
                            </div>

                            <template v-if="selectedRecord.check_out_at">
                                <div v-if="selectedRecord.check_out_location" class="text-xs text-gray-600 space-y-1">
                                    <div class="flex items-start gap-1.5">
                                        <n-icon :component="LocationOutline" class="text-blue-500 mt-0.5" />
                                        <div>
                                            <p v-if="selectedRecord.check_out_location.name" class="font-semibold text-gray-800">
                                                {{ selectedRecord.check_out_location.name }}
                                            </p>
                                            <p class="font-medium text-gray-800">
                                                {{ selectedRecord.check_out_location.latitude }}, {{ selectedRecord.check_out_location.longitude }}
                                            </p>
                                            <p class="text-gray-400">
                                                Precisión: {{ selectedRecord.check_out_location.accuracy !== null ? `${Math.round(selectedRecord.check_out_location.accuracy)} m` : 'N/D' }}
                                            </p>
                                            <a
                                                :href="selectedRecord.check_out_location.maps_url"
                                                target="_blank"
                                                rel="noopener"
                                                class="inline-flex items-center gap-1 text-blue-600 hover:underline"
                                            >
                                                <n-icon :component="MapOutline" /> Ver en Google Maps
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                <p v-else class="text-xs text-gray-400">Sin geolocalización registrada.</p>

                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <p class="text-[11px] text-gray-400 mb-1">Fotografía</p>
                                        <a
                                            v-if="selectedRecord.evidence?.check_out_photo"
                                            :href="selectedRecord.evidence.check_out_photo"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            <img
                                                :src="selectedRecord.evidence.check_out_photo"
                                                alt="Fotografía de salida"
                                                class="w-full h-28 object-cover rounded-lg border border-gray-200"
                                            />
                                        </a>
                                        <div v-else class="w-full h-28 rounded-lg bg-gray-50 border border-dashed border-gray-200 flex items-center justify-center text-[11px] text-gray-400">
                                            Sin foto
                                        </div>
                                    </div>
                                    <div>
                                        <p class="text-[11px] text-gray-400 mb-1">Firma digital</p>
                                        <a
                                            v-if="selectedRecord.evidence?.check_out_signature"
                                            :href="selectedRecord.evidence.check_out_signature"
                                            target="_blank"
                                            rel="noopener"
                                            class="block bg-white border border-gray-200 rounded-lg p-1"
                                        >
                                            <img
                                                :src="selectedRecord.evidence.check_out_signature"
                                                alt="Firma de salida"
                                                class="w-full h-24 object-contain"
                                            />
                                        </a>
                                        <div v-else class="w-full h-28 rounded-lg bg-gray-50 border border-dashed border-gray-200 flex items-center justify-center text-[11px] text-gray-400">
                                            Sin firma
                                        </div>
                                    </div>
                                </div>

                                <div v-if="selectedRecord.check_out_ip || selectedRecord.check_out_device" class="text-[11px] text-gray-400 space-y-0.5 break-words">
                                    <p v-if="selectedRecord.check_out_ip">IP: {{ selectedRecord.check_out_ip }}</p>
                                    <p v-if="selectedRecord.check_out_device" class="line-clamp-2">{{ selectedRecord.check_out_device }}</p>
                                </div>
                            </template>

                            <div v-else class="rounded-xl bg-amber-50 border border-amber-100 p-4 text-center text-xs text-amber-700">
                                Sin registro de salida. La salida debe capturarse con fotografía, ubicación y firma.
                            </div>
                        </div>
                    </div>

                    <!-- Break / comida -->
                    <div
                        v-if="selectedRecord.break_start_iso"
                        class="rounded-2xl border border-amber-100 bg-amber-50/40 p-3 space-y-2"
                    >
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-bold uppercase tracking-wider text-amber-700">Break / comida</p>
                            <span class="text-xs font-semibold text-gray-700">
                                {{ selectedRecord.break_label || (selectedRecord.break_end_iso ? '' : 'En curso') }}
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div class="space-y-1">
                                <p class="text-[11px] text-gray-400">
                                    Inicio: <span class="font-semibold text-gray-800">{{ selectedRecord.break_start_at }}</span>
                                </p>
                                <a
                                    v-if="selectedRecord.break_start_location"
                                    :href="selectedRecord.break_start_location.maps_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="text-blue-600 hover:underline block"
                                >
                                    {{ selectedRecord.break_start_location.latitude }}, {{ selectedRecord.break_start_location.longitude }}
                                </a>
                                <div
                                    v-if="selectedRecord.evidence?.break_start_photo || selectedRecord.evidence?.break_start_signature"
                                    class="flex gap-2 pt-1"
                                >
                                    <a
                                        v-if="selectedRecord.evidence?.break_start_photo"
                                        :href="selectedRecord.evidence.break_start_photo"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        <img
                                            :src="selectedRecord.evidence.break_start_photo"
                                            alt="Fotografía de break"
                                            class="h-16 w-16 object-cover rounded-lg border border-gray-200"
                                        />
                                    </a>
                                    <a
                                        v-if="selectedRecord.evidence?.break_start_signature"
                                        :href="selectedRecord.evidence.break_start_signature"
                                        target="_blank"
                                        rel="noopener"
                                        class="bg-white border border-gray-200 rounded-lg p-1"
                                    >
                                        <img
                                            :src="selectedRecord.evidence.break_start_signature"
                                            alt="Firma de break"
                                            class="h-16 w-24 object-contain"
                                        />
                                    </a>
                                </div>
                            </div>

                            <div v-if="selectedRecord.break_end_iso" class="space-y-1">
                                <p class="text-[11px] text-gray-400">
                                    Fin: <span class="font-semibold text-gray-800">{{ selectedRecord.break_end_at }}</span>
                                </p>
                                <a
                                    v-if="selectedRecord.break_end_location"
                                    :href="selectedRecord.break_end_location.maps_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="text-blue-600 hover:underline block"
                                >
                                    {{ selectedRecord.break_end_location.latitude }}, {{ selectedRecord.break_end_location.longitude }}
                                </a>
                                <div
                                    v-if="selectedRecord.evidence?.break_end_photo || selectedRecord.evidence?.break_end_signature"
                                    class="flex gap-2 pt-1"
                                >
                                    <a
                                        v-if="selectedRecord.evidence?.break_end_photo"
                                        :href="selectedRecord.evidence.break_end_photo"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        <img
                                            :src="selectedRecord.evidence.break_end_photo"
                                            alt="Fotografía de regreso"
                                            class="h-16 w-16 object-cover rounded-lg border border-gray-200"
                                        />
                                    </a>
                                    <a
                                        v-if="selectedRecord.evidence?.break_end_signature"
                                        :href="selectedRecord.evidence.break_end_signature"
                                        target="_blank"
                                        rel="noopener"
                                        class="bg-white border border-gray-200 rounded-lg p-1"
                                    >
                                        <img
                                            :src="selectedRecord.evidence.break_end_signature"
                                            alt="Firma de regreso"
                                            class="h-16 w-24 object-contain"
                                        />
                                    </a>
                                </div>
                            </div>
                            <p v-else class="text-[11px] text-amber-700">Break en curso, sin registro de regreso.</p>
                        </div>
                    </div>

                    <div v-if="selectedRecord.notes" class="rounded-xl bg-gray-50 border border-gray-100 p-3 text-xs text-gray-600">
                        <span class="font-semibold text-gray-700">Observaciones:</span> {{ selectedRecord.notes }}
                    </div>
                </div>
            </n-modal>

            <!-- Modal para registrar asistencia de otro colaborador (gestión de asistencias) -->
            <n-modal
                v-model:show="showManageModal"
                preset="card"
                :bordered="false"
                style="width: 480px; max-width: 95vw;"
                title="Registrar asistencia de colaborador"
            >
                <div class="space-y-4">
                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                            Colaborador
                        </label>
                        <n-select
                            v-model:value="manageForm.collaborator_id"
                            :options="collaborators"
                            filterable
                            placeholder="Selecciona un colaborador"
                        />
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                            Acción a registrar
                        </label>
                        <n-select
                            v-model:value="manageForm.action"
                            :options="manageActions"
                            placeholder="Selecciona la acción"
                        />
                    </div>

                    <p class="text-[11px] text-gray-400">
                        Se solicitará la evidencia configurada (fotografía, firma y/o ubicación) antes de guardar el registro.
                    </p>
                </div>

                <template #footer>
                    <div class="flex justify-end gap-2">
                        <n-button secondary @click="showManageModal = false">Cancelar</n-button>
                        <n-button
                            type="primary"
                            :disabled="!manageForm.collaborator_id || !manageForm.action"
                            @click="continueManage"
                        >
                            Continuar
                        </n-button>
                    </div>
                </template>
            </n-modal>

            <EvidenceModal
                v-model:show="showEvidenceModal"
                :action="evidenceAction"
                :settings="settings"
                :schedule="schedule"
                :target-user-id="evidenceTargetUser ? evidenceTargetUser.id : null"
                :target-name="evidenceTargetUser ? evidenceTargetUser.name : null"
                :can-select-location="canSelectLocation"
                :locations="locations"
            />
        </div>
    </AppLayout>
</template>
