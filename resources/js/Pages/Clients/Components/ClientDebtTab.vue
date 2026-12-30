<script setup>
import { ref, computed, h } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import axios from 'axios';
import { usePermissions } from '@/Composables/usePermissions';
import { useSecureFile } from '@/Composables/useSecureFile';
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';
import {
    NDataTable, NTag, NIcon, NButton, NModal, NCard, NTimeline,
    NTimelineItem, NSelect, NBadge, NAlert, NEmpty, NSpin,
    NPagination, createDiscreteApi, NTooltip, NDivider, NInput
} from 'naive-ui';
import {
    EyeOutline, CashOutline, AlertCircleOutline,
    CheckmarkCircleOutline, TimeOutline, CloseCircleOutline,
    CalendarOutline, PersonOutline, SearchOutline,
    DownloadOutline, CloseOutline, ReceiptOutline
} from '@vicons/ionicons5';

const { notification } = createDiscreteApi(['notification']);
const { openFileWithRetry } = useSecureFile();
const { hasPermission, canViewGlobalMoneyTotals } = usePermissions();

// --- Estado ---
const loading = ref(false);
const reportData = ref([]);
const pagination = ref({ current_page: 1, last_page: 1, total: 0 });
const fetchError = ref(null);
const currentPage = ref(1);
const monthlyProjection = ref([]);
const grandTotalProjected = ref(0);
const grandTotalReceived = ref(0);

// --- Filtros ---
const searchFilter = ref('');
const paymentMethodFilter = ref(null);
const delinquencyFilter = ref(null);
const sortFilter = ref(null);

let searchTimeout = null;
const handleSearchInput = () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => fetchReport(1), 350);
};

const clearSearch = () => {
    searchFilter.value = '';
    fetchReport(1);
};

const paymentMethodOptions = [
    { label: 'Todos los planes', value: null },
    { label: 'Contado', value: 'Contado' },
    { label: '3 MSI', value: '3 MSI' },
    { label: '6 MSI', value: '6 MSI' },
    { label: '9 MSI', value: '9 MSI' },
    { label: '12 MSI', value: '12 MSI' },
    { label: 'Personalizado', value: 'Personalizado' },
];

const delinquencyOptions = [
    { label: 'Todos', value: null },
    { label: 'Extemporáneo (6-10 días)', value: 'late' },
    { label: 'Incumplido (11+ días)', value: 'defaulted' },
];

const sortOptions = [
    { label: 'Nombre (A-Z)', value: 'name' },
    { label: 'Pago más reciente', value: 'last_payment' },
];

// --- Cargar datos ---
const fetchReport = async (page = 1) => {
    loading.value = true;
    fetchError.value = null;
    try {
        const response = await axios.get(route('api.clients.debt-report'), {
            params: {
                page,
                search: searchFilter.value || undefined,
                payment_method: paymentMethodFilter.value || undefined,
                delinquency: delinquencyFilter.value || undefined,
                sort: sortFilter.value === 'last_payment' ? 'last_payment' : undefined,
            }
        });
        reportData.value = response.data.reportData || [];
        pagination.value = response.data.pagination || { current_page: 1, last_page: 1, total: 0 };
        monthlyProjection.value = response.data.monthlyProjection || [];
        grandTotalProjected.value = response.data.grandTotalProjected || 0;
        grandTotalReceived.value = response.data.grandTotalReceived || 0;
        currentPage.value = page;
    } catch (error) {
        fetchError.value = 'No se pudo cargar el reporte de cartera.';
    } finally {
        loading.value = false;
    }
};

fetchReport();

// Refetch al cambiar filtros (vuelve a página 1)
const handleFilterChange = () => fetchReport(1);

const handlePageChange = (page) => fetchReport(page);

// --- Los filtros ahora son server-side, la data ya viene filtrada ---

// --- Modal de proyección con timeline ---
const showProjectionModal = ref(false);
const projectionClient = ref(null);
const loadingProjections = ref(false);
const projectionOrders = ref([]); // Array de órdenes con sus installments cargados

const paymentStatusStyle = (status) => {
    const map = {
        on_time: { color: '#10b981', bg: '#d1fae5', label: 'A tiempo' },
        late: { color: '#f59e0b', bg: '#fef3c7', label: 'Extemporáneo' },
        defaulted: { color: '#ef4444', bg: '#fee2e2', label: 'Incumplido' },
        pending: { color: '#6b7280', bg: '#f3f4f6', label: 'Pendiente' },
        upcoming: { color: '#3b82f6', bg: '#dbeafe', label: 'Próximo' },
        paid: { color: '#10b981', bg: '#d1fae5', label: 'Pagado' },
    };
    return map[status] || map.pending;
};

