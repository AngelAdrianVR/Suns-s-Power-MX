<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from 'vue';
import {
    NModal, NCard, NFormItem, NSelect, NInputNumber, NInput, NButton,
    NIcon, NSpin, NAlert, NDatePicker, NUpload, NUploadDragger, createDiscreteApi
} from 'naive-ui';
import {
    CashOutline, CloseOutline, CloudUploadOutline, TrashOutline, PersonOutline,
    CheckmarkCircleOutline, AlertCircleOutline
} from '@vicons/ionicons5';
import axios from 'axios';
import SignaturePad from '@/Components/MyComponents/SignaturePad.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    client: { type: Object, default: null },
    orderId: { type: Number, default: null },
    preselectedOrderId: { type: Number, default: null },
    preselectedInstallmentId: { type: Number, default: null },
    preselectedAmount: { type: Number, default: null },
    preselectedLiquidate: { type: Boolean, default: false },
    installmentLabel: { type: String, default: null },
    lockAmount: { type: Boolean, default: false },
    modalTitle: { type: String, default: 'Registrar pago en efectivo' },
});

const emit = defineEmits(['update:show', 'created', 'close']);

const { notification } = createDiscreteApi(['notification']);

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value || 0));
const round2 = (value) => Math.round((Number(value || 0) + Number.EPSILON) * 100) / 100;
const formatDate = (value) => {
    if (!value) return '—';
    const clean = String(value).trim().split(' ')[0].split('T')[0];
    const date = new Date(`${clean}T12:00:00`);
    if (Number.isNaN(date.getTime())) return String(value);
    return date.toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
};

const fixedOrderId = computed(() => (props.orderId ? Number(props.orderId) : null));
const hasFixedClient = computed(() => Boolean(props.client?.id || props.client?.name));

const normalizeClient = (client) => {
    if (!client) return null;
    const contacts = Array.isArray(client.contacts) ? client.contacts : [];
    const primary = contacts.find((c) => c.is_primary) || contacts[0] || {};

    return {
        id: client.id,
        name: client.name || 'Cliente',
        tax_id: client.tax_id || client.rfc || null,
        phone: client.phone || primary.phone || null,
        email: client.email || primary.email || null,
    };
};

const selectedClient = ref(null);
const selectedClientOption = ref(null);
const clientQuery = ref('');
const clientSearchResults = ref([]);
const clientSearchLoading = ref(false);
let clientSearchTimer = null;

const recentOrders = ref([]);
const recentOrdersLoading = ref(false);

const orders = ref([]);
const loadingOrders = ref(false);
const ordersError = ref(null);
const selectedOrderId = ref(null);

const orderProjection = ref(null);
const loadingProjection = ref(false);
const projectionError = ref(null);
const paymentChoice = ref(null);

const amount = ref(null);
const notes = ref('');
const signaturePad = ref(null);
const hasSignature = ref(false);
const photoFile = ref(null);
const photoPreview = ref(null);
const photoInput = ref(null);
const submitting = ref(false);

// Plan de pago (solo cuando la orden aún no tiene plan)
const planForm = ref({
    payment_method: null,
    down_payment: 0,
    payment_day: null,
    first_payment_month: null,
    proof: null,
});
const savingPlan = ref(false);

const showClientSearch = computed(() => !hasFixedClient.value);
const showOrderSelect = computed(() => !fixedOrderId.value);

const clientOptionLabel = (client) => {
    const parts = [client.name];
    if (client.tax_id) parts.push(`RFC: ${client.tax_id}`);
    if (client.phone) parts.push(client.phone);
    return parts.join(' · ');
};

const clientOptions = computed(() => {
    let list;

    if (clientQuery.value.trim().length >= 2) {
        list = clientSearchResults.value.map((client) => ({
            value: `client:${client.id}`,
            label: clientOptionLabel(client),
        }));
    } else {
        list = recentOrders.value.map((order) => ({
            value: `order:${order.order_id}`,
            label: `${order.client?.name || 'Cliente'} · ${order.identifier} · ${formatCurrency(order.pending_balance)}`,
        }));
    }

    if (selectedClientOption.value && !list.some((option) => option.value === selectedClientOption.value)) {
        list = [{
            value: selectedClientOption.value,
            label: clientOptionLabel(selectedClient.value || { name: 'Cliente' }),
        }, ...list];
    }

    return list;
});

const orderOptions = computed(() => orders.value.map((order) => ({
    value: order.id,
    label: order.pending_balance !== null && order.pending_balance !== undefined
        ? `${order.identifier} · Saldo: ${formatCurrency(order.pending_balance)}`
        : order.identifier,
})));

