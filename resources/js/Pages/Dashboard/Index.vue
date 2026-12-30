<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/Composables/usePermissions';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ref, watch, computed, reactive, nextTick } from 'vue';
import axios from 'axios';
import {
    NGrid, NGridItem, NStatistic, NIcon, NButton, NSpace,
    NRadioGroup, NRadioButton, NDatePicker, NSpin, NSelect, NSwitch, createDiscreteApi,
} from 'naive-ui';
import {
    ArrowForwardOutline, RefreshOutline, CalendarOutline, GridOutline,
    ChevronBackOutline, ChevronForwardOutline, CubeOutline, CashOutline,
} from '@vicons/ionicons5';
import { format, parseISO, addDays } from 'date-fns';
import { es } from 'date-fns/locale';

// Importar Componentes Modulares
import ServiceOrdersWidget from './Partials/ServiceOrdersWidget.vue';
import LowStockWidget from './Partials/LowStockWidget.vue';
import PurchaseOrdersWidget from './Partials/PurchaseOrdersWidget.vue';
import ClientBalancesWidget from './Partials/ClientBalancesWidget.vue';
import PaymentRemindersWidget from './Partials/PaymentRemindersWidget.vue';
import PortalPaymentsWidget from './Partials/PortalPaymentsWidget.vue';
import PaymentReceptionsWidget from './Partials/PaymentReceptionsWidget.vue';
import PaymentReceptionModal from '@/Components/MyComponents/PaymentReceptionModal.vue';

// Componente para mostrar permisos requeridos
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';

// Importar componentes del PMS
import DashboardTaskCard from './Partials/DashboardTaskCard.vue';
import TaskDetailModal from '@/Pages/PMS/Components/TaskDetailModal.vue';

const props = defineProps({
    pendingServiceOrders: Array,
    lowStockProducts: Array,
    pendingPurchaseOrders: Array,
    clientsWithBalance: Array,
    kpis: Object,
    weeklyTasks: Object,
    weekDays: Array,
    today: String,
    taskFilters: Object,
    filterUsers: Array,
    filterServiceOrders: Array,
    upcomingPayments: Array,
    pendingPortalPayments: Array,
    paymentReceptions: { type: Array, default: () => [] },
});

const { hasPermission, canViewGlobalMoneyTotals } = usePermissions();
const { notification } = createDiscreteApi(['notification']);
const page = usePage();
const currentUserId = computed(() => page.props.auth?.user?.id ?? null);

// ==========================================
// REGISTRO DE PAGOS EN EFECTIVO CON CONFIRMACIÓN
// ==========================================
const showPaymentReceptionModal = ref(false);

const handlePaymentReceptionChanged = () => {
    router.reload({
        preserveScroll: true,
        preserveState: true,
    });
};

// ==========================================
// FILTROS DE TAREAS (SOLO ADMINISTRADORES)
// ==========================================
const canViewAllTasks = computed(() => hasPermission('pms.view_all'));

const hideCompleted = ref(!!props.taskFilters?.hide_completed);
const filterAssignee = ref(props.taskFilters?.assignee ?? null);
const filterServiceOrder = ref(props.taskFilters?.service_order ?? null);
const filtersLoading = ref(false);

const hasActiveFilters = computed(() => {
    return !!(filterAssignee.value || filterServiceOrder.value || hideCompleted.value);
});

const applyTaskFilters = () => {
    // La caché por día se invalida al cambiar cualquier filtro
    Object.keys(dayTasksCache).forEach(key => {
        delete dayTasksCache[key];
    });
    dayDisplayLimit.value = DAY_PAGE_SIZE;

    filtersLoading.value = true;

    router.get(route('dashboard'), {
        assignee: filterAssignee.value || undefined,
        service_order: filterServiceOrder.value || undefined,
        hide_completed: hideCompleted.value ? 1 : undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        only: ['weeklyTasks', 'taskFilters'],
        onFinish: () => {
            filtersLoading.value = false;

            if (viewMode.value === 'day') {
                loadDayTasks(selectedDate.value);
            }
        },
    });
};

let syncingFiltersFromProps = false;

