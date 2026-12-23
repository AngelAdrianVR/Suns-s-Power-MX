<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from 'vue';
import {
    NModal, NCard, NFormItem, NSelect, NInputNumber, NInput, NButton,
    NIcon, NSpin, NAlert, createDiscreteApi
} from 'naive-ui';
import {
    CashOutline, CloseOutline, CloudUploadOutline, TrashOutline, PersonOutline
} from '@vicons/ionicons5';
import axios from 'axios';
import SignaturePad from '@/Components/MyComponents/SignaturePad.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    client: { type: Object, default: null },
    orderId: { type: Number, default: null },
    preselectedOrderId: { type: Number, default: null },
    modalTitle: { type: String, default: 'Registrar pago en efectivo' },
});

const emit = defineEmits(['update:show', 'created', 'close']);

const { notification } = createDiscreteApi(['notification']);

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value || 0));
const round2 = (value) => Math.round((Number(value || 0) + Number.EPSILON) * 100) / 100;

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
const clientSearchResults = ref([]);
const clientSearchLoading = ref(false);
let clientSearchTimer = null;

const orders = ref([]);
const loadingOrders = ref(false);
const ordersError = ref(null);
const selectedOrderId = ref(null);

const amount = ref(null);
const notes = ref('');
const signaturePad = ref(null);
const hasSignature = ref(false);
const photoFile = ref(null);
const photoPreview = ref(null);
const photoInput = ref(null);
const submitting = ref(false);

const showClientSearch = computed(() => !hasFixedClient.value);
const showOrderSelect = computed(() => !fixedOrderId.value);

const clientOptionLabel = (client) => {
    const parts = [client.name];
    if (client.tax_id) parts.push(`RFC: ${client.tax_id}`);
    if (client.phone) parts.push(client.phone);
    return parts.join(' · ');
};