const selectedOrder = computed(() => orders.value.find((order) => order.id === selectedOrderId.value) || null);

const presetAmount = computed(() => {
    if (props.preselectedAmount === null || props.preselectedAmount === undefined) return null;
    const value = Number(props.preselectedAmount);
    return Number.isFinite(value) ? round2(value) : null;
});

const lockedAmount = computed(() => Boolean(props.lockAmount));

const orderPlanMode = computed(() => {
    if (!orderProjection.value) return null;
    const method = orderProjection.value.method;
    if (!method) return 'no_plan';
    if (method === 'Personalizado') return 'custom';
    return 'projected';
});

const pendingInstallments = computed(() => {
    const list = orderProjection.value?.installments || [];
    return list.filter((inst) => !inst.payment && inst.status !== 'paid' && inst.status !== 'on_time');
});

const targetInstallment = computed(() => {
    const list = pendingInstallments.value;
    if (props.preselectedInstallmentId) {
        const found = list.find((inst) => inst.id === Number(props.preselectedInstallmentId));
        if (found) return found;
    }
    return list[0] || null;
});

const preselectedInstallment = computed(() => {
    if (!props.preselectedInstallmentId) return null;
    const list = orderProjection.value?.installments || [];
    return list.find((inst) => inst.id === Number(props.preselectedInstallmentId)) || null;
});

const targetInstallmentAmount = computed(() => {
    const inst = targetInstallment.value;
    if (!inst) return null;
    const value = Number(inst.total_with_interest ?? inst.amount ?? 0);
    return Number.isFinite(value) ? round2(value) : null;
});

const liquidateAmount = computed(() => {
    const balance = selectedOrder.value?.pending_balance;
    if (balance !== null && balance !== undefined && Number(balance) > 0) {
        return round2(balance);
    }
    if (pendingInstallments.value.length) {
        return round2(pendingInstallments.value.reduce((sum, inst) => sum + Number(inst.amount || 0), 0));
    }
    return 0;
});

const effectiveAmount = computed(() => {
    if (orderPlanMode.value === 'projected') {
        if (paymentChoice.value === 'liquidate') return liquidateAmount.value;
        if (paymentChoice.value === 'next') return targetInstallmentAmount.value;
        return 0;
    }
    return Number(amount.value || 0);
});

const canSubmit = computed(() => {
    const clientOk = Boolean(fixedOrderId.value || selectedClient.value);
    return clientOk
        && Boolean(selectedOrderId.value)
        && orderPlanMode.value !== null
        && orderPlanMode.value !== 'no_plan'
        && Number(effectiveAmount.value) > 0
        && hasSignature.value
        && !submitting.value;
});

const planPaymentMethodOptions = [
    { label: 'Contado', value: 'Contado' },
    { label: '3 MSI', value: '3 MSI' },
    { label: '6 MSI', value: '6 MSI' },
    { label: '9 MSI', value: '9 MSI' },
    { label: '12 MSI', value: '12 MSI' },
    { label: 'Personalizado', value: 'Personalizado' },
];
const planMsiPlans = ['3 MSI', '6 MSI', '9 MSI', '12 MSI'];
const planIsMsi = computed(() => planMsiPlans.includes(planForm.value.payment_method));
const planPaymentDayOptions = Array.from({ length: 31 }, (_, i) => ({ label: `Día ${i + 1}`, value: i + 1 }));

const searchClients = (query) => {
    if (clientSearchTimer) clearTimeout(clientSearchTimer);
    const q = String(query || '').trim();
    clientQuery.value = q;

    if (q.length < 2) {
        clientSearchResults.value = [];
        clientSearchLoading.value = false;
        return;
    }

    clientSearchLoading.value = true;
    clientSearchTimer = setTimeout(async () => {
        try {
            const { data } = await axios.get(route('api.payment-receptions.clients'), { params: { q } });
            clientSearchResults.value = Array.isArray(data) ? data : [];
        } catch (error) {
            clientSearchResults.value = [];
        } finally {
            clientSearchLoading.value = false;
        }
    }, 300);
};

const loadRecentOrders = async () => {
    recentOrdersLoading.value = true;
    try {
        const { data } = await axios.get(route('api.payment-receptions.recent-orders'));
        recentOrders.value = Array.isArray(data) ? data : [];
    } catch (error) {
        recentOrders.value = [];
    } finally {
        recentOrdersLoading.value = false;
    }
};

