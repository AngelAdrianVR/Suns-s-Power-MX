<script setup>
import { ref, computed, onMounted, nextTick } from 'vue';
import { usePermissions } from '@/Composables/usePermissions';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PaymentModal from '@/Components/MyComponents/PaymentModal.vue';
import PaymentReceptionModal from '@/Components/MyComponents/PaymentReceptionModal.vue';
import axios from 'axios';

// Importación de Componentes Hijos
import ClientOrderDetail from './Components/ClientOrderDetail.vue';
import ClientContactsTab from './Components/ClientContactsTab.vue';
import ClientDocumentsTab from './Components/ClientDocumentsTab.vue';
import ClientTicketsTab from './Components/ClientTicketsTab.vue';

import { 
    NButton, NIcon, NTabs, NTabPane, NAlert, NTooltip, NInputNumber, createDiscreteApi
} from 'naive-ui';
import { 
    ChevronBackOutline, AddOutline, PersonOutline, MailOutline, CallOutline, LocationOutline, 
    ConstructOutline, PeopleOutline, DocumentTextOutline,
    CreateOutline, MapOutline, AlertCircleOutline,
    TicketOutline, SaveOutline, CopyOutline, CashOutline
} from '@vicons/ionicons5';
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';

const props = defineProps({
    client: { type: Object, required: true },
    stats: { type: Object, required: true }
});

const { hasPermission } = usePermissions();
const { notification } = createDiscreteApi(['notification']);

// --- LÓGICA DE PESTAÑAS Y URL ---
const activeTab = ref('services');

onMounted(() => {
    const urlParams = new URLSearchParams(window.location.search);
    const tab = urlParams.get('tab');
    if (tab) {
        activeTab.value = tab;
    }
});

const handleTabChange = (name) => {
    activeTab.value = name;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', name);
    window.history.replaceState({}, '', url);
};

// Selecciona la orden en la tarjeta "Detalle de Servicio" (mismo efecto que el selector)
const orderDetailRef = ref(null);
const focusOrderInDetail = (orderId) => {
    if (activeTab.value !== 'services') {
        handleTabChange('services');
        nextTick(() => orderDetailRef.value?.selectOrder(orderId));
        return;
    }
    orderDetailRef.value?.selectOrder(orderId);
};

// --- MODALES ---
const showPaymentModal = ref(false);
const preselectedOrderId = ref(null);
const preselectedAmount = ref(null);
const lockPaymentAmount = ref(false);
const paymentInstallmentNumber = ref(null);
const paymentModalTitle = ref('Registrar Abono');
const preselectedInstallmentId = ref(null);
const isLiquidating = ref(false);

// --- REGISTRO DE PAGO EN EFECTIVO (RECEPCIÓN CON FIRMA) ---
const showPaymentReceptionModal = ref(false);
const preselectedReceptionOrderId = ref(null);
const preselectedReceptionInstallmentId = ref(null);
const preselectedReceptionAmount = ref(null);
const preselectedReceptionLiquidate = ref(false);
const receptionInstallmentLabel = ref(null);
const lockReceptionAmount = ref(false);
const receptionModalTitle = ref('Registrar pago en efectivo');

const resetPaymentReception = () => {
    preselectedReceptionOrderId.value = null;
    preselectedReceptionInstallmentId.value = null;
    preselectedReceptionAmount.value = null;
    preselectedReceptionLiquidate.value = false;
    receptionInstallmentLabel.value = null;
    lockReceptionAmount.value = false;
    receptionModalTitle.value = 'Registrar pago en efectivo';
};

const openPaymentReception = (payload = null) => {
    if (payload && typeof payload === 'object') {
        preselectedReceptionOrderId.value = payload.orderId ? Number(payload.orderId) : null;
        preselectedReceptionInstallmentId.value = payload.installmentId ? Number(payload.installmentId) : null;
        preselectedReceptionAmount.value = payload.amount !== null && payload.amount !== undefined
            ? Number(payload.amount)
            : null;
        preselectedReceptionLiquidate.value = Boolean(payload.liquidate);
        receptionInstallmentLabel.value = payload.installmentLabel || null;
        lockReceptionAmount.value = Boolean(payload.lockAmount);
        receptionModalTitle.value = payload.title || 'Registrar pago en efectivo';
    } else {
        preselectedReceptionOrderId.value = payload ? Number(payload) : null;
        preselectedReceptionInstallmentId.value = null;
        preselectedReceptionAmount.value = null;
        preselectedReceptionLiquidate.value = false;
        receptionInstallmentLabel.value = null;
        lockReceptionAmount.value = false;
        receptionModalTitle.value = 'Registrar pago en efectivo';
    }
    showPaymentReceptionModal.value = true;
};