const openProjection = async (client) => {
    projectionClient.value = client;
    showProjectionModal.value = true;
    loadingProjections.value = true;
    projectionOrders.value = [];

    try {
        const orders = client.orders || [];
        const results = await Promise.allSettled(
            orders.map(order =>
                axios.get(route('api.service-orders.installments', order.id))
                    .then(res => ({ ...order, installments: res.data.installments || [], unmatched: res.data.unmatched_payments || [] }))
            )
        );
        projectionOrders.value = results
            .filter(r => r.status === 'fulfilled')
            .map(r => r.value);
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudieron cargar las proyecciones.' });
    } finally {
        loadingProjections.value = false;
    }
};

const goToShow = (id) => router.visit(route('clients.show', id));

// --- Modal de pagos registrados (agrupados por orden de servicio) ---
const showPaymentsModal = ref(false);
const paymentsClient = ref(null);
const loadingPayments = ref(false);
const paymentsData = ref(null);

const orderStatusType = (status) => {
    const map = {
        'Aceptado': 'info',
        'En Proceso': 'warning',
        'Completado': 'success',
        'Facturado': 'success',
        'Cancelado': 'error',
        'Cotización': 'default',
    };
    return map[status] || 'default';
};

const openPayments = async (client) => {
    paymentsClient.value = client;
    paymentsData.value = null;
    showPaymentsModal.value = true;
    loadingPayments.value = true;

    await loadPayments(client.id);
};

const loadPayments = async (clientId) => {
    loadingPayments.value = true;
    try {
        const response = await axios.get(route('api.clients.payments', clientId));
        paymentsData.value = response.data;
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudieron cargar los pagos del cliente.' });
    } finally {
        loadingPayments.value = false;
    }
};

// --- Validación de abonos registrados desde el portal de clientes ---
const canValidatePortalPayments = computed(() => hasPermission('validar_abonos'));
const approvingPortalId = ref(null);
const rejectTarget = ref(null);
const rejectAmount = ref(0);
const rejectReason = ref('');
const rejectSending = ref(false);

const portalStatusType = (status) => {
    const map = {
        'En revisión': 'warning',
        'Completado': 'success',
        'Rechazado': 'error',
    };
    return map[status] || 'default';
};

const refreshAfterValidation = async () => {
    if (paymentsClient.value) {
        await loadPayments(paymentsClient.value.id);
    }
    // El saldo y el último pago cambian al aprobar: recargamos la cartera
    fetchReport(currentPage.value);
};

const approvePortalPayment = async (portalPayment) => {
    approvingPortalId.value = portalPayment.id;
    try {
        const { data } = await axios.post(
            route('portal-abonos.approve', portalPayment.id),
            {},
            { headers: { Accept: 'application/json' } }
        );
        notification.success({ title: 'Abono aprobado', content: data.message, duration: 5000 });
        await refreshAfterValidation();
    } catch (error) {
        notification.error({
            title: 'No se pudo aprobar',
            content: error.response?.data?.message || 'Inténtalo de nuevo.',
            duration: 6000
        });
    } finally {
        approvingPortalId.value = null;
    }
};

const openRejectPortal = (portalPayment) => {
    rejectTarget.value = portalPayment;
    rejectAmount.value = portalPayment.amount;
    rejectReason.value = '';
};

const confirmRejectPortal = async () => {
    if (!rejectTarget.value || !rejectReason.value.trim()) return;

    rejectSending.value = true;
    try {
        const { data } = await axios.post(
            route('portal-abonos.reject', rejectTarget.value.id),
            { rejection_reason: rejectReason.value },
            { headers: { Accept: 'application/json' } }
        );
        notification.success({ title: 'Abono rechazado', content: data.message, duration: 5000 });
        rejectTarget.value = null;
        rejectReason.value = '';
        await refreshAfterValidation();
    } catch (error) {
        const errors = error.response?.data?.errors;
        notification.error({
            title: 'No se pudo rechazar',
            content: errors?.rejection_reason?.[0] || error.response?.data?.message || 'Inténtalo de nuevo.',
            duration: 6000
        });
    } finally {
        rejectSending.value = false;
    }
};