watch([filterAssignee, filterServiceOrder, hideCompleted], () => {
    if (syncingFiltersFromProps) return;
    applyTaskFilters();
});

// Mantener los filtros sincronizados si la página se recarga (atrás/adelante)
watch(() => props.taskFilters, (filters) => {
    if (!filters) return;

    syncingFiltersFromProps = true;
    filterAssignee.value = filters.assignee ?? null;
    filterServiceOrder.value = filters.service_order ?? null;
    hideCompleted.value = !!filters.hide_completed;

    nextTick(() => {
        syncingFiltersFromProps = false;
    });
});

const clearTaskFilters = () => {
    filterAssignee.value = null;
    filterServiceOrder.value = null;
    hideCompleted.value = false;
};

// Estado para el Modal del Dashboard
const detailModalOpen = ref(false);
const selectedTask = ref(null);
const detailInitialTab = ref('general');
const advancingTaskId = ref(null);

const openTaskDetail = (task, tab = 'general') => {
    detailInitialTab.value = tab;
    selectedTask.value = task;
    detailModalOpen.value = true;
};

// Solo el responsable asignado o quien tenga permiso de agenda puede cambiar el estatus
const canAdvanceTask = (task) => {
    if (hasPermission('pms.schedule')) return true;
    return (task.assignees || []).some(user => user.id === currentUserId.value);
};

// Pasar al siguiente estatus del flujo desde la tarjeta
const advanceTaskStatus = (task) => {
    const flow = {
        'Pendiente': 'En Proceso',
        'Detenido': 'En Proceso',
        'En Proceso': 'Completado',
    };
    const next = flow[task.status];
    if (!next) return;

    if (!task.assignees?.length) {
        notification.warning({
            title: 'Sin responsable',
            content: 'Asigna un responsable antes de cambiar el estatus de la tarea.',
            duration: 5000,
        });
        return;
    }

    if (next === 'Completado') {
        const pendingEvidences = (task.required_evidences || []).filter(evidence => !evidence.media?.length).length;

        if (pendingEvidences > 0) {
            openTaskDetail(task, 'evidence');
            notification.warning({
                title: 'Evidencias pendientes',
                content: `Falta subir ${pendingEvidences} evidencia(s). Súbelas aquí mismo para poder completar la tarea.`,
                duration: 6000,
            });
            return;
        }
    }

    advancingTaskId.value = task.id;

    router.put(route('tasks.update', task.id), { status: next }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({
                title: 'Estatus actualizado',
                content: `La tarea ahora está: ${next}`,
                duration: 3000,
            });
        },
        onError: (errors) => {
            notification.error({
                title: 'No se pudo actualizar',
                content: errors.status || 'Intenta nuevamente.',
                duration: 5000,
            });
        },
        onFinish: () => {
            advancingTaskId.value = null;
        },
    });
};

// ==========================================
// VISTA DE TAREAS (DÍA / SEMANA)
// ==========================================
const viewMode = ref('day'); // 'day' por defecto para todos los usuarios
const today = props.today || format(new Date(), 'yyyy-MM-dd');
const selectedDate = ref(today);

const dayTasksCache = reactive({});
const dayLoading = ref(false);
const DAY_PAGE_SIZE = 20;
const dayDisplayLimit = ref(DAY_PAGE_SIZE);

const weekRange = computed(() => {
    const days = props.weekDays || [];
    return {
        start: days[0]?.date ?? null,
        end: days[days.length - 1]?.date ?? null,
    };
});

// 1. Extraer todas las tareas únicas enviadas por el backend
const allWeekTasks = computed(() => {
    const tasks = [];
    const taskIds = new Set();

    Object.values(props.weeklyTasks || {}).forEach(dayTasks => {
        (dayTasks || []).forEach(task => {
            if (!taskIds.has(task.id)) {
                taskIds.add(task.id);
                tasks.push(task);
            }
        });
    });

    return tasks;
});

// Comparación de strings 'YYYY-MM-DD' para evitar problemas de zona horaria
const taskCoversDate = (task, date) => {
    if (!task.start_date) return false;

    const taskStart = task.start_date.substring(0, 10);
    const taskEnd = task.due_date ? task.due_date.substring(0, 10) : taskStart;

    return date >= taskStart && date <= taskEnd;
};