const clientOptions = computed(() => {
    const list = clientSearchResults.value.map((client) => ({
        value: client.id,
        label: clientOptionLabel(client),
    }));

    if (selectedClient.value?.id && !list.some((option) => option.value === selectedClient.value.id)) {
        list.unshift({
            value: selectedClient.value.id,
            label: clientOptionLabel(selectedClient.value),
        });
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

const canSubmit = computed(() => {
    const clientOk = Boolean(fixedOrderId.value || selectedClient.value);
    return clientOk
        && Boolean(selectedOrderId.value)
        && Number(amount.value) > 0
        && hasSignature.value
        && !submitting.value;
});

const searchClients = (query) => {
    if (clientSearchTimer) clearTimeout(clientSearchTimer);
    const q = String(query || '').trim();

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

const loadOrders = async (clientId, preselectId = null) => {
    loadingOrders.value = true;
    ordersError.value = null;
    orders.value = [];
    selectedOrderId.value = null;

    try {
        const { data } = await axios.get(route('api.clients.pending-orders', clientId));
        orders.value = Array.isArray(data)
            ? data.map((order) => ({
                id: order.id,
                identifier: order.identifier,
                total_amount: Number(order.total_amount || 0),
                paid_amount: Number(order.paid_amount || 0),
                pending_balance: Number(order.pending_balance || 0),
                status: order.status,
            }))
            : [];

        const targetId = preselectId ?? props.preselectedOrderId;
        const preferred = targetId ? orders.value.find((order) => order.id === Number(targetId)) : null;

        if (preferred) {
            selectedOrderId.value = preferred.id;
            amount.value = round2(preferred.pending_balance);
        } else if (orders.value.length === 1) {
            selectedOrderId.value = orders.value[0].id;
            amount.value = round2(orders.value[0].pending_balance);
        }
    } catch (error) {
        ordersError.value = 'No se pudieron cargar las órdenes pendientes del cliente.';
    } finally {
        loadingOrders.value = false;
    }
};

const onClientSelected = async (clientId) => {
    if (!clientId) {
        selectedClient.value = null;
        clientSearchResults.value = [];
        orders.value = [];
        selectedOrderId.value = null;
        amount.value = null;
        return;
    }

    const found = clientSearchResults.value.find((client) => client.id === clientId);
    selectedClient.value = found ? { ...found } : null;

    orders.value = [];
    selectedOrderId.value = null;
    amount.value = null;
    notes.value = '';

    if (selectedClient.value) {
        await loadOrders(selectedClient.value.id);
    }
};

const onOrderSelected = (orderId) => {
    selectedOrderId.value = orderId;
    const order = orders.value.find((item) => item.id === orderId);
    if (order && order.pending_balance !== null && order.pending_balance !== undefined) {
        amount.value = round2(order.pending_balance);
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
    clientSearchResults.value = [];
    orders.value = [];
    selectedOrderId.value = null;
    ordersError.value = null;
    loadingOrders.value = false;
    amount.value = null;
    notes.value = '';
    hasSignature.value = false;
    removePhoto();
    nextTick(() => signaturePad.value?.clear?.());
};

watch(() => props.show, async (visible) => {
    if (!visible) return;

    await nextTick();
    resetForm();

    if (fixedOrderId.value) {
        orders.value = [{
            id: fixedOrderId.value,
            identifier: `OS #${fixedOrderId.value}`,
            pending_balance: null,
        }];
        selectedOrderId.value = fixedOrderId.value;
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

    if (!amount.value || Number(amount.value) <= 0) {
        notification.warning({ title: 'Atención', content: 'Ingresa un monto mayor a cero.', duration: 3000 });
        return;
    }

    const signature = signaturePad.value?.toDataURL?.();
    if (!signature) {
        notification.error({ title: 'Firma requerida', content: 'Captura tu firma digital para registrar la recepción del efectivo.', duration: 3500 });
        return;
    }

    submitting.value = true;
    try {
        const formData = new FormData();
        formData.append('service_order_id', selectedOrderId.value);
        formData.append('amount', round2(amount.value));
        formData.append('signature', signature);
        if (notes.value?.trim()) formData.append('notes', notes.value.trim());
        if (photoFile.value) formData.append('photo', photoFile.value);

        const { data } = await axios.post(route('payment-receptions.store'), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        notification.success({
            title: 'Recepción registrada',
            content: data.message || 'El pago quedó pendiente de traspaso y confirmación por Gerencia.',
            duration: 4500,
        });

        emit('created', data.payment_reception);
        close();
    } catch (error) {
        const errors = error.response?.data?.errors;
        const msg = error.response?.data?.message
            || errors?.signature?.[0]
            || errors?.photo?.[0]
            || errors?.amount?.[0]
            || errors?.service_order_id?.[0]
            || 'No se pudo registrar la recepción del pago.';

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
            style="width: 580px; max-width: 95vw; border-radius: 0.9rem;"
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

            <div class="space-y-3">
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
                        </div>
                    </div>
                </div>

                <!-- Búsqueda de cliente (modo Dashboard) -->
                <NFormItem v-if="showClientSearch" label="Cliente (nombre, RFC o teléfono)" required :show-feedback="false">
                    <NSelect
                        :value="selectedClient?.id ?? null"
                        :options="clientOptions"
                        filterable
                        remote
                        clearable
                        :loading="clientSearchLoading"
                        placeholder="Escribe nombre, RFC o teléfono..."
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
                            @update:value="onOrderSelected"
                        />
                    </NFormItem>
                </template>

                <!-- Monto -->
                <div>
                    <NFormItem label="Monto recibido" required :show-feedback="false">
                        <NInputNumber
                            v-model:value="amount"
                            :min="0.01"
                            :precision="2"
                            size="large"
                            class="w-full"
                            placeholder="0.00"
                            :disabled="!selectedOrderId"
                        >
                            <template #prefix>$</template>
                        </NInputNumber>
                    </NFormItem>
                    <div v-if="selectedOrder?.pending_balance !== null && selectedOrder?.pending_balance !== undefined" class="text-[11px] text-gray-500 mt-1">
                        Saldo pendiente de la orden:
                        <strong class="text-gray-700">{{ formatCurrency(selectedOrder.pending_balance) }}</strong>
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

                <!-- Foto opcional -->
                <div class="rounded-xl border border-gray-200 p-3">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-sm font-semibold text-gray-800">Foto del efectivo o comprobante</span>
                        <span class="text-[10px] font-bold uppercase tracking-wide text-gray-400">Opcional</span>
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
            </div>

            <template #footer>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <span class="text-[11px] text-gray-400 flex items-center gap-1">
                        <NIcon><PersonOutline /></NIcon>
                        La recepción queda pendiente de confirmación por Gerencia.
                    </span>
                    <div class="flex justify-end gap-2">
                        <NButton @click="close" :disabled="submitting">Cancelar</NButton>
                        <NButton
                            type="primary"
                            :loading="submitting"
                            :disabled="!canSubmit"
                            @click="submit"
                        >
                            <template #icon><NIcon><CashOutline /></NIcon></template>
                            Registrar recepción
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