const downloadReport = () => router.visit(route('clients.debt-report'));

// --- Utilidades ---
const formatCurrency = (amount) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(amount || 0);

const formatDate = (date) => {
    if (!date) return '-';
    return new Date(date + 'T12:00:00').toLocaleDateString('es-MX', {
        year: 'numeric', month: 'short', day: 'numeric'
    });
};

const formatMonthLabel = (label) => {
    return label.charAt(0).toUpperCase() + label.slice(1);
};

const paymentPlanLabel = (method) => {
    const map = {
        'Contado': 'Contado', '3 MSI': '3 Meses', '6 MSI': '6 Meses',
        '9 MSI': '9 Meses', '12 MSI': '12 Meses', 'Personalizado': 'Personalizado'
    };
    return map[method] || method || 'Sin plan';
};

const getDelinquencyColor = (days) => {
    if (days === null || days === undefined || days < 0) return 'default';
    if (days >= 11) return 'error';
    if (days >= 6) return 'warning';
    return 'success';
};

const getDelinquencyLabel = (days) => {
    if (days === null || days === undefined || days < 0) return 'Al corriente';
    if (days >= 11) return `Incumplido (${days} días)`;
    if (days >= 6) return `Extemporáneo (${days} días)`;
    return 'Al corriente';
};

// --- Columnas ---
const columns = [
    {
        title: 'Cliente',
        key: 'name',
        width: 190,
        render(row) {
            return h('div', { class: 'flex flex-col' }, [
                h('span', { class: 'font-bold text-gray-800 text-sm' }, row.name),
                row.tax_id ? h('span', { class: 'text-xs text-gray-400 font-mono' }, `RFC: ${row.tax_id}`) : null,
                h('span', {
                    class: row.last_payment_date
                        ? 'text-[10px] text-emerald-600 font-medium mt-0.5'
                        : 'text-[10px] text-gray-400 italic mt-0.5'
                }, row.last_payment_date ? `Último pago: ${formatDate(row.last_payment_date)}` : 'Sin pagos registrados'),
            ]);
        }
    },
    {
        title: 'Saldo',
        key: 'balance',
        width: 140,
        align: 'right',
        render(row) {
            return h('span', { class: 'font-bold text-red-600' }, formatCurrency(row.balance));
        }
    },
    {
        title: 'Plan',
        key: 'payment_method',
        width: 110,
        render(row) {
            const method = row.orders?.[0]?.payment_method;
            return h(NTag, { type: method ? 'info' : 'default', size: 'small', round: true, bordered: false },
                { default: () => paymentPlanLabel(method) });
        }
    },
    {
        title: 'Estado',
        key: 'delinquency',
        width: 150,
        render(row) {
            const maxDays = Math.max(...(row.orders || []).map(o => o.days_since_projected || -1));
            return h(NTag, {
                type: getDelinquencyColor(maxDays),
                size: 'small', round: true, bordered: false
            }, { default: () => getDelinquencyLabel(maxDays) });
        }
    },
    {
        title: '',
        key: 'actions',
        width: 110,
        render(row) {
            return h('div', { class: 'flex gap-1' }, [
                h(NTooltip, { trigger: 'hover' }, {
                    trigger: () => h(NButton, {
                        circle: true, size: 'small', quaternary: true, type: 'info',
                        onClick: (e) => { e.stopPropagation(); openProjection(row); }
                    }, { icon: () => h(NIcon, null, { default: () => h(CalendarOutline) }) }),
                    default: () => 'Ver proyección'
                }),
                h(NTooltip, { trigger: 'hover' }, {
                    trigger: () => h(NButton, {
                        circle: true, size: 'small', quaternary: true, type: 'success',
                        onClick: (e) => { e.stopPropagation(); openPayments(row); }
                    }, { icon: () => h(NIcon, null, { default: () => h(ReceiptOutline) }) }),
                    default: () => 'Ver pagos y comprobantes'
                }),
                h(NTooltip, { trigger: 'hover' }, {
                    trigger: () => h(NButton, {
                        circle: true, size: 'small', quaternary: true, type: 'primary',
                        onClick: (e) => { e.stopPropagation(); goToShow(row.id); }
                    }, { icon: () => h(NIcon, null, { default: () => h(EyeOutline) }) }),
                    default: () => 'Ver detalles'
                }),
            ]);
        }
    },
];
</script>