const openPaymentModal = (orderId = null, amount = null, lock = false, installmentNum = null, title = 'Registrar Abono', installmentId = null, liquidate = false) => {
    preselectedOrderId.value = orderId;
    preselectedAmount.value = amount;
    lockPaymentAmount.value = lock;
    paymentInstallmentNumber.value = installmentNum;
    paymentModalTitle.value = title;
    preselectedInstallmentId.value = installmentId;
    isLiquidating.value = liquidate;
    showPaymentModal.value = true;
};

// Recarga forzando la URL con el tab actual para garantizar que se refresquen todos los datos
const handleRefresh = () => {
    const url = new URL(window.location.href);
    url.searchParams.set('tab', activeTab.value);
    router.get(url.toString(), {}, { preserveScroll: true });
};

// --- UTILIDADES ---
const formatCurrency = (amount) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(amount);

const clientInitials = computed(() => {
    const words = String(props.client.name || '').trim().split(/\s+/).filter(Boolean);
    if (!words.length) return '?';
    const letters = [words[0][0], words[1]?.[0]].filter(Boolean).join('');
    return letters.toUpperCase() || '?';
});

const paidPercentage = computed(() => {
    const debt = Number(props.stats.total_debt || 0);
    const paid = Number(props.stats.total_paid || 0);
    if (debt <= 0) return paid > 0 ? 100 : 0;
    return Math.min(100, Math.max(0, Math.round((paid / debt) * 100)));
});

const pendingPercentage = computed(() => Math.max(0, 100 - paidPercentage.value));

// Colores diferenciados por servicio para la barra del balance general del cliente
const SERVICE_BAR_COLORS = [
    '#10b981', '#3b82f6', '#8b5cf6', '#f59e0b', '#ec4899',
    '#06b6d4', '#f97316', '#84cc16', '#6366f1', '#ef4444',
];

// Desglose por servicio que alimenta la barra de porcentaje del balance general
const serviceBreakdown = computed(() => {
    const orders = (props.client.service_orders || [])
        .filter(o => !['Cancelado', 'Cotización'].includes(o.status));

    const rows = orders.map((o, index) => {
        const total = Number(o.total_amount || 0);
        const paid = Math.min(total, Math.max(0, Number(o.amount_paid || 0)));

        return {
            id: o.id,
            folio: `OS #${o.id}`,
            total,
            paid,
            balance: Math.max(0, total - paid),
            paidPct: total > 0 ? Math.min(100, Math.round((paid / total) * 100)) : (paid > 0 ? 100 : 0),
            color: SERVICE_BAR_COLORS[index % SERVICE_BAR_COLORS.length],
        };
    }).filter(r => r.total > 0);

    const grandTotal = rows.reduce((sum, r) => sum + r.total, 0);

    return rows.map(r => ({
        ...r,
        sharePct: grandTotal > 0 ? (r.total / grandTotal) * 100 : 0,
    }));
});

const primaryContact = computed(() => {
    if (!props.client.contacts || props.client.contacts.length === 0) return null;
    return props.client.contacts.find(c => c.is_primary) || props.client.contacts[0];
});

const formattedAddress = computed(() => {
    const c = props.client;
    const streetPart = c.street 
        ? ((c.road_type ? c.road_type + ' ' : '') + c.street + (c.exterior_number ? ` #${c.exterior_number}` : '')) 
        : null;

    const parts = [
        streetPart, c.interior_number ? `Int. ${c.interior_number}` : null,
        c.neighborhood ? `Col. ${c.neighborhood}` : null,
        c.zip_code ? `CP ${c.zip_code}` : null, c.municipality, c.state
    ];
    return parts.filter(Boolean).join(', ');
});