const mapPendingOrders = (list) => (Array.isArray(list) ? list : []).map((order) => ({
    id: order.id,
    identifier: order.identifier,
    total_amount: Number(order.total_amount || 0),
    paid_amount: Number(order.paid_amount || 0),
    pending_balance: Number(order.pending_balance || 0),
    status: order.status,
    payment_method: order.payment_method || null,
    payment_plan: order.payment_plan || {},
    down_payment: Number(order.down_payment || 0),
}));

const resetOrderContext = () => {
    orderProjection.value = null;
    projectionError.value = null;
    loadingProjection.value = false;
    paymentChoice.value = null;
    amount.value = null;
};

const initPlanForm = () => {
    const order = selectedOrder.value;
    const plan = order?.payment_plan || {};

    planForm.value = {
        payment_method: order?.payment_method || null,
        down_payment: order?.down_payment ? Number(order.down_payment) : 0,
        payment_day: plan.payment_day ?? null,
        first_payment_month: plan.first_payment_month ?? null,
        proof: null,
    };
};

const applyOrderDefaults = () => {
    const mode = orderPlanMode.value;

    if (mode === 'no_plan') {
        initPlanForm();
        paymentChoice.value = null;
        return;
    }

    if (mode === 'projected') {
        if (props.preselectedLiquidate) {
            paymentChoice.value = liquidateAmount.value > 0
                ? 'liquidate'
                : (targetInstallment.value ? 'next' : null);
        } else if (targetInstallment.value) {
            paymentChoice.value = 'next';
        } else if (liquidateAmount.value > 0) {
            paymentChoice.value = 'liquidate';
        } else {
            paymentChoice.value = null;
        }
        return;
    }

    if (mode === 'custom') {
        paymentChoice.value = null;
        amount.value = presetAmount.value
            ?? (preselectedInstallment.value
                ? round2(preselectedInstallment.value.total_with_interest ?? preselectedInstallment.value.amount)
                : null);
    }
};

const loadOrderProjection = async (orderId) => {
    loadingProjection.value = true;
    projectionError.value = null;
    orderProjection.value = null;
    paymentChoice.value = null;

    try {
        const { data } = await axios.get(route('api.service-orders.installments', orderId));
        orderProjection.value = data || null;
    } catch (error) {
        projectionError.value = 'No se pudo cargar el plan de pagos de la orden.';
    } finally {
        loadingProjection.value = false;
    }

    applyOrderDefaults();
};

const loadOrders = async (clientId, preselectId = null) => {
    loadingOrders.value = true;
    ordersError.value = null;
    orders.value = [];
    selectedOrderId.value = null;
    resetOrderContext();

    try {
        const { data } = await axios.get(route('api.clients.pending-orders', clientId));
        orders.value = mapPendingOrders(data);

        const targetId = preselectId ?? props.preselectedOrderId;
        const preferred = targetId ? orders.value.find((order) => order.id === Number(targetId)) : null;

        if (preferred) {
            selectedOrderId.value = preferred.id;
        } else if (orders.value.length === 1) {
            selectedOrderId.value = orders.value[0].id;
        }

        if (selectedOrderId.value) {
            await loadOrderProjection(selectedOrderId.value);
        }
    } catch (error) {
        ordersError.value = 'No se pudieron cargar las órdenes pendientes del cliente.';
    } finally {
        loadingOrders.value = false;
    }
};

const refreshSelectedOrder = async () => {
    const orderId = selectedOrderId.value;
    if (!orderId || !selectedClient.value?.id) return;

    try {
        const { data } = await axios.get(route('api.clients.pending-orders', selectedClient.value.id));
        orders.value = mapPendingOrders(data);

        if (!orders.value.some((order) => order.id === orderId)) {
            selectedOrderId.value = null;
            resetOrderContext();
            return;
        }

        await loadOrderProjection(orderId);
    } catch (error) {
        ordersError.value = 'No se pudieron actualizar las órdenes del cliente.';
    }
};

const onClientSelected = async (value) => {
    const previousResults = clientSearchResults.value;
    selectedClientOption.value = value || null;
    clientQuery.value = '';
    clientSearchResults.value = [];
    notes.value = '';
    orders.value = [];
    selectedOrderId.value = null;
    resetOrderContext();

    if (!value) {
        selectedClient.value = null;
        return;
    }

    let preselectOrderId = null;
    const key = String(value);

    if (key.startsWith('order:')) {
        const orderId = Number(key.slice('order:'.length));
        const recent = recentOrders.value.find((row) => row.order_id === orderId);
        selectedClient.value = recent?.client ? { ...recent.client } : null;
        preselectOrderId = orderId;
    } else if (key.startsWith('client:')) {
        const clientId = Number(key.slice('client:'.length));
        const found = previousResults.find((client) => client.id === clientId);
        selectedClient.value = found ? { ...found } : null;
    } else {
        const found = previousResults.find((client) => client.id === Number(value));
        selectedClient.value = found ? { ...found } : null;
    }

    if (selectedClient.value?.id) {
        await loadOrders(selectedClient.value.id, preselectOrderId);
    }
};