<template>
    <div>
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-4 gap-3">
            <div>
                <h3 class="text-base sm:text-lg font-bold text-gray-800">Cartera de Deuda</h3>
                <p class="text-xs sm:text-sm text-gray-500">Clientes con saldos pendientes y estado de pagos</p>
            </div>
            <div class="flex gap-2 flex-wrap items-center">
                <div class="relative">
                    <input
                        v-model="searchFilter"
                        type="text"
                        placeholder="Buscar cliente..."
                        class="w-44 pl-7 pr-7 py-1.5 text-xs border border-gray-200 rounded-lg focus:border-amber-400 focus:ring-1 focus:ring-amber-400 outline-none transition-all"
                        @input="handleSearchInput"
                    />
                    <n-icon size="14" class="absolute left-2 top-1/2 -translate-y-1/2 text-gray-400"><SearchOutline /></n-icon>
                    <n-icon
                        v-if="searchFilter"
                        size="14"
                        class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 cursor-pointer hover:text-gray-600"
                        @click="clearSearch"
                    ><CloseOutline /></n-icon>
                </div>
                <n-select
                    v-model:value="paymentMethodFilter"
                    :options="paymentMethodOptions"
                    placeholder="Plan de pago"
                    size="small"
                    clearable
                    class="w-40"
                    @update:value="handleFilterChange"
                />
                <n-select
                    v-model:value="delinquencyFilter"
                    :options="delinquencyOptions"
                    placeholder="Mora"
                    size="small"
                    clearable
                    class="w-48"
                    @update:value="handleFilterChange"
                />
                <n-select
                    v-model:value="sortFilter"
                    :options="sortOptions"
                    placeholder="Ordenar por"
                    size="small"
                    class="w-44"
                    @update:value="handleFilterChange"
                />
                <n-button size="small" secondary round type="warning" @click="downloadReport">
                    <template #icon><n-icon><DownloadOutline /></n-icon></template>
                    Descargar reporte
                </n-button>
            </div>
        </div>

        <div v-if="loading" class="py-12 flex justify-center">
            <n-spin size="medium" />
        </div>

        <n-alert v-else-if="fetchError" type="error" :title="fetchError" class="mb-4" />

        <!-- Proyección Mensual (requiere collection.view_global_totals) -->
        <div v-if="canViewGlobalMoneyTotals && !loading && !fetchError && monthlyProjection.length" class="mb-4 bg-white rounded-xl border border-emerald-100 p-4">
            <div class="flex items-center justify-between mb-3">
                <div class="flex items-center gap-2">
                    <div class="w-2 h-2 rounded-full bg-emerald-500"></div>
                    <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Proyección Mensual</h4>
                    <span class="text-[10px] text-gray-400 ml-1">— Próximos 12 meses</span>
                    <PermissionTooltip permission="collection.view_global_totals" placement="top" :size="12" />
                </div>
                <!-- <div class="flex items-center gap-3 text-[10px]">
                    <span class="text-gray-700 font-bold">A recibir: <span class="text-gray-900 text-xs">{{ formatCurrency(grandTotalProjected) }}</span></span>
                    <span class="text-gray-300">|</span>
                    <span class="text-green-700 font-bold">Recibido: <span class="text-green-600 text-xs">{{ formatCurrency(grandTotalReceived) }}</span></span>
                </div> -->
            </div>
            <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-6 gap-1.5">
                <div
                    v-for="m in monthlyProjection"
                    :key="`${m.month}-${m.year}`"
                    class="bg-gray-50 rounded-lg p-2 border border-gray-100"
                >
                    <div class="text-[9px] font-bold text-gray-400 uppercase tracking-wider mb-0.5">
                        {{ formatMonthLabel(m.label) }}
                    </div>
                    <div class="text-xs font-black" :class="m.total > 0 ? 'text-gray-800' : 'text-gray-300'">
                        {{ formatCurrency(m.total) }}
                    </div>
                </div>
            </div>
        </div>

        <div v-if="!loading && !fetchError" class="-mx-4 px-4 sm:mx-0 sm:px-0 overflow-x-auto">
            <div class="min-w-[700px] sm:min-w-full">
                <n-data-table
                    :columns="columns"
                    :data="reportData"
                    :bordered="false"
                    size="small"
                    :row-props="(row) => ({ style: 'cursor: pointer;', onClick: () => goToShow(row.id) })"
                />
                <n-empty v-if="reportData.length === 0 && !loading" description="Sin resultados con los filtros actuales" class="py-8" />

                <div class="flex justify-center mt-4" v-if="pagination.total > 30 && reportData.length > 0">
                    <n-pagination
                        :page="currentPage"
                        :page-count="pagination.last_page"
                        :on-update:page="handlePageChange"
                    />
                </div>
            </div>
        </div>

        <!-- Modal de Proyección de Pagos con Timeline -->
        <n-modal v-model:show="showProjectionModal">
            <n-card
                style="width: 700px; max-height: 85vh; overflow-y: auto;"
                :title="projectionClient?.name || 'Proyección de Pagos'"
                :bordered="false"
                size="small"
                closable
                @close="showProjectionModal = false"
            >
                <div v-if="loadingProjections" class="py-12 flex justify-center">
                    <n-spin size="medium" />
                </div>

                <div v-else-if="projectionOrders.length === 0" class="py-8">
                    <n-empty description="No se pudieron cargar las proyecciones." />
                </div>

                <div v-else class="space-y-6">
                    <n-alert type="info" :bordered="false">
                        <template #header>
                            Saldo total: <strong>{{ formatCurrency(projectionClient?.balance) }}</strong>
                            &mdash; {{ projectionOrders.length }} orden(es) con deuda
                        </template>
                    </n-alert>

                    <div v-for="order in projectionOrders" :key="order.id"
                         class="border rounded-xl p-4"
                         :class="order.is_overdue ? 'border-red-200 bg-red-50/20' : 'border-gray-200'">

                        <div class="flex justify-between items-center mb-3">
                            <div>
                                <span class="font-bold text-gray-800">OS #{{ order.id }}</span>
                                <div class="flex items-center gap-2 mt-1">
                                    <n-tag :type="order.status === 'Aceptado' ? 'info' : order.status === 'En Proceso' ? 'warning' : 'default'"
                                        size="tiny" round :bordered="false">{{ order.status }}</n-tag>
                                    <n-tag :type="order.is_overdue ? 'error' : 'success'" size="tiny" round :bordered="false">
                                        {{ order.is_overdue ? 'Vencida' : 'Vigente' }}
                                    </n-tag>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-xs text-gray-400">Plan: <strong>{{ paymentPlanLabel(order.payment_method) }}</strong></div>
                                <div class="text-xs text-gray-400">Restante: <strong class="text-amber-600">{{ formatCurrency(order.remaining) }}</strong></div>
                            </div>
                        </div>

                        <!-- Timeline de cuotas (solo lectura) -->
                        <div v-if="order.installments && order.installments.length > 0" class="bg-white rounded-lg border border-gray-100 p-3">
                            <n-timeline>
                                <n-timeline-item
                                    v-for="inst in order.installments"
                                    :key="inst.id || inst.installment"
                                    :type="inst.status === 'defaulted' ? 'error' : inst.status === 'late' ? 'warning' : inst.status === 'on_time' || inst.status === 'paid' ? 'success' : 'info'"
                                >
                                    <template #header>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-semibold text-gray-800 text-sm">{{ inst.label }}</span>
                                            <n-tag
                                                :type="inst.status === 'defaulted' ? 'error' : inst.status === 'late' ? 'warning' : inst.status === 'on_time' || inst.status === 'paid' ? 'success' : 'info'"
                                                size="tiny" round :bordered="false"
                                            >
                                                {{ inst.status === 'paid' || inst.status === 'on_time' ? 'Pagado' : inst.status_label || inst.status }}
                                            </n-tag>
                                        </div>
                                    </template>
                                    <div class="space-y-1 text-sm">
                                        <div class="flex justify-between">
                                            <span class="text-gray-500">Fecha:</span>
                                            <span class="font-medium">{{ formatDate(inst.projected_date) }}</span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-500">Monto:</span>
                                            <span class="font-bold">{{ formatCurrency(inst.amount) }}</span>
                                        </div>
                                        <!-- Interés moratorio -->
                                        <div v-if="inst.interest > 0" class="flex justify-between text-red-500">
                                            <span>Interés ({{ inst.interest_days || inst.days_late || 0 }} día(s) · 10% mensual compuesto diario):</span>
                                            <span class="font-bold">+ {{ formatCurrency(inst.interest) }}</span>
                                        </div>
                                        <div v-if="inst.interest > 0" class="flex justify-between border-t border-red-100 pt-1 mt-1">
                                            <span class="text-gray-700 font-semibold">Total:</span>
                                            <span class="font-black text-red-600">{{ formatCurrency(inst.total_with_interest) }}</span>
                                        </div>
                                        <div v-if="inst.payment" class="flex justify-between text-emerald-600">
                                            <span>Pagado:</span>
                                            <span>{{ formatCurrency(inst.payment.amount) }} — {{ formatDate(inst.payment.date) }}</span>
                                        </div>
                                        <div v-else-if="inst.days_since_projected > 0" class="text-xs" :class="inst.status === 'defaulted' ? 'text-red-500 font-bold' : 'text-amber-500'">
                                            {{ inst.days_since_projected }} día(s) de retraso
                                        </div>
                                    </div>
                                </n-timeline-item>
                            </n-timeline>
                        </div>
                        <div v-else class="text-center py-4 text-gray-400 text-xs">
                            Sin cuotas proyectadas para esta orden.
                        </div>

                        <!-- Pagos no emparejados -->
                        <div v-if="order.unmatched && order.unmatched.length > 0" class="mt-2">
                            <n-alert type="warning" :bordered="false" class="text-xs">
                                <template #header>Pagos adicionales no programados ({{ order.unmatched.length }})</template>
                                <div v-for="up in order.unmatched" :key="up.id" class="text-xs mt-1">
                                    {{ formatCurrency(up.amount) }} — {{ formatDate(up.date) }} ({{ up.method }})
                                </div>
                            </n-alert>
                        </div>
                    </div>
                </div>

                <template #footer>
                    <div class="flex justify-end gap-3">
                        <n-button @click="showProjectionModal = false">Cerrar</n-button>
                        <n-button type="primary" @click="goToShow(projectionClient?.id); showProjectionModal = false;">
                            <template #icon><n-icon><EyeOutline /></n-icon></template>
                            Ver más detalles
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- Modal de Pagos Registrados (agrupados por orden de servicio) -->
        <n-modal v-model:show="showPaymentsModal">
            <n-card
                style="width: 820px; max-width: calc(100vw - 2rem); max-height: 85vh; overflow-y: auto;"
                :title="paymentsClient?.name || 'Pagos del cliente'"
                :bordered="false"
                size="small"
                closable
                @close="showPaymentsModal = false"
            >
                <div v-if="loadingPayments" class="py-12 flex justify-center">
                    <n-spin size="medium" />
                </div>

                <div v-else-if="!paymentsData || paymentsData.groups.length === 0" class="py-8">
                    <n-empty description="Este cliente no tiene pagos registrados." />
                </div>

                <div v-else class="space-y-4">
                    <n-alert type="success" :bordered="false">
                        <template #header>
                            Total pagado: <strong>{{ formatCurrency(paymentsData.totals.principal) }}</strong>
                            <span v-if="paymentsData.totals.interest > 0">
                                &nbsp;+ {{ formatCurrency(paymentsData.totals.interest) }} de interés
                            </span>
                            &mdash; {{ paymentsData.totals.payments_count }} pago(s) en {{ paymentsData.groups.length }} orden(es)
                        </template>
                    </n-alert>

                    <n-alert v-if="paymentsData.totals.portal_pending > 0" type="warning" :bordered="false">
                        <template #header>
                            {{ paymentsData.totals.portal_pending }} abono(s) del portal de clientes esperando validación.
                        </template>
                        <span class="text-xs">
                            Revisa el comprobante y confirma o rechaza cada abono. Al confirmarlo se registra como pago y se actualiza el saldo.
                        </span>
                    </n-alert>

                    <div
                        v-for="group in paymentsData.groups"
                        :key="group.service_order_id || 'general'"
                        class="border border-gray-200 rounded-xl overflow-hidden"
                    >
                        <!-- Encabezado de la orden -->
                        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 bg-gray-50 border-b border-gray-100">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-gray-800 text-sm">
                                    {{ group.service_order_id ? `OS #${group.service_order_id}` : 'Saldo general' }}
                                </span>
                                <n-tag
                                    v-if="group.status"
                                    size="tiny" round :bordered="false"
                                    :type="orderStatusType(group.status)"
                                >{{ group.status }}</n-tag>
                                <span v-if="group.service_number" class="text-[10px] text-gray-400 font-mono">
                                    {{ group.service_number }}
                                </span>
                                <span v-if="group.system_type" class="text-[10px] text-gray-400">
                                    · {{ group.system_type }}
                                </span>
                                <span class="text-[10px] text-gray-400">· {{ group.payments.length }} pago(s)</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-3 text-[11px]">
                                <span class="text-gray-500">
                                    Pagado: <strong class="text-emerald-600">{{ formatCurrency(group.principal_paid) }}</strong>
                                </span>
                                <span v-if="group.service_order_id" class="text-gray-500">
                                    Saldo: <strong class="text-red-500">{{ formatCurrency(group.balance) }}</strong>
                                </span>
                            </div>
                        </div>

                        <!-- Abonos registrados desde el portal de clientes -->
                        <div
                            v-if="group.portal_payments && group.portal_payments.length"
                            class="border-b border-amber-100 bg-amber-50/40"
                        >
                            <div class="px-3 py-1.5 flex items-center gap-1.5">
                                <n-icon size="13" class="text-amber-500"><AlertCircleOutline /></n-icon>
                                <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700">
                                    Abonos del portal ({{ group.portal_payments.length }})
                                </span>
                            </div>
                            <div
                                v-for="portalPayment in group.portal_payments"
                                :key="`portal-${portalPayment.id}`"
                                class="px-3 py-2 border-t border-amber-100"
                            >
                                <div class="grid grid-cols-1 sm:grid-cols-[92px_1fr_120px_auto] gap-2 sm:items-center">
                                    <div class="text-xs font-semibold text-gray-700">
                                        {{ formatDate(portalPayment.payment_date) }}
                                        <span class="block text-[9px] font-normal text-gray-400">
                                            Subido {{ portalPayment.created_at }}
                                        </span>
                                    </div>

                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <n-tag size="tiny" round :bordered="false" :type="portalStatusType(portalPayment.status)">
                                                {{ portalPayment.status }}
                                            </n-tag>
                                            <span class="text-[11px] font-medium text-gray-600">{{ portalPayment.method }}</span>
                                            <n-tag v-if="portalPayment.installment_number" size="tiny" :bordered="false" type="info">
                                                Cuota {{ portalPayment.installment_number }}
                                            </n-tag>
                                            <span v-if="portalPayment.reference" class="text-[10px] text-gray-400">
                                                Ref: {{ portalPayment.reference }}
                                            </span>
                                        </div>
                                        <p
                                            v-if="portalPayment.notes"
                                            class="text-[11px] text-gray-500 truncate"
                                            :title="portalPayment.notes"
                                        >{{ portalPayment.notes }}</p>
                                        <p v-if="portalPayment.rejection_reason" class="text-[10px] text-red-500">
                                            Motivo del rechazo: {{ portalPayment.rejection_reason }}
                                        </p>
                                    </div>

                                    <div class="sm:text-right">
                                        <div class="text-xs font-black text-amber-700">{{ formatCurrency(portalPayment.amount) }}</div>
                                        <div v-if="portalPayment.validated_at" class="text-[9px] text-gray-400">
                                            Validado {{ portalPayment.validated_at }}
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap gap-1 sm:justify-end sm:min-w-[210px]">
                                        <n-tooltip
                                            v-for="receipt in portalPayment.receipts"
                                            :key="`receipt-${receipt.id}`"
                                            trigger="hover"
                                        >
                                            <template #trigger>
                                                <n-button
                                                    size="tiny"
                                                    secondary
                                                    type="info"
                                                    @click="openFileWithRetry(receipt.url)"
                                                >
                                                    <template #icon><n-icon><ReceiptOutline /></n-icon></template>
                                                    Ver
                                                </n-button>
                                            </template>
                                            {{ receipt.name }} · {{ receipt.size }}
                                        </n-tooltip>
                                        <span
                                            v-if="!portalPayment.receipts.length"
                                            class="text-[10px] text-gray-300 italic self-center"
                                        >Sin comprobante</span>

                                        <template v-if="portalPayment.status === 'En revisión' && canValidatePortalPayments">
                                            <PermissionTooltip permission="validar_abonos" placement="top" :size="11" />
                                            <n-button
                                                size="tiny"
                                                type="success"
                                                :loading="approvingPortalId === portalPayment.id"
                                                @click="approvePortalPayment(portalPayment)"
                                            >
                                                <template #icon><n-icon><CheckmarkCircleOutline /></n-icon></template>
                                                Confirmar
                                            </n-button>
                                            <n-button
                                                size="tiny"
                                                type="error"
                                                secondary
                                                @click="openRejectPortal(portalPayment)"
                                            >
                                                <template #icon><n-icon><CloseCircleOutline /></n-icon></template>
                                                Rechazar
                                            </n-button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Pagos de la orden -->
                        <div v-if="group.payments.length === 0" class="px-3 py-2 text-xs text-gray-400 italic">
                            Sin pagos registrados.
                        </div>
                        <div
                            v-for="payment in group.payments"
                            :key="payment.id"
                            class="px-3 py-2 border-t border-gray-100 first:border-t-0"
                        >
                            <div class="grid grid-cols-1 sm:grid-cols-[92px_1fr_120px_auto] gap-2 sm:items-center">
                                <div class="text-xs font-semibold text-gray-700">{{ formatDate(payment.payment_date) }}</div>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="text-[11px] font-medium text-gray-600">{{ payment.method }}</span>
                                        <n-tag v-if="payment.installment_number" size="tiny" :bordered="false" type="info">
                                            Cuota {{ payment.installment_number }}
                                        </n-tag>
                                        <span v-if="payment.reference" class="text-[10px] text-gray-400">
                                            Ref: {{ payment.reference }}
                                        </span>
                                    </div>
                                    <p
                                        v-if="payment.notes"
                                        class="text-[11px] text-gray-500 truncate"
                                        :title="payment.notes"
                                    >{{ payment.notes }}</p>
                                </div>

                                <div class="sm:text-right">
                                    <div class="text-xs font-black text-gray-800">{{ formatCurrency(payment.amount) }}</div>
                                    <div v-if="payment.interest_amount > 0" class="text-[10px] text-amber-600">
                                        incl. {{ formatCurrency(payment.interest_amount) }} interés
                                    </div>
                                </div>

                                <div class="flex flex-wrap gap-1 sm:justify-end sm:min-w-[130px]">
                                    <template v-if="payment.receipts.length">
                                        <n-tooltip
                                            v-for="receipt in payment.receipts"
                                            :key="receipt.id"
                                            trigger="hover"
                                        >
                                            <template #trigger>
                                                <n-button
                                                    size="tiny"
                                                    secondary
                                                    type="info"
                                                    @click="openFileWithRetry(receipt.url)"
                                                >
                                                    <template #icon><n-icon><ReceiptOutline /></n-icon></template>
                                                    Comprobante
                                                </n-button>
                                            </template>
                                            {{ receipt.name }} · {{ receipt.size }}
                                        </n-tooltip>
                                    </template>
                                    <span v-else class="text-[10px] text-gray-300 italic self-center">Sin comprobante</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <template #footer>
                    <div class="flex justify-end gap-2">
                        <n-button @click="showPaymentsModal = false">Cerrar</n-button>
                        <n-button type="primary" @click="goToShow(paymentsClient?.id); showPaymentsModal = false;">
                            <template #icon><n-icon><EyeOutline /></n-icon></template>
                            Ver expediente
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- Motivo de rechazo de un abono del portal -->
        <n-modal :show="rejectTarget !== null" @update:show="(v) => { if (!v) rejectTarget = null; }">
            <n-card
                style="width: min(480px, 92vw);"
                title="Rechazar abono del portal"
                :bordered="false"
                size="small"
            >
                <p class="text-xs text-gray-600 mb-3">
                    Indica el motivo por el que se rechaza el abono de
                    <strong>{{ formatCurrency(rejectAmount) }}</strong>.
                    El cliente podrá verlo en el portal.
                </p>
                <n-input
                    v-model:value="rejectReason"
                    type="textarea"
                    :rows="3"
                    placeholder="Ej. El comprobante no coincide con el monto registrado."
                />

                <template #footer>
                    <div class="flex justify-end gap-2">
                        <n-button size="small" @click="rejectTarget = null">Cancelar</n-button>
                        <n-button
                            size="small"
                            type="error"
                            :loading="rejectSending"
                            :disabled="!rejectReason.trim()"
                            @click="confirmRejectPortal"
                        >
                            <template #icon><n-icon><CloseCircleOutline /></n-icon></template>
                            Confirmar rechazo
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>
    </div>
</template>