const isDateInLoadedWeek = (date) => {
    return !!weekRange.value.start && date >= weekRange.value.start && date <= weekRange.value.end;
};

const taskGroupKey = (task) => {
    const isServiceOrder = (task.taskable_type || '').includes('ServiceOrder');
    const orderId = isServiceOrder
        ? (task.taskable?.id ?? task.taskable_id)
        : (task.taskable?.serviceOrder?.id ?? null);

    if (orderId) return `os-${orderId}`;
    if (task.client?.id) return `client-${task.client.id}`;
    return 'sin-orden';
};

// Orden definido por el administrador en el PMS (columna `order` de la tarea)
const compareAdminOrder = (a, b) => {
    const byOrder = (a.order ?? 0) - (b.order ?? 0);
    if (byOrder !== 0) return byOrder;

    const aStart = (a.start_date || '').substring(0, 10);
    const bStart = (b.start_date || '').substring(0, 10);
    if (aStart !== bStart) return aStart < bStart ? -1 : 1;

    return a.id - b.id;
};

/**
 * Agrupa las tareas de un día por orden de servicio (o cliente cuando no hay OS)
 * y respeta la secuencia que el administrador definió para cada orden.
 */
const groupDayTasks = (tasks, date) => {
    const groups = new Map();

    tasks.forEach(task => {
        const key = taskGroupKey(task);
        if (!groups.has(key)) groups.set(key, { key, tasks: [] });
        groups.get(key).tasks.push(task);
    });

    const result = Array.from(groups.values());

    result.forEach(group => {
        group.tasks.sort(compareAdminOrder);

        const first = group.tasks[0];
        const isServiceOrder = (first.taskable_type || '').includes('ServiceOrder');
        const orderId = isServiceOrder
            ? (first.taskable?.id ?? first.taskable_id)
            : (first.taskable?.serviceOrder?.id ?? null);

        group.orderId = orderId || null;
        group.clientName = first.client?.name ?? first.taskable?.client?.name ?? null;
        group.label = orderId ? `OS #${orderId}` : (group.clientName || 'Sin orden de servicio');
        group.count = group.tasks.length;
        group.startsOnDate = group.tasks.some(task => (task.start_date || '').substring(0, 10) === date);
        group.firstStart = group.tasks.reduce((min, task) => {
            const start = (task.start_date || '').substring(0, 10);
            if (!start) return min;
            return !min || start < min ? start : min;
        }, '');
        group.minOrder = Math.min(...group.tasks.map(task => task.order ?? 0));
    });

    // Primero las órdenes que arrancan el día seleccionado; luego por secuencia del PMS.
    result.sort((a, b) => {
        if (a.startsOnDate !== b.startsOnDate) return a.startsOnDate ? -1 : 1;
        if (a.minOrder !== b.minOrder) return a.minOrder - b.minOrder;
        if (a.firstStart !== b.firstStart) return a.firstStart < b.firstStart ? -1 : 1;
        return String(a.label).localeCompare(String(b.label));
    });

    let startIndex = 0;
    result.forEach(group => {
        group.startIndex = startIndex;
        startIndex += group.tasks.length;
    });

    return result;
};

// Lista plana ordenada por bloques de orden de servicio (se usa para la caché y el límite de carga)
const sortTasksForDay = (tasks, date) => groupDayTasks(tasks, date).flatMap(group => group.tasks);

const loadDayTasks = async (date) => {
    if (!date || dayTasksCache[date]) return;

    if (isDateInLoadedWeek(date)) {
        dayTasksCache[date] = sortTasksForDay(
            allWeekTasks.value.filter(task => taskCoversDate(task, date)),
            date
        );
        return;
    }

    dayLoading.value = true;
    try {
        const { data } = await axios.get(route('dashboard.dayTasks'), {
            params: {
                date,
                assignee: filterAssignee.value || undefined,
                service_order: filterServiceOrder.value || undefined,
                hide_completed: hideCompleted.value ? 1 : undefined,
            },
        });
        dayTasksCache[date] = Array.isArray(data) ? data : [];
    } catch (error) {
        dayTasksCache[date] = [];
    } finally {
        dayLoading.value = false;
    }
};

