<script setup>
import { ref, computed, watch, h, onBeforeUnmount } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    NButton, NIcon, NSelect, NDatePicker, NDataTable, NTag, NPagination,
    NEmpty, createDiscreteApi
} from 'naive-ui';
import {
    SearchOutline, CashOutline, EyeOutline, RefreshOutline, CloseCircleOutline
} from '@vicons/ionicons5';
import axios from 'axios';
import PaymentReceptionConfirmModal from '@/Components/MyComponents/PaymentReceptionConfirmModal.vue';
import PaymentReceptionModal from '@/Components/MyComponents/PaymentReceptionModal.vue';

const props = defineProps({
    receptions: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    filterClient: { type: Object, default: null },
    users: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
});

const { notification } = createDiscreteApi(['notification']);

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value || 0));

const clientLabel = (client) => {
    const parts = [client.name];
    if (client.tax_id) parts.push(`RFC: ${client.tax_id}`);
    if (client.phone) parts.push(client.phone);
    return parts.join(' · ');
};

const toTimestamp = (dateString) => {
    if (!dateString) return null;
    const date = new Date(`${dateString}T12:00:00`);
    return Number.isNaN(date.getTime()) ? null : date.getTime();
};

const formatDateParam = (timestamp) => {
    const date = new Date(timestamp);
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

// --- Filtros ---
const selectedClientId = ref(props.filters.client_id ? Number(props.filters.client_id) : null);
const selectedUserId = ref(props.filters.received_by ? Number(props.filters.received_by) : null);
const selectedStatus = ref(props.filters.status || null);
const dateRange = ref(
    props.filters.date_from && props.filters.date_to
        ? [toTimestamp(props.filters.date_from), toTimestamp(props.filters.date_to)]
        : null
);

const clientSearchResults = ref(props.filterClient ? [{ ...props.filterClient }] : []);
const clientCache = ref({});
if (props.filterClient) clientCache.value[props.filterClient.id] = props.filterClient;
const clientSearchLoading = ref(false);
let clientSearchTimer = null;

const clientOptions = computed(() => {
    const list = clientSearchResults.value.map((client) => ({
        value: client.id,
        label: clientLabel(client),
    }));

    if (selectedClientId.value && !list.some((option) => option.value === selectedClientId.value)) {
        const cached = clientCache.value[selectedClientId.value];
        if (cached) {
            list.unshift({ value: cached.id, label: clientLabel(cached) });
        }
    }

    return list;
});

const statusOptions = computed(() => (props.statuses || []).filter((option) => option.value !== ''));

const searchClients = (query) => {
    if (clientSearchTimer) clearTimeout(clientSearchTimer);
    const q = String(query || '').trim();

    if (q.length < 2) {
        clientSearchResults.value = selectedClientId.value && clientCache.value[selectedClientId.value]
            ? [clientCache.value[selectedClientId.value]]
            : [];
        clientSearchLoading.value = false;
        return;
    }

    clientSearchLoading.value = true;
    clientSearchTimer = setTimeout(async () => {
        try {
            const { data } = await axios.get(route('api.payment-receptions.clients'), { params: { q } });
            const list = Array.isArray(data) ? data : [];
            list.forEach((client) => {
                clientCache.value = { ...clientCache.value, [client.id]: client };
            });
            clientSearchResults.value = list;
        } catch (error) {
            clientSearchResults.value = [];
        } finally {
            clientSearchLoading.value = false;
        }
    }, 300);
};

const applyFilters = (page = 1) => {
    const params = {};

    if (selectedClientId.value) params.client_id = selectedClientId.value;
    if (selectedUserId.value) params.received_by = selectedUserId.value;
    if (selectedStatus.value) params.status = selectedStatus.value;

    if (Array.isArray(dateRange.value) && dateRange.value[0] && dateRange.value[1]) {
        params.date_from = formatDateParam(dateRange.value[0]);
        params.date_to = formatDateParam(dateRange.value[1]);
    }

    if (page > 1) params.page = page;

    router.get(route('payment-receptions.index'), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const onClientSelected = (clientId) => {
    selectedClientId.value = clientId || null;
    if (clientId) {
        const found = clientSearchResults.value.find((client) => client.id === clientId);
        if (found) {
            clientCache.value = { ...clientCache.value, [found.id]: found };
        }
    }
    applyFilters();
};

const hasActiveFilters = computed(() => Boolean(
    selectedClientId.value
    || selectedUserId.value
    || selectedStatus.value
    || (Array.isArray(dateRange.value) && dateRange.value[0])
));

const clearFilters = () => {
    selectedClientId.value = null;
    selectedUserId.value = null;
    selectedStatus.value = null;
    dateRange.value = null;
    clientSearchResults.value = [];
    applyFilters();
};

const startOfDay = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();

const dateShortcuts = {
    'Hoy': () => {
        const today = startOfDay(new Date());
        return [today, today];
    },
    'Últimos 7 días': () => {
        const end = startOfDay(new Date());
        const start = end - 6 * 24 * 60 * 60 * 1000;
        return [start, end];
    },
    'Este mes': () => {
        const now = new Date();
        return [new Date(now.getFullYear(), now.getMonth(), 1).getTime(), startOfDay(now)];
    },
};

const changePage = (page) => {
    applyFilters(page);
};

// --- Datos y modal ---
const rows = ref([]);
watch(() => props.receptions?.data, (data) => {
    rows.value = Array.isArray(data) ? data.map((row) => ({ ...row })) : [];
}, { immediate: true, deep: true });

const showConfirmModal = ref(false);
const selectedReception = ref(null);

const openReception = (row) => {
    selectedReception.value = { ...row };
    showConfirmModal.value = true;
};

const reloadPage = () => {
    router.reload({ preserveScroll: true, preserveState: true });
};

const onReceptionUpdated = (updated) => {
    selectedReception.value = { ...updated };
    const index = rows.value.findIndex((row) => row.id === updated.id);
    if (index !== -1) {
        rows.value.splice(index, 1, { ...updated });
    }
    reloadPage();
};

const showRegisterModal = ref(false);

const onReceptionCreated = () => {
    notification.info({
        title: 'Pago registrado',
        content: 'La recepción quedó pendiente de confirmación por Gerencia.',
        duration: 3500,
    });
    reloadPage();
};

// --- Columnas ---
const columns = [
    {
        title: 'Fecha recepción',
        key: 'created_at',
        width: 135,
        render(row) {
            return h('div', { class: 'flex flex-col leading-tight' }, [
                h('span', { class: 'text-xs font-semibold text-gray-700' }, row.created_at || '—'),
                row.payment_date ? h('span', { class: 'text-[10px] text-gray-400' }, `Pago: ${row.payment_date}`) : null,
            ]);
        },
    },
    {
        title: 'Cliente',
        key: 'client',
        width: 210,
        render(row) {
            return h('div', { class: 'flex flex-col leading-tight min-w-0' }, [
                h('span', { class: 'text-sm font-bold text-gray-800 truncate' }, row.client?.name || 'Cliente'),
                row.client?.tax_id ? h('span', { class: 'text-[10px] text-gray-400 font-mono' }, `RFC: ${row.client.tax_id}`) : null,
                row.client?.phone ? h('span', { class: 'text-[10px] text-gray-400' }, row.client.phone) : null,
            ]);
        },
    },
    {
        title: 'Orden',
        key: 'service_order',
        width: 100,
        render(row) {
            if (!row.service_order?.id) return h('span', { class: 'text-xs text-gray-400' }, '—');
            return h(Link, {
                href: route('service-orders.show', row.service_order.id),
                class: 'text-xs font-bold text-blue-600 hover:underline',
                onClick: (event) => event.stopPropagation(),
            }, { default: () => row.service_order.identifier });
        },
    },
    {
        title: 'Monto',
        key: 'amount',
        width: 120,
        align: 'right',
        render(row) {
            return h('span', {
                class: row.status === 'confirmado' ? 'font-black text-emerald-600 text-sm' : 'font-bold text-gray-900 text-sm',
            }, formatCurrency(row.amount));
        },
    },
    {
        title: 'Registró',
        key: 'received_by',
        width: 180,
        render(row) {
            return h('div', { class: 'flex flex-col leading-tight' }, [
                h('span', { class: 'text-xs font-semibold text-gray-700' }, row.received_by?.name || '—'),
                row.received_by?.position ? h('span', { class: 'text-[10px] text-gray-400' }, row.received_by.position) : null,
            ]);
        },
    },
    {
        title: 'Estatus',
        key: 'status',
        width: 180,
        render(row) {
            return h('div', { class: 'flex flex-col items-start gap-1' }, [
                h(NTag, {
                    type: row.status_color || 'default',
                    size: 'small',
                    round: true,
                    bordered: false,
                }, { default: () => row.status_label }),
                row.confirmed_at
                    ? h('span', { class: 'text-[10px] text-gray-400' }, `Confirmado: ${row.confirmed_at}`)
                    : null,
            ]);
        },
    },
    {
        title: 'Siguiente paso / Rol',
        key: 'next_step',
        width: 230,
        render(row) {
            return h('span', {
                class: row.status === 'confirmado' ? 'text-xs text-emerald-600 font-medium' : 'text-xs font-semibold text-indigo-600',
            }, row.next_step || '—');
        },
    },
    {
        title: '',
        key: 'actions',
        width: 120,
        align: 'right',
        render(row) {
            return h(NButton, {
                size: 'small',
                secondary: true,
                type: row.status === 'confirmado' ? 'default' : 'primary',
                onClick: (event) => {
                    event.stopPropagation();
                    openReception(row);
                },
            }, {
                icon: () => h(NIcon, null, { default: () => h(EyeOutline) }),
                default: () => (row.status === 'confirmado' ? 'Ver' : 'Confirmar'),
            });
        },
    },
];

const rowProps = (row) => ({
    style: 'cursor: pointer;',
    onClick: () => openReception(row),
});

onBeforeUnmount(() => {
    if (clientSearchTimer) clearTimeout(clientSearchTimer);
});
</script>

<template>
    <AppLayout title="Confirmación de pagos">
        <template #header>
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 w-full">
                <div>
                    <h2 class="font-semibold text-2xl text-gray-800 leading-tight">Confirmación de pagos</h2>
                    <p class="text-sm text-gray-500 mt-1">
                        Pagos en efectivo recibidos: por confirmar y confirmados.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <n-button type="primary" round @click="showRegisterModal = true">
                        <template #icon><n-icon><CashOutline /></n-icon></template>
                        Registrar pago
                    </n-button>
                </div>
            </div>
        </template>

        <div class="py-8 min-h-screen">
            <div class="max-w-[90rem] mx-auto sm:px-6 lg:px-8 space-y-4">
                <!-- Filtros -->
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-gray-500 mb-1">Cliente</label>
                            <n-select
                                :value="selectedClientId"
                                :options="clientOptions"
                                filterable
                                remote
                                clearable
                                :loading="clientSearchLoading"
                                placeholder="Buscar por nombre, RFC o teléfono"
                                @search="searchClients"
                                @update:value="onClientSelected"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-gray-500 mb-1">Usuario que registró el pago</label>
                            <n-select
                                v-model:value="selectedUserId"
                                :options="users"
                                clearable
                                filterable
                                placeholder="Todos los usuarios"
                                @update:value="applyFilters()"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-gray-500 mb-1">Fecha personalizada / rango de fechas</label>
                            <n-date-picker
                                v-model:value="dateRange"
                                type="daterange"
                                clearable
                                :shortcuts="dateShortcuts"
                                size="medium"
                                class="w-full"
                                @update:value="applyFilters()"
                            />
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-gray-500 mb-1">Estatus</label>
                            <n-select
                                v-model:value="selectedStatus"
                                :options="statusOptions"
                                clearable
                                placeholder="Todos los estatus"
                                @update:value="applyFilters()"
                            />
                        </div>
                    </div>

                    <div v-if="hasActiveFilters" class="flex justify-end mt-3">
                        <n-button size="small" secondary @click="clearFilters">
                            <template #icon><n-icon><CloseCircleOutline /></n-icon></template>
                            Limpiar filtros
                        </n-button>
                    </div>
                </div>

                <!-- Tabla -->
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 sm:p-4">
                    <div class="flex items-center justify-between gap-2 mb-3 px-1">
                        <div class="flex items-center gap-2 text-xs text-gray-500">
                            <n-icon size="16" class="text-indigo-500"><SearchOutline /></n-icon>
                            <span>
                                {{ receptions?.total || 0 }} pago(s) encontrado(s)
                            </span>
                        </div>
                        <n-button size="tiny" quaternary @click="reloadPage" title="Actualizar">
                            <template #icon><n-icon><RefreshOutline /></n-icon></template>
                            Actualizar
                        </n-button>
                    </div>

                    <div class="overflow-x-auto">
                        <div class="min-w-[950px]">
                            <n-data-table
                                v-if="rows.length"
                                :columns="columns"
                                :data="rows"
                                :bordered="false"
                                :single-line="false"
                                size="small"
                                :row-props="rowProps"
                            />
                            <n-empty v-else description="Sin pagos que coincidan con los filtros" class="py-8" />
                        </div>
                    </div>

                    <div
                        v-if="(receptions?.total || 0) > 0"
                        class="flex flex-col sm:flex-row items-center justify-between gap-2 mt-4 px-1"
                    >
                        <span class="text-xs text-gray-500">
                            Mostrando {{ receptions.from || 0 }}–{{ receptions.to || 0 }} de {{ receptions.total }} pagos
                        </span>
                        <n-pagination
                            v-if="receptions.last_page > 1"
                            :page="receptions.current_page"
                            :page-count="receptions.last_page"
                            @update:page="changePage"
                        />
                    </div>
                </div>
            </div>
        </div>

        <PaymentReceptionConfirmModal
            v-model:show="showConfirmModal"
            :reception="selectedReception"
            @updated="onReceptionUpdated"
        />

        <PaymentReceptionModal
            v-model:show="showRegisterModal"
            @created="onReceptionCreated"
        />
    </AppLayout>
</template>