const googleMapsUrl = computed(() => {
    // Las coordenadas tienen SIEMPRE preferencia sobre la dirección.
    if (hasCoordinates.value) {
        return `https://www.google.com/maps/search/?api=1&query=${props.client.latitude},${props.client.longitude}`;
    }

    if (!props.client.street && !props.client.municipality) return null;
    const addressQuery = [
        props.client.street, props.client.exterior_number, props.client.neighborhood,
        props.client.municipality, props.client.state, props.client.country || 'México'
    ].filter(Boolean).join(', ');
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(addressQuery)}`;
});

// --- COORDENADAS (LATITUD / LONGITUD) ---
const isEditingCoords = ref(false);
const isSavingCoords = ref(false);
const coordsForm = ref({ lat: null, lng: null });

const hasCoordinates = computed(() => {
    return props.client.latitude !== null && props.client.latitude !== undefined
        && props.client.longitude !== null && props.client.longitude !== undefined;
});

const coordinatesLabel = computed(() => `${props.client.latitude}, ${props.client.longitude}`);

const startEditCoords = () => {
    coordsForm.value = {
        lat: hasCoordinates.value ? Number(props.client.latitude) : null,
        lng: hasCoordinates.value ? Number(props.client.longitude) : null
    };
    isEditingCoords.value = true;
};

const cancelEditCoords = () => {
    isEditingCoords.value = false;
    coordsForm.value = { lat: null, lng: null };
};

const saveCoords = async () => {
    const hasLat = coordsForm.value.lat !== null && coordsForm.value.lat !== '';
    const hasLng = coordsForm.value.lng !== null && coordsForm.value.lng !== '';

    if (hasLat !== hasLng) {
        notification.warning({
            title: 'Datos incompletos',
            content: 'Ingresa latitud y longitud, o deja ambos campos vacíos para quitar las coordenadas.',
            duration: 5000
        });
        return;
    }

    isSavingCoords.value = true;
    try {
        await axios.patch(
            route('api.clients.update-coordinates', props.client.id),
            { latitude: hasLat ? coordsForm.value.lat : null, longitude: hasLng ? coordsForm.value.lng : null }
        );
        isEditingCoords.value = false;
        notification.success({ title: 'Ubicación actualizada', content: 'Las coordenadas se guardaron correctamente.', duration: 3000 });
        router.reload({ only: ['client'] });
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudieron guardar las coordenadas.', duration: 4000 });
    } finally {
        isSavingCoords.value = false;
    }
};

const copyCoordinates = async () => {
    try {
        await navigator.clipboard.writeText(coordinatesLabel.value);
        notification.success({ title: 'Copiado', content: 'Coordenadas copiadas al portapapeles.', duration: 2500 });
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudieron copiar las coordenadas.', duration: 3000 });
    }
};
</script>

<template>
    <AppLayout :title="client.name">
        <div class="py-4 md:py-8 min-h-screen">
            <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8">
                
                <div class="mb-4 flex justify-between items-center gap-2">
                    <Link :href="route('clients.index')">
                        <button type="button" aria-label="Volver"
                            class="w-9 h-9 rounded-xl border border-gray-200 bg-white flex items-center justify-center text-gray-500 hover:text-gray-800 hover:border-gray-300 transition-colors">
                            <n-icon size="18"><ChevronBackOutline /></n-icon>
                        </button>
                    </Link>
                    
                    <div class="flex items-center gap-2 flex-wrap justify-end">
                        <!-- <n-button type="primary" round size="small" @click="openPaymentReception()">
                            <template #icon><n-icon><CashOutline /></n-icon></template> Registrar pago
                        </n-button> -->

                        <PermissionTooltip permission="clients.index" placement="bottom" :size="13" />
                        <a v-if="hasPermission('clients.index')" :href="route('clients.statement.view', client.id)" target="_blank" rel="noopener">
                            <n-button secondary type="info" size="small">
                                <template #icon><n-icon><DocumentTextOutline /></n-icon></template> Estado de cuenta
                            </n-button>
                        </a>

                        <PermissionTooltip permission="clients.edit" placement="bottom" :size="13" />
                        <Link v-if="hasPermission('clients.edit')" :href="route('clients.edit', client.id)">
                            <n-button secondary type="warning" size="small">
                                <template #icon><n-icon><CreateOutline /></n-icon></template> Editar
                            </n-button>
                        </Link>
                    </div>
                </div>

                <!-- CABECERA PRINCIPAL -->
                <div class="bg-white rounded-2xl p-4 sm:p-6 shadow-sm border border-gray-100 mb-5">
                    <div class="flex flex-col lg:flex-row justify-between gap-5 lg:gap-8">
                        <div class="flex items-start gap-3 sm:gap-5 flex-1 min-w-0">
                            <div class="flex-shrink-0 w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-gradient-to-br from-violet-500 to-indigo-600 text-white flex items-center justify-center text-xl sm:text-2xl font-black shadow-sm tracking-wide">
                                {{ clientInitials }}
                            </div>
                            
                            <div class="flex-1 min-w-0">
                                <h1 class="text-xl sm:text-2xl font-black text-gray-900 tracking-tight leading-tight mb-1.5 break-words">
                                    {{ client.name }}
                                </h1>
                                
                                <div class="flex flex-col gap-1.5 text-xs sm:text-sm text-gray-600">
                                    <div class="flex flex-wrap gap-x-3 gap-y-1 items-center">
                                        <div v-if="client.tax_id" class="inline-flex items-center bg-gray-100 px-2 py-0.5 rounded-md text-gray-600 text-[10px] font-semibold tracking-wide uppercase">
                                            RFC: {{ client.tax_id }}
                                        </div>
                                        <div v-if="client.contact_person" class="font-medium flex items-center gap-1.5">
                                            <n-icon class="text-gray-400"><PersonOutline/></n-icon> {{ client.contact_person }}
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-x-5 gap-y-1 mt-0.5" v-if="primaryContact">
                                        <span v-if="primaryContact.email" class="flex items-center gap-1.5 hover:text-indigo-600 transition-colors min-w-0">
                                            <n-icon class="text-gray-400 flex-shrink-0"><MailOutline /></n-icon>
                                            <span class="truncate">{{ primaryContact.email }}</span>
                                        </span>
                                        <span v-if="primaryContact.phone" class="flex items-center gap-1.5 hover:text-green-600 transition-colors">
                                            <n-icon class="text-gray-400 flex-shrink-0"><CallOutline /></n-icon> {{ primaryContact.phone }}
                                        </span>
                                    </div>
                                    <div v-else class="text-gray-400 italic mt-1">Sin medios de contacto registrados</div>

                                    <div v-if="formattedAddress" class="flex items-start gap-1.5 text-gray-600">
                                        <n-icon class="mt-0.5 text-red-500 flex-shrink-0"><LocationOutline /></n-icon> 
                                        <span class="leading-snug">{{ formattedAddress }}</span>
                                    </div>

                                    <!-- Coordenadas (latitud / longitud) -->
                                    <div class="mt-0.5">
                                        <!-- Modo vista -->
                                        <div v-if="!isEditingCoords" class="flex flex-wrap items-center gap-2">
                                            <span class="text-xs text-gray-500">Coordenadas:</span>
                                            <span v-if="hasCoordinates" class="font-mono text-xs text-gray-600 truncate max-w-[220px]">
                                                {{ coordinatesLabel }}
                                            </span>
                                            <span v-else class="text-xs text-gray-400">Sin registrar</span>

                                            <n-button v-if="hasCoordinates" size="tiny" text @click="copyCoordinates">
                                                <template #icon><n-icon><CopyOutline /></n-icon></template>
                                            </n-button>

                                            <n-button
                                                v-if="hasPermission('clients.edit')"
                                                size="tiny" secondary type="info"
                                                @click="startEditCoords"
                                            >
                                                <template #icon><n-icon><AddOutline /></n-icon></template>
                                                {{ hasCoordinates ? 'Editar' : 'Agregar' }}
                                            </n-button>
                                            <PermissionTooltip permission="clients.edit" placement="top" :size="12" />

                                            <a v-if="googleMapsUrl" :href="googleMapsUrl" target="_blank" rel="noopener noreferrer" class="inline-block">
                                                <n-button size="tiny" secondary type="info">
                                                    <template #icon><n-icon><MapOutline/></n-icon></template> Ver en Mapa
                                                </n-button>
                                            </a>
                                        </div>

                                        <!-- Modo edición -->
                                        <div v-else class="rounded-lg border border-indigo-200 bg-indigo-50/40 p-2 max-w-md">
                                            <div class="text-[10px] text-gray-400 uppercase font-bold mb-1">Coordenadas (Google Maps)</div>
                                            <div class="flex items-center gap-2">
                                                <n-input-number
                                                    v-model:value="coordsForm.lat"
                                                    :min="-90" :max="90" :precision="6" :show-button="false"
                                                    size="small" placeholder="Latitud" class="w-full"
                                                />
                                                <n-input-number
                                                    v-model:value="coordsForm.lng"
                                                    :min="-180" :max="180" :precision="6" :show-button="false"
                                                    size="small" placeholder="Longitud" class="w-full"
                                                />
                                            </div>
                                            <div class="flex justify-end gap-2 mt-2">
                                                <n-button size="tiny" @click="cancelEditCoords">Cancelar</n-button>
                                                <n-button size="tiny" type="primary" :loading="isSavingCoords" @click="saveCoords">
                                                    <template #icon><n-icon><SaveOutline /></n-icon></template>
                                                    Guardar
                                                </n-button>
                                            </div>
                                            <p class="text-[10px] text-gray-400 leading-tight mt-2">
                                                Copia cada valor desde Google Maps (clic derecho sobre el punto → coordenadas).
                                                Deja ambos campos vacíos para quitarlas.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div v-if="hasPermission('clients.view_balance')" class="w-full lg:w-[400px] flex-shrink-0 relative">
                            <div class="absolute -top-2 -right-2 z-10">
                                <PermissionTooltip permission="clients.view_balance" placement="left" :size="12" />
                            </div>
                            <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm h-full">
                                <div class="flex items-center justify-between text-[11px] font-medium text-gray-500 mb-1.5">
                                    <span>Pagado</span>
                                    <span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-bold text-gray-600">
                                        Total de {{ serviceBreakdown.length }} {{ serviceBreakdown.length === 1 ? 'servicio' : 'servicios' }}
                                    </span>
                                    <span>Pendiente</span>
                                </div>
                                <div class="flex h-2 w-full rounded-full bg-gray-200 overflow-hidden">
                                    <div
                                        v-for="order in serviceBreakdown"
                                        :key="order.id"
                                        class="h-full min-w-[3px] transition-all duration-500"
                                        :style="{
                                            width: order.sharePct + '%',
                                            backgroundColor: order.color + '33',
                                            boxShadow: 'inset -1px 0 0 #ffffff'
                                        }"
                                        :title="`${order.folio}: ${formatCurrency(order.paid)} pagado de ${formatCurrency(order.total)} (${order.paidPct}% pagado, ${Math.round(order.sharePct)}% del total)`"
                                    >
                                        <div
                                            class="h-full transition-all duration-500"
                                            :style="{ width: order.paidPct + '%', backgroundColor: order.color }"
                                        ></div>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between text-[11px] font-bold mt-1">
                                    <span class="text-emerald-600">{{ paidPercentage }}%</span>
                                    <span class="text-[10px] font-medium text-gray-400">acumulado de todos los servicios</span>
                                    <span class="text-red-600">{{ pendingPercentage }}%</span>
                                </div>

                                <!-- Desglose por servicio de la barra anterior -->
                                <div v-if="serviceBreakdown.length" class="mt-2 flex flex-wrap gap-1.5 max-h-[62px] overflow-y-auto pr-1">
                                    <n-tooltip v-for="order in serviceBreakdown" :key="order.id" trigger="hover" placement="top">
                                        <template #trigger>
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1.5 rounded-full bg-gray-50 border border-gray-200 px-2 py-0.5 text-[10px] cursor-pointer hover:border-gray-300 hover:bg-white transition-colors"
                                                @click="focusOrderInDetail(order.id)"
                                            >
                                                <span class="w-2 h-2 rounded-full flex-shrink-0" :style="{ backgroundColor: order.color }"></span>
                                                <span class="font-bold text-gray-700">{{ order.folio }}</span>
                                                <span class="text-gray-500">{{ Math.round(order.sharePct) }}% del total</span>
                                                <span class="font-bold" :style="{ color: order.color }">{{ order.paidPct }}% pagado</span>
                                            </button>
                                        </template>
                                        {{ order.folio }} — {{ formatCurrency(order.paid) }} pagado de {{ formatCurrency(order.total) }} · saldo {{ formatCurrency(order.balance) }} ({{ order.paidPct }}% pagado, {{ Math.round(order.sharePct) }}% del total del cliente) · Clic para ver su detalle
                                    </n-tooltip>
                                </div>

                                <div class="mt-4 pt-3 border-t border-gray-100 grid grid-cols-3 divide-x divide-gray-100">
                                    <div class="pr-2.5">
                                        <n-tooltip trigger="hover" placement="top">
                                            <template #trigger>
                                                <div class="text-[10px] font-medium text-gray-500 mb-1 cursor-help">Saldo Pendiente Total</div>
                                            </template>
                                            Saldo acumulado de <b>todos los servicios contratados</b> del cliente, no solo del servicio seleccionado abajo. Las órdenes en estatus "Cotización" no se toman en cuenta.
                                        </n-tooltip>
                                        <div class="text-lg font-black leading-tight break-words" :class="stats.balance > 1 ? 'text-red-600' : 'text-emerald-600'">
                                            {{ formatCurrency(stats.balance) }}
                                        </div>
                                    </div>
                                    <div class="px-2.5">
                                        <div class="text-[10px] font-medium text-gray-500 mb-1">Facturado</div>
                                        <div class="text-base font-bold text-gray-900 leading-tight break-words">{{ formatCurrency(stats.total_debt) }}</div>
                                    </div>
                                    <div class="pl-2.5">
                                        <div class="text-[10px] font-medium text-gray-500 mb-1">Pagado</div>
                                        <div class="text-base font-bold text-emerald-600 leading-tight break-words">{{ formatCurrency(stats.total_paid) }}</div>
                                        <div class="text-[10px] font-semibold text-emerald-600 mt-0.5">{{ paidPercentage }}%</div>
                                    </div>
                                </div>

                                <!-- Desglose de intereses cobrados -->
                                <div v-if="stats.total_interest_paid > 0" class="mt-3 bg-amber-50 border border-amber-200 rounded-lg px-3 py-1.5 flex items-center justify-between gap-2">
                                    <span class="text-[10px] text-amber-700 font-medium">Intereses cobrados</span>
                                    <span class="text-xs font-black text-amber-800">{{ formatCurrency(stats.total_interest_paid) }}</span>
                                </div>
                            </div>
                            
                        </div>
                    </div>

                    <div v-if="client.notes" class="mt-4 sm:mt-6 pt-4 border-t border-gray-50">
                        <n-alert type="warning" :bordered="false" class="bg-amber-50 rounded-xl">
                            <template #icon><n-icon><AlertCircleOutline /></n-icon></template>
                            <span class="font-semibold text-amber-800 text-xs uppercase mr-2">Notas:</span>
                            <span class="text-gray-700 text-xs sm:text-sm">{{ client.notes }}</span>
                        </n-alert>
                    </div>
                </div>

                <!-- BARRA DE PESTAÑAS -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 px-4 sm:px-6 mb-5">
                    <n-tabs 
                        :value="activeTab"
                        @update:value="handleTabChange"
                        type="line" 
                        justify-content="space-between"
                        class="custom-tabs client-tabs"
                        pane-wrapper-class="hidden"
                    >
                        <n-tab-pane name="services">
                            <template #tab>
                                <div class="flex items-center gap-2">
                                    <n-icon size="17"><ConstructOutline /></n-icon> 
                                    <span class="hidden sm:inline">Órdenes y Pagos</span>
                                    <span class="sm:hidden text-xs">Servicios</span>
                                    <span v-if="(client.service_orders?.length || 0) > 0" class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1.5 rounded-full bg-blue-100 text-blue-600 text-[10px] font-bold">
                                        {{ client.service_orders.length }}
                                    </span>
                                </div>
                            </template>
                        </n-tab-pane>

                        <n-tab-pane name="tickets">
                            <template #tab>
                                <div class="flex items-center gap-2">
                                    <n-icon size="17"><TicketOutline /></n-icon> 
                                    <span class="hidden sm:inline">Tickets</span>
                                    <span class="sm:hidden text-xs">Tickets</span>
                                    <span v-if="(client.tickets?.length || 0) > 0" class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1.5 rounded-full bg-blue-100 text-blue-600 text-[10px] font-bold">
                                        {{ client.tickets.length }}
                                    </span>
                                </div>
                            </template>
                        </n-tab-pane>

                        <n-tab-pane name="contacts">
                            <template #tab>
                                <div class="flex items-center gap-2">
                                    <n-icon size="17"><PeopleOutline /></n-icon> 
                                    <span class="hidden sm:inline">Contactos</span>
                                    <span class="sm:hidden text-xs">Contactos</span>
                                    <span v-if="(client.contacts?.length || 0) > 0" class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1.5 rounded-full bg-blue-100 text-blue-600 text-[10px] font-bold">
                                        {{ client.contacts.length }}
                                    </span>
                                </div>
                            </template>
                        </n-tab-pane>

                        <n-tab-pane name="documents">
                            <template #tab>
                                <div class="flex items-center gap-2">
                                    <n-icon size="17"><DocumentTextOutline /></n-icon> 
                                    <span class="hidden sm:inline">Documentos</span>
                                    <span class="sm:hidden text-xs">Docs</span>
                                </div>
                            </template>
                        </n-tab-pane>
                    </n-tabs>
                </div>

                <!-- CONTENIDO DE LA PESTAÑA ACTIVA -->
                <ClientOrderDetail
                    v-if="activeTab === 'services'"
                    ref="orderDetailRef"
                    :client="client"
                    :stats="stats"
                    @open-payment="openPaymentModal"
                    @register-payment="openPaymentReception"
                    @refresh="handleRefresh"
                />
                <div v-else-if="activeTab === 'tickets'" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-6">
                    <ClientTicketsTab :client="client" />
                </div>
                <div v-else-if="activeTab === 'contacts'" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-6">
                    <ClientContactsTab :client="client" />
                </div>
                <div v-else-if="activeTab === 'documents'" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-6">
                    <ClientDocumentsTab :client="client" />
                </div>
            </div>
        </div>

        <PaymentModal 
            v-model:show="showPaymentModal" 
            :client="client"
            :preselected-order-id="preselectedOrderId"
            :preselected-amount="preselectedAmount"
            :lock-amount="lockPaymentAmount"
            :installment-number="paymentInstallmentNumber"
            :installment-id="preselectedInstallmentId"
            :is-liquidating="isLiquidating"
            :modal-title="paymentModalTitle"
            @paid="handleRefresh"
            @close="showPaymentModal = false; preselectedOrderId = null; preselectedAmount = null; lockPaymentAmount = false; paymentInstallmentNumber = null; preselectedInstallmentId = null; isLiquidating = false;"
        />

        <PaymentReceptionModal
            v-model:show="showPaymentReceptionModal"
            :client="client"
            :preselected-order-id="preselectedReceptionOrderId"
            :preselected-installment-id="preselectedReceptionInstallmentId"
            :preselected-amount="preselectedReceptionAmount"
            :preselected-liquidate="preselectedReceptionLiquidate"
            :installment-label="receptionInstallmentLabel"
            :lock-amount="lockReceptionAmount"
            :modal-title="receptionModalTitle"
            @created="handleRefresh"
            @close="resetPaymentReception"
        />
    </AppLayout>
</template>

<style scoped>
.client-tabs :deep(.n-tabs-pane-wrapper) { display: none !important; }

:deep(.n-tabs .n-tabs-tab) {
    padding-top: 12px;
    padding-bottom: 12px;
    font-weight: 600;
    font-size: 0.85rem;
    transition: color 0.3s;
}
@media (min-width: 640px) {
    :deep(.n-tabs .n-tabs-tab) {
        padding-top: 16px;
        padding-bottom: 16px;
        font-size: 0.95rem;
    }
}
:deep(.n-tabs .n-tabs-tab--active) { color: #2563eb !important; }
:deep(.n-tabs .n-tabs-bar) { height: 3px; background-color: #2563eb; border-radius: 3px; }
:deep(.n-data-table .n-data-table__pagination) { justify-content: flex-end; padding-top: 12px; }
:deep(.n-data-table .n-data-table-th) {
    background-color: #f9fafb;
    font-size: 10px;
    text-transform: uppercase;
    font-weight: 700;
    color: #9ca3af;
    letter-spacing: 0.05em;
    border-bottom: 1px solid #f3f4f6;
}
@media (min-width: 640px) { :deep(.n-data-table .n-data-table-th) { font-size: 11px; } }
:deep(.n-data-table .n-data-table-td) { padding: 8px 10px; }
@media (min-width: 640px) { :deep(.n-data-table .n-data-table-td) { padding: 12px 16px; } }
:deep(.n-data-table-tr:hover) { background-color: #f3f4f6 !important; }
</style>