const selectedDateTs = computed({
    get: () => parseISO(selectedDate.value).getTime(),
    set: (value) => {
        if (!value) return;
        selectedDate.value = format(new Date(value), 'yyyy-MM-dd');
    },
});

const selectedDayTasks = computed(() => dayTasksCache[selectedDate.value] || []);
const visibleDayTasks = computed(() => selectedDayTasks.value.slice(0, dayDisplayLimit.value));
const groupedVisibleDayTasks = computed(() => groupDayTasks(visibleDayTasks.value, selectedDate.value));
const hasMoreDayTasks = computed(() => selectedDayTasks.value.length > dayDisplayLimit.value);
const isToday = computed(() => selectedDate.value === today);

const dateTitle = computed(() => {
    const label = format(parseISO(selectedDate.value), "EEEE d 'de' MMMM 'de' yyyy", { locale: es });
    return label.charAt(0).toUpperCase() + label.slice(1);
});

const shiftDay = (offset) => {
    selectedDate.value = format(addDays(parseISO(selectedDate.value), offset), 'yyyy-MM-dd');
};

const goToday = () => {
    selectedDate.value = today;
};

const showMoreDayTasks = () => {
    dayDisplayLimit.value += DAY_PAGE_SIZE;
};

watch(selectedDate, (date) => {
    dayDisplayLimit.value = DAY_PAGE_SIZE;
    loadDayTasks(date);
});

watch(viewMode, (mode) => {
    if (mode === 'day') loadDayTasks(selectedDate.value);
});

// Si Inertia recarga las tareas (cambio de estatus, edición, etc.) limpiamos la caché
watch(() => props.weeklyTasks, async () => {
    Object.keys(dayTasksCache).forEach(key => {
        delete dayTasksCache[key];
    });

    if (viewMode.value === 'day') {
        await loadDayTasks(selectedDate.value);

        if (selectedTask.value) {
            const updatedTask = selectedDayTasks.value.find(t => t.id === selectedTask.value.id);
            if (updatedTask) selectedTask.value = updatedTask;
        }
    }
}, { deep: true });

loadDayTasks(selectedDate.value);

// ==========================================
// DISTRIBUCIÓN DE TAREAS EN MÚLTIPLES DÍAS
// ==========================================
const processedWeeklyTasks = computed(() => {
    const spanTasks = {};

    props.weekDays.forEach(day => {
        spanTasks[day.date] = [];
    });

    allWeekTasks.value.forEach(task => {
        props.weekDays.forEach(day => {
            if (taskCoversDate(task, day.date)) {
                spanTasks[day.date].push(task);
            }
        });
    });

    Object.keys(spanTasks).forEach(date => {
        spanTasks[date] = sortTasksForDay(spanTasks[date], date);
    });

    return spanTasks;
});

// ==========================================
// SCROLL INFINITO (CARGA PEREZOSA)
// ==========================================
const ITEMS_PER_PAGE = 10;
const displayLimits = reactive({});

// Inicializar y resetear límites al cambiar la semana o montar
watch(() => props.weekDays, (newDays) => {
    newDays.forEach(day => {
        if (!displayLimits[day.date]) {
            displayLimits[day.date] = ITEMS_PER_PAGE;
        }
    });
}, { immediate: true });

// Controlador de scroll para cada columna
const handleColumnScroll = (e, date) => {
    const { scrollTop, clientHeight, scrollHeight } = e.target;
    // Si se llega al final del contenedor (margen de 20px)
    if (scrollTop + clientHeight >= scrollHeight - 20) {
        if (processedWeeklyTasks.value[date] && displayLimits[date] < processedWeeklyTasks.value[date].length) {
            displayLimits[date] += ITEMS_PER_PAGE;
        }
    }
};

// Mantener la tarea del modal actualizada observando nuestra variable procesada
watch(() => processedWeeklyTasks.value, (newTasks) => {
    if (selectedTask.value && newTasks) {
        let updatedTask = null;
        for (const date in newTasks) {
            updatedTask = newTasks[date].find(t => t.id === selectedTask.value.id);
            if (updatedTask) break;
        }
        if (updatedTask) {
            selectedTask.value = updatedTask;
        }
    }
}, { deep: true });