const onOrderSelected = async (orderId) => {
    selectedOrderId.value = orderId;
    paymentChoice.value = null;
    notes.value = '';

    if (orderId) {
        await loadOrderProjection(orderId);
    } else {
        orderProjection.value = null;
    }
};

const selectPaymentChoice = (choice) => {
    paymentChoice.value = choice;
};

const onPlanProofChange = (options) => {
    planForm.value.proof = options.fileList.length > 0 ? options.fileList[0].file : null;
};

const savePlan = async () => {
    if (!planForm.value.payment_method) {
        notification.warning({ title: 'Atención', content: 'Selecciona un plan de pago.', duration: 3000 });
        return;
    }

    if (planIsMsi.value && (!planForm.value.payment_day || !planForm.value.first_payment_month)) {
        notification.warning({ title: 'Atención', content: 'Indica el día de pago y a partir de qué mes se proyectan las mensualidades.', duration: 4000 });
        return;
    }

    savingPlan.value = true;
    try {
        const formData = new FormData();
        formData.append('_method', 'PATCH');
        formData.append('payment_method', planForm.value.payment_method);
        formData.append('down_payment', planForm.value.down_payment || 0);
        if (planForm.value.payment_day) formData.append('payment_day', planForm.value.payment_day);
        if (planForm.value.first_payment_month) formData.append('first_payment_month', planForm.value.first_payment_month);
        if (planForm.value.proof) formData.append('proof', planForm.value.proof);

        await axios.post(route('api.service-orders.update-payment-method', selectedOrderId.value), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        notification.success({
            title: 'Plan de pago guardado',
            content: 'El plan de pago se guardó correctamente. Ya puedes registrar el pago.',
            duration: 3500,
        });

        await refreshSelectedOrder();
    } catch (error) {
        const errors = error.response?.data?.errors;
        const msg = error.response?.data?.error
            || errors?.payment_day?.[0]
            || errors?.first_payment_month?.[0]
            || 'No se pudo guardar el plan de pago.';

        notification.error({ title: 'Error', content: msg, duration: 4500 });
    } finally {
        savingPlan.value = false;
    }
};

const removePhoto = () => {
    photoFile.value = null;
    if (photoPreview.value) {
        URL.revokeObjectURL(photoPreview.value);
        photoPreview.value = null;
    }
    if (photoInput.value) {
        photoInput.value.value = '';
    }
};

const onPhotoChange = (event) => {
    const file = event.target.files?.[0] || null;
    if (!file) {
        removePhoto();
        return;
    }

    if (!file.type?.startsWith('image/')) {
        notification.warning({ title: 'Archivo no válido', content: 'Selecciona una imagen (JPG, PNG o WEBP).', duration: 3000 });
        removePhoto();
        return;
    }

    if (file.size > 8 * 1024 * 1024) {
        notification.warning({ title: 'Imagen muy pesada', content: 'La foto no debe superar 8 MB.', duration: 3000 });
        removePhoto();
        return;
    }

    photoFile.value = file;
    if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
    photoPreview.value = URL.createObjectURL(file);
};

const resetForm = () => {
    selectedClient.value = hasFixedClient.value ? normalizeClient(props.client) : null;
    selectedClientOption.value = null;
    clientQuery.value = '';
    clientSearchResults.value = [];
    recentOrders.value = [];
    orders.value = [];
    selectedOrderId.value = null;
    ordersError.value = null;
    loadingOrders.value = false;
    resetOrderContext();
    notes.value = '';
    hasSignature.value = false;
    savingPlan.value = false;
    planForm.value = {
        payment_method: null,
        down_payment: 0,
        payment_day: null,
        first_payment_month: null,
        proof: null,
    };
    removePhoto();
    nextTick(() => signaturePad.value?.clear?.());
};

watch(() => props.show, async (visible) => {
    if (!visible) return;

    await nextTick();
    resetForm();

    if (showClientSearch.value) {
        loadRecentOrders();
    }

    if (fixedOrderId.value) {
        if (selectedClient.value?.id) {
            await loadOrders(selectedClient.value.id, fixedOrderId.value);
        }

        if (!selectedOrderId.value) {
            orders.value = [{
                id: fixedOrderId.value,
                identifier: `OS #${fixedOrderId.value}`,
                total_amount: 0,
                paid_amount: 0,
                pending_balance: 0,
                status: null,
                payment_method: null,
                payment_plan: {},
                down_payment: 0,
            }];
            selectedOrderId.value = fixedOrderId.value;
            await loadOrderProjection(fixedOrderId.value);
        }
    } else if (selectedClient.value?.id) {
        await loadOrders(selectedClient.value.id, props.preselectedOrderId);
    }
});

const close = () => {
    emit('update:show', false);
    emit('close');
};

const submit = async () => {
    if (!fixedOrderId.value && !selectedClient.value) {
        notification.warning({ title: 'Atención', content: 'Selecciona el cliente.', duration: 3000 });
        return;
    }

    if (!selectedOrderId.value) {
        notification.warning({ title: 'Atención', content: 'Selecciona la orden de servicio a la que pertenece el pago.', duration: 3000 });
        return;
    }

    if (orderPlanMode.value === 'no_plan') return;

    if (!(Number(effectiveAmount.value) > 0)) {
        notification.warning({ title: 'Atención', content: 'Selecciona el pago a registrar o ingresa un monto mayor a cero.', duration: 3500 });
        return;
    }

    const signature = signaturePad.value?.toDataURL?.();
    if (!signature) {
        notification.error({ title: 'Firma requerida', content: 'Captura tu firma digital para registrar la recepción del efectivo.', duration: 3500 });
        return;
    }

    if (!photoFile.value) {
        notification.error({ title: 'Foto requerida', content: 'Adjunta la foto del efectivo o comprobante para registrar el pago.', duration: 3500 });
        return;
    }

    submitting.value = true;
    try {
        const formData = new FormData();
        formData.append('service_order_id', selectedOrderId.value);
        formData.append('amount', round2(effectiveAmount.value));

        if (orderPlanMode.value === 'projected') {
            if (paymentChoice.value === 'next' && targetInstallment.value) {
                formData.append('payment_installment_id', targetInstallment.value.id);
            } else if (paymentChoice.value === 'liquidate') {
                formData.append('liquidate', 1);
            }
        } else if (orderPlanMode.value === 'custom') {
            // Plan personalizado: si viene una cuota proyectada seleccionada, se liga el pago.
            const linked = preselectedInstallment.value;
            if (linked && !linked.payment && linked.status !== 'paid' && linked.status !== 'on_time') {
                formData.append('payment_installment_id', linked.id);
            }
        }

        formData.append('signature', signature);
        formData.append('photo', photoFile.value);
        if (notes.value?.trim()) formData.append('notes', notes.value.trim());

        const { data } = await axios.post(route('payment-receptions.store'), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        notification.success({
            title: 'Abono pendiente por confirmar',
            content: data.message || 'El abono quedó pendiente por confirmar y no se reflejará en el saldo del cliente hasta que se confirme.',
            duration: 6000,
        });

        emit('created', data.payment_reception);
        close();
    } catch (error) {
        const errors = error.response?.data?.errors;
        const sessionExpired = [401, 419].includes(error.response?.status);
        const msg = sessionExpired
            ? 'Tu sesión expiró. Recarga la página e intenta de nuevo.'
            : (error.response?.data?.message
                || errors?.signature?.[0]
                || errors?.photo?.[0]
                || errors?.amount?.[0]
                || errors?.service_order_id?.[0]
                || errors?.payment_installment_id?.[0]
                || errors?.liquidate?.[0]
                || 'No se pudo registrar la recepción del pago.');

        notification.error({ title: 'Error', content: msg, duration: 4500 });
    } finally {
        submitting.value = false;
    }
};

onBeforeUnmount(() => {
    if (clientSearchTimer) clearTimeout(clientSearchTimer);
    if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
});
</script>

<template>
    <NModal :show="show" @update:show="(value) => emit('update:show', value)">
        <NCard
            style="width: 620px; max-width: 96vw; border-radius: 0.9rem;"
            :title="modalTitle"
            :bordered="false"
            size="small"
            role="dialog"
            aria-modal="true"
        >
            <template #header-extra>
                <NButton circle size="small" quaternary @click="close">
                    <template #icon><NIcon><CloseOutline /></NIcon></template>
                </NButton>
            </template>

            <div class="space-y-3 max-h-[72vh] overflow-y-auto pr-1">
                <!-- Contexto: cliente fijo y/o orden fija -->
                <div
                    v-if="hasFixedClient || fixedOrderId"
                    class="bg-indigo-50 border border-indigo-100 rounded-xl px-3 py-2.5 flex items-center gap-3"
                >
                    <div class="w-9 h-9 rounded-lg bg-white text-indigo-600 flex items-center justify-center shadow-sm flex-shrink-0">
                        <NIcon size="18"><CashOutline /></NIcon>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase tracking-widest text-indigo-400 leading-none">
                            Pago en efectivo
                        </div>
                        <div class="text-sm font-bold text-indigo-900 truncate leading-tight mt-0.5">
                            {{ selectedClient?.name || 'Cliente' }}
                        </div>
                        <div class="text-[11px] text-indigo-500 flex flex-wrap gap-x-2 gap-y-0.5 mt-0.5">
                            <span v-if="selectedClient?.tax_id">RFC: {{ selectedClient.tax_id }}</span>
                            <span v-if="selectedClient?.phone">{{ selectedClient.phone }}</span>
                            <span v-if="fixedOrderId" class="font-semibold">OS #{{ fixedOrderId }}</span>
                            <span v-if="installmentLabel" class="font-semibold">{{ installmentLabel }}</span>
                        </div>
                    </div>
                </div>

                <!-- Búsqueda de cliente (modo Dashboard): últimas 15 órdenes o búsqueda al escribir -->
                <NFormItem v-if="showClientSearch" label="Últimas órdenes de servicio o buscar cliente" required :show-feedback="false">
                    <NSelect
                        :value="selectedClientOption"
                        :options="clientOptions"
                        filterable
                        remote
                        clearable
                        :loading="clientSearchLoading || recentOrdersLoading"
                        placeholder="Últimas 15 órdenes de servicio · escribe nombre, RFC o teléfono para buscar"
                        size="medium"
                        @search="searchClients"
                        @update:value="onClientSelected"
                    />
                </NFormItem>

                <!-- Selección de orden (cliente con órdenes pendientes) -->
                <template v-if="showOrderSelect">
                    <div v-if="selectedClient && loadingOrders" class="flex items-center gap-2 text-xs text-gray-500 py-1">
                        <NSpin :size="14" /> Cargando órdenes pendientes...
                    </div>
                    <NAlert v-else-if="ordersError" type="error" :bordered="false">{{ ordersError }}</NAlert>
                    <NAlert v-else-if="selectedClient && !orders.length" type="success" :bordered="false">
                        Este cliente no tiene órdenes de servicio con saldo pendiente.
                    </NAlert>
                    <NFormItem v-else-if="selectedClient && orders.length" label="Orden de servicio" required :show-feedback="false">
                        <NSelect
                            :value="selectedOrderId"
                            :options="orderOptions"
                            placeholder="Selecciona la orden a la que pertenece el pago"
                            size="medium"
                            :disabled="Boolean(preselectedInstallmentId)"
                            @update:value="onOrderSelected"
                        />
                    </NFormItem>
                </template>

                <template v-if="selectedOrderId && selectedOrder">
                    <!-- Resumen de la orden -->
                    <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-3 grid grid-cols-3 gap-2 text-center">
                        <div>
                            <div class="text-[10px] font-bold uppercase text-gray-400">Total</div>
                            <div class="text-sm font-bold text-gray-800">{{ formatCurrency(selectedOrder.total_amount) }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase text-emerald-500">Pagado</div>
                            <div class="text-sm font-bold text-emerald-600">{{ formatCurrency(selectedOrder.paid_amount) }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase text-red-400">Pendiente</div>
                            <div class="text-sm font-black text-red-600">{{ formatCurrency(selectedOrder.pending_balance) }}</div>
                        </div>
                    </div>

                    <div v-if="loadingProjection" class="py-6 flex justify-center">
                        <NSpin size="medium" />
                    </div>

                    <NAlert v-else-if="projectionError" type="error" :bordered="false">{{ projectionError }}</NAlert>

                    <!-- SIN PLAN DE PAGO: mostrar campos para agregarlo -->
                    <template v-else-if="orderPlanMode === 'no_plan'">
                        <NAlert type="warning" :bordered="false">
                            <template #icon><NIcon><AlertCircleOutline /></NIcon></template>
                            Esta orden de servicio no cuenta con plan de pago. Agrégalo para poder registrar el pago.
                        </NAlert>

                        <div class="rounded-xl border border-gray-200 p-3 space-y-4">
                            <div class="text-xs font-bold uppercase tracking-wider text-gray-400">Agregar plan de pago</div>

                            <NFormItem label="Método de pago" required :show-feedback="false">
                                <NSelect
                                    v-model:value="planForm.payment_method"
                                    :options="planPaymentMethodOptions"
                                    placeholder="Seleccionar..."
                                />
                            </NFormItem>

                            <NFormItem label="Anticipo (opcional)" :show-feedback="false">
                                <NInputNumber v-model:value="planForm.down_payment" :min="0" :precision="2" class="w-full">
                                    <template #prefix>$</template>
                                </NInputNumber>
                            </NFormItem>

                            <template v-if="planIsMsi">
                                <NAlert type="info" :bordered="false">
                                    <span class="text-xs">
                                        La proyección se generará con el día de pago elegido, empezando en el mes indicado.
                                    </span>
                                </NAlert>
                                <NFormItem label="Día de pago" :show-feedback="false">
                                    <NSelect
                                        v-model:value="planForm.payment_day"
                                        :options="planPaymentDayOptions"
                                        placeholder="Día del mes"
                                    />
                                </NFormItem>
                                <NFormItem label="A partir de qué mes" :show-feedback="false">
                                    <NDatePicker
                                        v-model:formatted-value="planForm.first_payment_month"
                                        type="month"
                                        value-format="yyyy-MM"
                                        placeholder="Mes de la primera mensualidad"
                                        class="w-full"
                                    />
                                </NFormItem>
                            </template>

                            <NFormItem label="Comprobante de anticipo (opcional)" :show-feedback="false">
                                <NUpload
                                    :max="1"
                                    :default-upload="false"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    class="w-full"
                                    @change="onPlanProofChange"
                                >
                                    <NUploadDragger class="bg-gray-50/50 hover:bg-indigo-50/30 transition-colors border border-dashed border-gray-300">
                                        <div class="flex items-center justify-center gap-3 py-1">
                                            <NIcon size="22" :depth="3" class="text-indigo-400">
                                                <CloudUploadOutline />
                                            </NIcon>
                                            <div class="text-left">
                                                <p class="text-xs font-bold text-gray-700">Clic o arrastra el comprobante</p>
                                                <p class="text-[9px] text-gray-400 uppercase">PDF, JPG o PNG</p>
                                            </div>
                                        </div>
                                    </NUploadDragger>
                                </NUpload>
                            </NFormItem>
                        </div>
                    </template>

                    <template v-else>
                        <!-- PLAN CON PAGOS PROYECTADOS: próximo pago o liquidar servicio -->
                        <div v-if="orderPlanMode === 'projected'" class="space-y-2">
                            <div class="text-xs font-bold uppercase tracking-wider text-gray-400">Pago a registrar</div>

                            <div v-if="!targetInstallment && !(liquidateAmount > 0)" class="text-xs text-amber-600">
                                Esta orden no tiene pagos proyectados pendientes.
                            </div>

                            <button
                                type="button"
                                v-if="targetInstallment"
                                class="w-full text-left rounded-xl border p-3 transition-colors"
                                :class="paymentChoice === 'next'
                                    ? 'border-indigo-400 bg-indigo-50/70 ring-1 ring-indigo-300'
                                    : 'border-gray-200 hover:border-indigo-200'"
                                @click="selectPaymentChoice('next')"
                            >
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-gray-900">
                                            Próximo pago · {{ targetInstallment.label }}
                                        </div>
                                        <div class="text-[11px] text-gray-500">
                                            Fecha proyectada: {{ formatDate(targetInstallment.projected_date) }}
                                        </div>
                                        <div v-if="targetInstallment.interest > 0" class="text-[10px] text-red-500 font-semibold mt-0.5">
                                            Incluye {{ formatCurrency(targetInstallment.interest) }} de interés moratorio
                                        </div>
                                    </div>
                                    <div class="text-base font-black text-gray-900 whitespace-nowrap">
                                        {{ formatCurrency(targetInstallmentAmount) }}
                                    </div>
                                </div>
                            </button>

                            <button
                                type="button"
                                v-if="liquidateAmount > 0"
                                class="w-full text-left rounded-xl border p-3 transition-colors"
                                :class="paymentChoice === 'liquidate'
                                    ? 'border-indigo-400 bg-indigo-50/70 ring-1 ring-indigo-300'
                                    : 'border-gray-200 hover:border-indigo-200'"
                                @click="selectPaymentChoice('liquidate')"
                            >
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-gray-900">Liquidar servicio</div>
                                        <div class="text-[11px] text-gray-500">Paga todas las cuotas pendientes de la orden</div>
                                    </div>
                                    <div class="text-base font-black text-gray-900 whitespace-nowrap">
                                        {{ formatCurrency(liquidateAmount) }}
                                    </div>
                                </div>
                            </button>
                        </div>

                        <!-- PLAN PERSONALIZADO: monto libre -->
                        <div v-else-if="orderPlanMode === 'custom'">
                            <NFormItem label="Monto a abonar" required :show-feedback="false">
                                <NInputNumber
                                    v-model:value="amount"
                                    :min="0.01"
                                    :precision="2"
                                    size="large"
                                    class="w-full"
                                    placeholder="0.00"
                                    :disabled="lockedAmount"
                                >
                                    <template #prefix>$</template>
                                </NInputNumber>
                            </NFormItem>
                            <div class="text-[11px] text-gray-500 mt-1">
                                Plan personalizado: puedes registrar el abono por la cantidad que desees.
                                <span v-if="selectedOrder?.pending_balance > 0">
                                    Saldo pendiente: <strong class="text-gray-700">{{ formatCurrency(selectedOrder.pending_balance) }}</strong>
                                </span>
                            </div>
                        </div>

                        <!-- Firma obligatoria -->
                        <SignaturePad
                            ref="signaturePad"
                            :active="show"
                            required
                            label="Firma de quien recibe el efectivo"
                            @change="hasSignature = $event"
                        />

                        <!-- Foto obligatoria -->
                        <div class="rounded-xl border border-gray-200 p-3">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-sm font-semibold text-gray-800">Foto del efectivo o comprobante</span>
                                <span class="text-[10px] font-bold uppercase tracking-wide text-red-500">Obligatorio</span>
                            </div>

                            <div v-if="photoPreview" class="flex items-center gap-3">
                                <img :src="photoPreview" alt="Foto del pago" class="w-20 h-20 object-cover rounded-lg border border-gray-200" />
                                <div class="min-w-0">
                                    <div class="text-xs text-gray-600 truncate">{{ photoFile?.name }}</div>
                                    <NButton size="tiny" secondary type="error" class="mt-1.5" @click="removePhoto">
                                        <template #icon><NIcon><TrashOutline /></NIcon></template>
                                        Quitar foto
                                    </NButton>
                                </div>
                            </div>

                            <label
                                v-else
                                class="flex items-center justify-center gap-2 border border-dashed border-gray-300 rounded-lg py-3 cursor-pointer hover:bg-gray-50 transition-colors"
                            >
                                <input ref="photoInput" type="file" accept="image/*" class="hidden" @change="onPhotoChange" />
                                <NIcon size="20" class="text-indigo-400"><CloudUploadOutline /></NIcon>
                                <span class="text-xs font-medium text-gray-600">Tomar foto o elegir imagen</span>
                            </label>
                        </div>

                        <!-- Notas opcionales -->
                        <NFormItem label="Notas (opcional)" :show-feedback="false">
                            <NInput
                                v-model:value="notes"
                                size="small"
                                placeholder="Ej. Pago de mensualidad 3"
                                :maxlength="500"
                            />
                        </NFormItem>
                    </template>
                </template>
            </div>

            <template #footer>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <span class="text-[11px] text-gray-400 flex items-center gap-1">
                        <NIcon><PersonOutline /></NIcon>
                        <template v-if="orderPlanMode === 'no_plan'">
                            Guarda el plan de pago para continuar.
                        </template>
                        <template v-else>
                            El abono quedará como "Pendiente por confirmar" y no se reflejará en el saldo hasta que se confirme.
                        </template>
                    </span>
                    <div class="flex justify-end gap-2">
                        <NButton @click="close" :disabled="submitting || savingPlan">Cancelar</NButton>
                        <NButton
                            v-if="orderPlanMode === 'no_plan'"
                            type="primary"
                            :loading="savingPlan"
                            :disabled="!planForm.payment_method || savingPlan"
                            @click="savePlan"
                        >
                            <template #icon><NIcon><CheckmarkCircleOutline /></NIcon></template>
                            Guardar plan de pago
                        </NButton>
                        <NButton
                            v-else
                            type="primary"
                            :loading="submitting"
                            :disabled="!canSubmit"
                            @click="submit"
                        >
                            <template #icon><NIcon><CashOutline /></NIcon></template>
                            Registrar pago
                        </NButton>
                    </div>
                </div>
            </template>
        </NCard>
    </NModal>
</template>

<style scoped>
:deep(.n-card-header) {
    padding-bottom: 10px;
}
:deep(.n-card__content) {
    padding-top: 0;
}
:deep(.n-form-item) {
    margin-bottom: 0;
}
:deep(.n-form-item-label) {
    font-size: 12px;
    padding-bottom: 2px !important;
}
</style>