// Si dan click en "Editar" desde el Dashboard, los mandamos al módulo PMS
const redirectToPms = () => {
    router.get(route('tasks.index'));
};

// Formateador de moneda
const formatCurrency = (value) => {
    return new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);
};
</script>

<template>
    <AppLayout title="Dashboard">
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                Resumen Operativo
            </h2>
        </template>

        <div class="py-12 min-h-screen">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                
                <!-- Acción: registrar pago en efectivo -->
                <div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-1">
                    <div>
                        <h3 class="text-lg font-bold text-gray-800">Resumen Operativo</h3>
                        <p class="text-xs text-gray-500">
                            Registra cobros en efectivo con firma digital y da seguimiento a su confirmación.
                        </p>
                    </div>
                    <n-button type="primary" round @click="showPaymentReceptionModal = true">
                        <template #icon><n-icon><CashOutline /></n-icon></template>
                        Registrar pago
                    </n-button>
                </div>

                <!-- Sección de KPIs Superiores -->
                <div class="mb-8 grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-2xl p-6 transition-transform hover:scale-[1.01]">
                        <n-statistic label="Servicios en Proceso" :value="kpis.total_pending_services">
                            <template #suffix>
                                <span class="text-xs text-gray-400">órdenes activas</span>
                            </template>
                        </n-statistic>
                    </div>
                    
                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-2xl p-6 transition-transform hover:scale-[1.01]">
                        <n-statistic label="Alertas de Inventario" :value="kpis.total_low_stock">
                            <template #prefix>
                                <span class="text-orange-500 text-2xl mr-2">⚠</span>
                            </template>
                        </n-statistic>
                    </div>

                    <div v-if="canViewGlobalMoneyTotals" class="bg-white overflow-hidden shadow-sm sm:rounded-2xl p-6 transition-transform hover:scale-[1.01] relative">
                        <div class="absolute top-2 right-2">
                            <PermissionTooltip permission="collection.view_global_totals" placement="left" :size="14" />
                        </div>
                        <n-statistic label="Ventas del Mes" :value="formatCurrency(kpis.monthly_sales)">
                        </n-statistic>
                    </div>
                </div>

                <!-- WIDGET: CONFIRMACIÓN DE PAGOS EN EFECTIVO -->
                <div v-if="hasPermission('collection.view_pending_payments')" class="mb-8 relative">
                    <div class="absolute top-3 right-3 z-10">
                        <PermissionTooltip permission="collection.view_pending_payments" placement="left" :size="14" />
                    </div>
                    <PaymentReceptionsWidget
                        :receptions="paymentReceptions"
                        @changed="handlePaymentReceptionChanged"
                    />
                </div>

                <!-- SECCIÓN: PLAN DE TAREAS (VISTA DÍA / SEMANA) -->
                <div class="mb-10 flex flex-col">
                    <div class="lg:flex justify-between items-center mb-4 px-2 gap-3">
                        <div class="mb-2 lg:mb-0">
                            <h3 class="text-lg font-bold text-gray-800">Plan de Tareas</h3>
                            <p class="text-xs text-gray-500">
                                {{ viewMode === 'day' ? 'Tareas del día seleccionado' : 'Tareas de la semana en curso' }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <n-radio-group v-model:value="viewMode" size="small" name="dashboard-task-view">
                                <n-radio-button value="day">
                                    <span class="inline-flex items-center gap-1">
                                        <n-icon><CalendarOutline /></n-icon>
                                        <span class="hidden sm:inline">Día</span>
                                    </span>
                                </n-radio-button>
                                <n-radio-button value="week">
                                    <span class="inline-flex items-center gap-1">
                                        <n-icon><GridOutline /></n-icon>
                                        <span class="hidden sm:inline">Semana</span>
                                    </span>
                                </n-radio-button>
                            </n-radio-group>

                            <PermissionTooltip permission="pms.index" placement="bottom" :size="14" />
                            <n-button v-if="hasPermission('pms.index')" type="primary" secondary size="small" @click="redirectToPms">
                                Gestionar plan de tareas
                                <template #icon><n-icon><ArrowForwardOutline/></n-icon></template>
                            </n-button>
                        </div>
                    </div>

                    <!-- Filtros de tareas -->
                    <div class="mb-3 flex flex-wrap items-center gap-2 rounded-2xl border border-gray-100 bg-white p-2.5 shadow-sm">
                        <PermissionTooltip permission="pms.view_all" placement="bottom" :size="13" />
                        <n-select
                            v-if="canViewAllTasks"
                            v-model:value="filterAssignee"
                            :options="filterUsers"
                            placeholder="Filtrar por usuario"
                            clearable
                            filterable
                            size="small"
                            class="w-full sm:w-56"
                        />
                        <n-select
                            v-model:value="filterServiceOrder"
                            :options="filterServiceOrders"
                            placeholder="Filtrar por orden de servicio / cliente"
                            clearable
                            filterable
                            size="small"
                            class="w-full sm:w-72"
                        />

                        <div class="ml-auto flex items-center gap-2">
                            <span class="text-[11px] font-semibold text-gray-500">Ocultar completadas</span>
                            <n-switch v-model:value="hideCompleted" size="small" />
                        </div>

                        <n-button v-if="hasActiveFilters" size="tiny" quaternary type="primary" @click="clearTaskFilters">
                            Limpiar filtros
                        </n-button>

                        <n-spin v-if="filtersLoading" :size="14" />
                    </div>

                    <!-- ============================= -->
                    <!-- VISTA POR DÍA (PREDETERMINADA) -->
                    <!-- ============================= -->
                    <div v-if="viewMode === 'day'" class="bg-white rounded-2xl border border-gray-100 shadow-sm">
                        <!-- Navegación entre días -->
                        <div class="flex items-center justify-between gap-2 border-b border-gray-100 bg-gray-50/70 p-3">
                            <n-button quaternary circle size="small" title="Día anterior" @click="shiftDay(-1)">
                                <template #icon><n-icon><ChevronBackOutline /></n-icon></template>
                            </n-button>

                            <div class="min-w-0 text-center">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">
                                    {{ isToday ? 'Hoy' : 'Día seleccionado' }}
                                </div>
                                <div class="truncate text-sm font-bold text-gray-800 sm:text-base">{{ dateTitle }}</div>
                            </div>

                            <n-button quaternary circle size="small" title="Día siguiente" @click="shiftDay(1)">
                                <template #icon><n-icon><ChevronForwardOutline /></n-icon></template>
                            </n-button>
                        </div>

                        <!-- Selector de fecha -->
                        <div class="flex flex-wrap items-center gap-2 border-b border-gray-100 p-3">
                            <n-date-picker
                                v-model:value="selectedDateTs"
                                type="date"
                                size="small"
                                :clearable="false"
                                format="dd/MM/yyyy"
                                placeholder="Selecciona una fecha"
                                class="w-40"
                            />
                            <n-button size="small" :disabled="isToday" @click="goToday">Hoy</n-button>

                            <span class="ml-auto inline-flex items-center gap-2 text-xs font-semibold text-gray-500">
                                <n-spin v-if="dayLoading" :size="14" />
                                {{ selectedDayTasks.length }} tarea(s)
                            </span>
                        </div>

                        <div class="p-3 sm:p-4 overflow-auto max-h-[550px]">
                            <!-- Cargando -->
                            <div v-if="dayLoading" class="space-y-2.5">
                                <div v-for="n in 3" :key="n" class="h-24 animate-pulse rounded-xl bg-gray-100"></div>
                            </div>

                            <!-- Sin tareas -->
                            <div
                                v-else-if="!selectedDayTasks.length"
                                class="flex h-32 flex-col items-center justify-center rounded-xl border border-dashed border-gray-200 bg-gray-50/50 text-center"
                            >
                                <span class="text-sm font-semibold text-gray-500">Sin tareas para este día</span>
                                <span class="mt-1 text-xs text-gray-400">Usa las flechas o el calendario para revisar otro día.</span>
                            </div>

                            <!-- Lista vertical de tareas agrupadas por orden de servicio -->
                            <div v-else class="space-y-3">
                                <div
                                    v-for="group in groupedVisibleDayTasks"
                                    :key="group.key"
                                    class="rounded-xl border border-gray-100 bg-gray-50/40 p-2"
                                >
                                    <!-- Encabezado del grupo -->
                                    <div class="flex flex-wrap items-center gap-1.5 px-1 pb-1.5">
                                        <span
                                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-black uppercase tracking-wide"
                                            :class="group.orderId ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-200 text-gray-600'"
                                        >
                                            <n-icon size="11"><CubeOutline /></n-icon>
                                            {{ group.label }}
                                        </span>
                                        <span v-if="group.clientName && group.orderId" class="truncate text-[11px] font-semibold text-gray-600">
                                            {{ group.clientName }}
                                        </span>
                                        <span class="ml-auto text-[10px] font-medium text-gray-400">{{ group.count }} tarea(s)</span>
                                    </div>

                                    <div class="space-y-2.5">
                                        <DashboardTaskCard
                                            v-for="(task, groupIndex) in group.tasks"
                                            :key="task.id"
                                            :task="task"
                                            :index="group.startIndex + groupIndex + 1"
                                            :reference-date="selectedDate"
                                            :can-advance="canAdvanceTask(task)"
                                            :advancing="advancingTaskId === task.id"
                                            @click="openTaskDetail(task)"
                                            @advance="advanceTaskStatus(task)"
                                        />
                                    </div>
                                </div>

                                <div v-if="hasMoreDayTasks" class="pt-1 text-center">
                                    <n-button size="small" secondary @click="showMoreDayTasks">
                                        Mostrar más tareas ({{ selectedDayTasks.length - visibleDayTasks.length }} restantes)
                                    </n-button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ============================= -->
                    <!-- VISTA SEMANAL (KANBAN HORIZONTAL) -->
                    <!-- ============================= -->
                    <div
                        v-else
                        class="flex overflow-x-auto pb-4 snap-x snap-mandatory gap-4 w-full scroll-smooth"
                        style="scroll-padding: 0.5rem;"
                    >
                        <div
                            v-for="day in weekDays"
                            :key="day.date"
                            class="snap-start shrink-0 w-[260px] sm:w-[290px] flex flex-col bg-white/60 rounded-2xl border shadow-sm ml-2 first:ml-0"
                            :class="day.date === today ? 'border-indigo-200 ring-1 ring-indigo-100' : 'border-gray-100'"
                        >
                            <!-- Cabecera del día -->
                            <div class="py-2.5 border-b border-gray-100 text-center flex flex-col items-center bg-white rounded-t-2xl sticky top-0 z-10">
                                <span class="text-[10px] uppercase font-bold text-gray-400 tracking-wider w-full px-1">{{ day.day_name }}</span>
                                <span class="text-xl font-black text-gray-700 leading-none mt-1">{{ day.day_number }}</span>
                                <span class="text-[10px] font-semibold text-gray-400 mt-0.5">{{ day.month_name }} {{ day.year }}</span>
                                <span v-if="day.date === today" class="mt-1 text-[9px] font-bold uppercase tracking-wider text-indigo-600 bg-indigo-50 px-2 py-0.5 rounded-full">
                                    Hoy
                                </span>
                            </div>

                            <!-- Lista de tareas del día con controlador de scroll -->
                            <div class="flex-1 p-2.5 overflow-y-auto space-y-2.5 max-h-[480px] custom-scrollbar" @scroll="(e) => handleColumnScroll(e, day.date)">
                                <template v-if="processedWeeklyTasks[day.date]?.length">
                                    <template v-for="(task, index) in processedWeeklyTasks[day.date]" :key="task.id">
                                        <DashboardTaskCard
                                            v-if="index < displayLimits[day.date]"
                                            :task="task"
                                            :reference-date="day.date"
                                            :can-advance="canAdvanceTask(task)"
                                            :advancing="advancingTaskId === task.id"
                                            @click="openTaskDetail(task)"
                                            @advance="advanceTaskStatus(task)"
                                        />
                                    </template>

                                    <div v-if="processedWeeklyTasks[day.date]?.length > displayLimits[day.date]" class="py-3 text-center text-xs font-medium text-gray-400 flex items-center justify-center bg-white/50 rounded-lg border border-dashed border-gray-200 mt-1">
                                        <n-icon class="animate-spin mr-1.5" size="14"><RefreshOutline/></n-icon>
                                        Cargando más...
                                    </div>
                                </template>
                                <div v-else class="h-24 flex items-center justify-center text-gray-400 text-xs font-medium bg-gray-50/50 rounded-xl border border-dashed border-gray-200">
                                    Sin tareas
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- FIN SECCIÓN PLAN DE TAREAS -->

                <!-- WIDGET: PAGOS PRÓXIMOS / VENCIDOS -->
                <div v-if="hasPermission('collection.show')" class="mb-8 relative">
                    <div class="absolute top-3 right-3 z-10">
                        <PermissionTooltip permission="collection.show" placement="left" :size="14" />
                    </div>
                    <PaymentRemindersWidget :payments="upcomingPayments" />
                </div>

                <!-- WIDGET: ABONOS DEL PORTAL POR VALIDAR -->
                <div v-if="hasPermission('validar_abonos')" class="mb-8 relative">
                    <div class="absolute top-3 right-3 z-10">
                        <PermissionTooltip permission="validar_abonos" placement="left" :size="14" />
                    </div>
                    <PortalPaymentsWidget :payments="pendingPortalPayments" />
                </div>

                <!-- Grid Principal de Widgets -->
                <n-grid x-gap="24" y-gap="24" cols="1 1000:2" responsive="screen">
                    
                    <!-- Columna Izquierda -->
                    <n-grid-item>
                        <div class="flex flex-col gap-6">
                            <!-- Widget de Servicios -->
                            <!-- <div class="relative">
                                <div class="absolute -top-2 -right-2 z-10">
                                    <PermissionTooltip permission="service_orders.index" placement="left" :size="14" />
                                </div>
                                <ServiceOrdersWidget v-if="hasPermission('service_orders.index')" :orders="pendingServiceOrders" />
                            </div> -->
                            
                             <!-- Widget de Clientes con Deuda (Protegido por el permiso 'clients.view_balance') -->
                            <!-- <div class="relative">
                                <div class="absolute -top-2 -right-2 z-10">
                                    <PermissionTooltip permission="clients.view_balance" placement="left" :size="14" />
                                </div>
                                <ClientBalancesWidget v-if="hasPermission('clients.view_balance')" :clients="clientsWithBalance" />
                            </div> -->
                        </div>
                    </n-grid-item>

                    <!-- Columna Derecha -->
                    <n-grid-item>
                        <div class="flex flex-col gap-6">
                            <!-- Widget de Stock Bajo -->
                            <div class="relative">
                                <div class="absolute -top-2 -right-2 z-10">
                                    <PermissionTooltip permission="warehouse.alarms_stock" placement="left" :size="14" />
                                </div>
                                <LowStockWidget v-if="hasPermission('warehouse.alarms_stock')" :products="lowStockProducts" />
                            </div>
                            
                            <!-- Widget de Compras Pendientes -->
                            <div class="relative">
                                <div class="absolute -top-2 -right-2 z-10">
                                    <PermissionTooltip permission="purchases.index" placement="left" :size="14" />
                                </div>
                                <PurchaseOrdersWidget v-if="hasPermission('purchases.index')" :orders="pendingPurchaseOrders" />
                            </div>
                        </div>
                    </n-grid-item>

                </n-grid>
            </div>
        </div>

        <!-- Modal de Detalle de Tarea -->
        <TaskDetailModal 
            v-model:show="detailModalOpen" 
            :task="selectedTask"
            :initial-tab="detailInitialTab"
            @edit="redirectToPms" 
        />

        <!-- Modal: Registrar pago en efectivo -->
        <PaymentReceptionModal
            v-model:show="showPaymentReceptionModal"
            @created="handlePaymentReceptionChanged"
        />

    </AppLayout>
</template>

<style scoped>
.custom-scrollbar::-webkit-scrollbar {
    height: 6px;
    width: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background-color: #cbd5e1; 
    border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background-color: #94a3b8; 
}
</style>