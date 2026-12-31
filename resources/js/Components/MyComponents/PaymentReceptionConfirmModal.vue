<script setup>
import { ref, computed, watch, nextTick } from 'vue';
import {
    NModal, NCard, NButton, NIcon, NTag, NAlert, NRadioGroup, NRadio,
    NInput, NSpin, createDiscreteApi
} from 'naive-ui';
import {
    CloseOutline, CheckmarkCircleOutline, AlertCircleOutline, CashOutline,
    ShieldCheckmarkOutline, CreateOutline, EyeOutline
} from '@vicons/ionicons5';
import axios from 'axios';
import { usePermissions } from '@/Composables/usePermissions';
import SignaturePad from '@/Components/MyComponents/SignaturePad.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    reception: { type: Object, default: null },
    // Pago del historial del cliente (se usa cuando no existe recepción con confirmación)
    payment: { type: Object, default: null },
    client: { type: Object, default: null },
    serviceOrder: { type: Object, default: null },
});

const emit = defineEmits(['update:show', 'updated', 'cancelled']);

const { notification, dialog } = createDiscreteApi(['notification', 'dialog']);
const { hasPermission } = usePermissions();

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value || 0));

const formatDate = (value) => {
    if (!value) return '—';
    const clean = String(value).trim().split(' ')[0].split('T')[0];
    const date = new Date(`${clean}T12:00:00`);
    if (Number.isNaN(date.getTime())) return String(value);
    return date.toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
};

const roleLabel = (key) => {
    if (key === 'comercial') return 'Gerente Comercial';
    if (key === 'operaciones') return 'Gerente de Operaciones';
    return 'Director General';
};

const current = ref(null);
const signaturePad = ref(null);
const hasSignature = ref(false);
const amountMatches = ref(true);
const actionNotes = ref('');
const selectedManagementRole = ref(null);
const submitting = ref(false);

const status = computed(() => current.value?.status || null);
const isLegacyPayment = computed(() => current.value?.has_confirmation_info === false);
const modalTitle = computed(() => (isLegacyPayment.value ? 'Confirmación de pago' : 'Confirmación de pago en efectivo'));
const isPendingManagement = computed(() => ['recibido', 'en_gerencia'].includes(status.value));

const canViewClientDetails = computed(() =>
    hasPermission('clients.index') && Boolean(current.value?.client?.id)
);
const canViewServiceOrderDetails = computed(() =>
    hasPermission('service_orders.index') && Boolean(current.value?.service_order?.id)
);

const cancelling = ref(false);

const availableManagementRoles = computed(() => {
    if (!isPendingManagement.value) return [];
    const roles = current.value?.can?.management_roles;
    return Array.isArray(roles) ? roles : [];
});

const availableRoleOptions = computed(() => availableManagementRoles.value.map((key) => ({
    value: key,
    label: roleLabel(key),
})));

const canSignManagement = computed(() => isPendingManagement.value && availableManagementRoles.value.length > 0);
const canResolve = computed(() => current.value?.can?.resolve === true);
const canConfirm = computed(() => current.value?.can?.confirm === true);

const actionMode = computed(() => {
    if (canSignManagement.value) return 'management';
    if (canResolve.value) return 'resolve';
    if (canConfirm.value) return 'confirm';
    return null;
});

const currentManagementRoleLabel = computed(() => {
    if (selectedManagementRole.value) return roleLabel(selectedManagementRole.value);
    if (availableManagementRoles.value.length === 1) return roleLabel(availableManagementRoles.value[0]);
    return null;
});

const actionConfig = computed(() => {
    switch (actionMode.value) {
        case 'management':
            return {
                title: 'Confirmación de Gerencia',
                description: 'Firma con tu rol e indica si el monto recibido coincide con lo registrado. Basta la firma de un gerente para continuar.',
                buttonLabel: currentManagementRoleLabel.value
                    ? `Firmar como ${currentManagementRoleLabel.value}`
                    : 'Firmar confirmación',
                signatureLabel: currentManagementRoleLabel.value
                    ? `Firma · ${currentManagementRoleLabel.value}`
                    : 'Firma de Gerencia',
                endpoint: 'payment-receptions.gerencia-confirm',
            };
        case 'resolve':
            return {
                title: 'Resolver irregularidad',
                description: 'Director General describe y firma la resolución de la irregularidad.',
                buttonLabel: 'Resolver irregularidad',
                signatureLabel: 'Firma · Director General',
                endpoint: 'payment-receptions.resolve',
            };
        case 'confirm':
            return {
                title: 'Confirmación de recibido',
                description: 'Director General confirma con su firma. El pago se registrará en la orden y se actualizará el saldo del cliente.',
                buttonLabel: 'Confirmar recibido',
                signatureLabel: 'Firma · Director General',
                endpoint: 'payment-receptions.confirm',
            };
        default:
            return null;
    }
});

const managementRoles = computed(() => current.value?.management_roles || []);

const pendingRoleLabels = computed(() => managementRoles.value
    .filter((role) => !role.signed)
    .map((role) => role.role_label));

const waitMessage = computed(() => {
    if (!current.value || actionMode.value) return null;

    if (isPendingManagement.value) {
        if (pendingRoleLabels.value.length) {
            return `Pendiente de confirmación por Gerencia. Basta la firma de un gerente (${pendingRoleLabels.value.join(' o ')}).`;
        }
        return 'Pendiente de confirmación por Gerencia.';
    }

    if (status.value === 'irregularidad') {
        return 'Irregularidad registrada. Pendiente de resolución por Director General.';
    }

    if (status.value === 'en_confirmacion') {
        return 'Pendiente de confirmación de recibido por Director General.';
    }

    return null;
});

const statusBadgeClass = (value) => ({
    recibido: 'bg-blue-50 text-blue-600',
    en_gerencia: 'bg-blue-50 text-blue-600',
    irregularidad: 'bg-red-50 text-red-600',
    en_confirmacion: 'bg-amber-50 text-amber-700',
    confirmado: 'bg-emerald-50 text-emerald-700',
}[value] || 'bg-gray-100 text-gray-600');

const canSubmitAction = computed(() => {
    if (!actionMode.value || !hasSignature.value || submitting.value) return false;

    if (actionMode.value === 'management') {
        if (availableManagementRoles.value.length > 1 && !selectedManagementRole.value) return false;
        if (!amountMatches.value && !actionNotes.value.trim()) return false;
    }

    if (actionMode.value === 'resolve') {
        if (!actionNotes.value.trim()) return false;
    }

    return true;
});

const syncSelectedRole = () => {
    if (availableManagementRoles.value.length === 1) {
        selectedManagementRole.value = availableManagementRoles.value[0];
    } else {
        selectedManagementRole.value = null;
    }
};

const resetActionState = () => {
    hasSignature.value = false;
    amountMatches.value = true;
    actionNotes.value = '';
    syncSelectedRole();
    nextTick(() => signaturePad.value?.clear?.());
};

const buildLegacyReception = (payment) => {
    const client = props.client;
    const contacts = Array.isArray(client?.contacts) ? client.contacts : [];
    const primaryContact = contacts.find((contact) => contact.is_primary) || contacts[0] || null;

    const order = props.serviceOrder && Number(props.serviceOrder.id) === Number(payment.service_order_id)
        ? props.serviceOrder
        : payment.service_order;

    return {
        id: null,
        payment_id: payment.id ?? null,
        status: null,
        status_label: null,
        status_color: 'default',
        amount: Number(payment.amount || 0),
        method: payment.method || null,
        payment_date: payment.payment_date || null,
        notes: payment.notes || null,
        reference: payment.reference || null,
        client: client ? {
            id: client.id,
            name: client.name,
            tax_id: client.tax_id || null,
            phone: primaryContact?.phone || null,
        } : null,
        service_order: order ? {
            id: order.id,
            identifier: `OS #${order.id}`,
            service_number: order.service_number || null,
        } : (payment.service_order_id ? {
            id: payment.service_order_id,
            identifier: `OS #${payment.service_order_id}`,
            service_number: null,
        } : null),
        payment_installment: null,
        received_by: null,
        created_at: null,
        management_roles: [],
        signatures: [],
        has_confirmation_info: false,
        can: { sign_management: false, management_roles: [], resolve: false, confirm: false },
    };
};

const applySource = () => {
    if (props.reception) {
        current.value = JSON.parse(JSON.stringify(props.reception));
    } else if (props.payment) {
        current.value = buildLegacyReception(props.payment);
    } else {
        current.value = null;
    }
    syncSelectedRole();
};

watch([() => props.reception, () => props.payment], applySource, { immediate: true, deep: true });

watch(() => props.show, (visible) => {
    if (!visible) return;
    applySource();
    resetActionState();
});

watch(availableManagementRoles, () => {
    syncSelectedRole();
});

const close = () => emit('update:show', false);

const submitAction = async () => {
    if (!actionMode.value || !current.value?.id) return;

    const signature = signaturePad.value?.toDataURL?.();
    if (!signature) {
        notification.warning({
            title: 'Firma requerida',
            content: 'Captura tu firma digital para continuar.',
            duration: 3000,
        });
        return;
    }

    const payload = { signature };

    if (actionMode.value === 'management') {
        const managementRole = selectedManagementRole.value || availableManagementRoles.value[0];
        payload.management_role = managementRole;
        payload.amount_matches = amountMatches.value;
        payload.notes = actionNotes.value.trim() || null;
    } else if (actionMode.value === 'resolve') {
        payload.notes = actionNotes.value.trim();
    }

    submitting.value = true;
    try {
        const { data } = await axios.post(
            route(actionConfig.value.endpoint, current.value.id),
            payload
        );

        notification.success({
            title: 'Actualizado',
            content: data.message || 'El flujo de confirmación se actualizó.',
            duration: 5000,
        });

        current.value = data.payment_reception;
        emit('updated', data.payment_reception);
        resetActionState();
    } catch (error) {
        const errors = error.response?.data?.errors;
        const sessionExpired = [401, 419].includes(error.response?.status);
        const msg = sessionExpired
            ? 'Tu sesión expiró. Recarga la página e intenta de nuevo.'
            : (error.response?.data?.message
                || errors?.signature?.[0]
                || errors?.notes?.[0]
                || errors?.amount_matches?.[0]
                || errors?.management_role?.[0]
                || 'No se pudo actualizar la confirmación del pago.');

        notification.error({ title: 'Error', content: msg, duration: 5000 });
    } finally {
        submitting.value = false;
    }
};

const cancelReception = () => {
    if (!current.value?.can?.cancel || !current.value?.id || cancelling.value) return;

    dialog.warning({
        title: 'Cancelar abono',
        content: `¿Cancelar el abono de ${formatCurrency(current.value.amount)} de ${current.value.client?.name || 'Cliente'}? Se eliminará la recepción pendiente y sus firmas.`,
        positiveText: 'Sí, cancelar',
        negativeText: 'No',
        onPositiveClick: async () => {
            cancelling.value = true;
            try {
                const { data } = await axios.delete(route('payment-receptions.cancel', current.value.id));
                notification.success({
                    title: 'Abono cancelado',
                    content: data?.message || 'El abono pendiente fue cancelado.',
                    duration: 4000,
                });
                emit('cancelled', current.value.id);
                close();
            } catch (error) {
                notification.error({
                    title: 'Error',
                    content: error?.response?.data?.message || 'No se pudo cancelar el abono.',
                    duration: 4500,
                });
            } finally {
                cancelling.value = false;
            }
        },
    });
};
</script>

<template>
    <NModal :show="show" @update:show="(value) => emit('update:show', value)">
        <NCard
            style="width: 700px; max-width: 96vw; border-radius: 0.9rem;"
            :title="modalTitle"
            :bordered="false"
            size="small"
            role="dialog"
            aria-modal="true"
        >
            <template #header-extra>
                <div class="flex items-center gap-2">
                    <NTag
                        v-if="current && current.status"
                        size="small"
                        round
                        :bordered="false"
                        :class="statusBadgeClass(current.status)"
                    >
                        {{ current.status_label }}
                    </NTag>
                    <NButton circle size="small" quaternary @click="close">
                        <template #icon><NIcon><CloseOutline /></NIcon></template>
                    </NButton>
                </div>
            </template>

            <div v-if="!current" class="py-8 flex justify-center">
                <NSpin size="medium" />
            </div>

            <div v-else class="space-y-4 max-h-[70vh] overflow-y-auto pr-1">
                <!-- Resumen -->
                <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3 sm:p-4">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div class="col-span-2">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-0.5">Cliente</div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <div class="text-sm font-bold text-gray-900 leading-tight">{{ current.client?.name || 'Cliente' }}</div>
                                <a
                                    v-if="canViewClientDetails"
                                    :href="route('clients.show', current.client.id)"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-600 hover:bg-blue-100"
                                >
                                    <NIcon size="12"><EyeOutline /></NIcon>
                                    Ver cliente
                                </a>
                            </div>
                            <div class="text-[11px] text-gray-500 flex flex-wrap gap-x-2">
                                <span v-if="current.client?.tax_id">RFC: {{ current.client.tax_id }}</span>
                                <span v-if="current.client?.phone">{{ current.client.phone }}</span>
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-0.5">Orden</div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <div class="text-sm font-semibold text-gray-800">{{ current.service_order?.identifier || '—' }}</div>
                                <a
                                    v-if="canViewServiceOrderDetails"
                                    :href="route('service-orders.show', current.service_order.id)"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[10px] font-bold text-indigo-600 hover:bg-indigo-100"
                                >
                                    <NIcon size="12"><EyeOutline /></NIcon>
                                    Ver orden
                                </a>
                            </div>
                            <div v-if="current.payment_installment?.label" class="text-[10px] text-gray-500">
                                {{ current.payment_installment.label }}
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400 mb-0.5">Monto</div>
                            <div class="text-base font-black" :class="current.status === 'confirmado' ? 'text-emerald-600' : 'text-gray-900'">
                                {{ formatCurrency(current.amount) }}
                            </div>
                        </div>
                    </div>

                    <div class="mt-3 pt-2 border-t border-gray-200 grid grid-cols-1 sm:grid-cols-2 gap-2 text-[11px] text-gray-500">
                        <div v-if="!isLegacyPayment">
                            Recibió:
                            <span class="font-semibold text-gray-700">{{ current.received_by?.name || '—' }}</span>
                            <span v-if="current.received_by?.position"> ({{ current.received_by.position }})</span>
                            <span v-if="current.created_at"> · {{ current.created_at }}</span>
                        </div>
                        <div v-else>
                            Pago registrado:
                            <span class="font-semibold text-gray-700">{{ formatDate(current.payment_date) }}</span>
                            <span v-if="current.method"> · {{ current.method }}</span>
                            <span v-if="current.reference"> · Ref: {{ current.reference }}</span>
                        </div>
                        <div v-if="current.notes" class="sm:text-right">
                            Notas: <span class="text-gray-700">{{ current.notes }}</span>
                        </div>
                    </div>

                    <div v-if="current.photo_url" class="mt-3">
                        <a :href="current.photo_url" target="_blank" rel="noopener" class="inline-flex items-center gap-2 text-xs text-blue-600 hover:underline">
                            <img :src="current.photo_url" alt="Foto de la recepción" class="w-16 h-16 object-cover rounded-lg border border-gray-200" />
                            Ver foto adjunta
                        </a>
                    </div>
                </div>

                <!-- Pago anterior al flujo de confirmación -->
                <NAlert v-if="isLegacyPayment" type="info" :bordered="false">
                    <template #icon><NIcon><AlertCircleOutline /></NIcon></template>
                    <div class="text-sm font-semibold text-gray-800">Sin información de confirmación</div>
                    <div class="text-xs text-gray-600 mt-0.5">
                        Este pago se registró antes del flujo de recepción y confirmación, por lo que no cuenta con firmas ni registros de Gerencia y Dirección.
                    </div>
                </NAlert>

                <!-- Confirmaciones de Gerencia (Gerente Comercial y Gerente de Operaciones) -->
                <div v-if="managementRoles.length" class="rounded-xl border border-gray-200 bg-white p-3 sm:p-4">
                    <div class="text-xs font-bold uppercase tracking-wider text-gray-400 mb-2">
                        Confirmación de Gerencia
                    </div>
                    <div class="space-y-2">
                        <div
                            v-for="role in managementRoles"
                            :key="role.key"
                            class="flex items-center gap-3 rounded-lg border p-2.5"
                            :class="role.signed ? 'border-emerald-200 bg-emerald-50/50' : 'border-gray-200 bg-gray-50/40'"
                        >
                            <div
                                class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0"
                                :class="role.signed ? 'bg-emerald-100 text-emerald-600' : 'bg-white text-gray-400 border border-gray-200'"
                            >
                                <NIcon size="18">
                                    <CheckmarkCircleOutline v-if="role.signed" />
                                    <CreateOutline v-else />
                                </NIcon>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-sm font-bold text-gray-900">{{ role.role_label }}</span>
                                    <span
                                        v-if="role.signed"
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold"
                                        :class="role.amount_matches ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'"
                                    >
                                        {{ role.amount_matches ? 'Monto coincide' : 'Monto NO coincide' }}
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold bg-amber-100 text-amber-700"
                                    >
                                        Pendiente de firma
                                    </span>
                                </div>
                                <template v-if="role.signed">
                                    <div class="text-[11px] text-gray-600 mt-0.5">
                                        {{ role.user_name }} · {{ role.signed_at }}
                                    </div>
                                    <div v-if="role.notes" class="text-[11px] text-gray-500 mt-0.5 whitespace-pre-line">
                                        {{ role.notes }}
                                    </div>
                                </template>
                                <div v-else class="text-[11px] text-gray-500 mt-0.5">
                                    <template v-if="isPendingManagement">
                                        Puede firmar un usuario con rol <strong>{{ role.role_label }}</strong>; basta una firma de Gerencia.
                                    </template>
                                    <template v-else>
                                        No requerida (basta una firma de Gerencia).
                                    </template>
                                </div>
                            </div>
                            <img
                                v-if="role.signature_url"
                                :src="role.signature_url"
                                alt="Firma"
                                class="h-12 w-28 object-contain rounded-lg border border-gray-100 bg-white flex-shrink-0"
                            />
                        </div>
                    </div>
                </div>

                <!-- Alerta de irregularidad -->
                <NAlert v-if="current.status === 'irregularidad' || current.irregularity_registered_at" type="error" :bordered="false">
                    <template #icon><NIcon><AlertCircleOutline /></NIcon></template>
                    <div class="text-sm font-semibold text-red-700">Irregularidad registrada</div>
                    <div class="text-xs text-red-600 mt-0.5" v-if="current.irregularity_registered_at">
                        Marcada el {{ current.irregularity_registered_at }}
                    </div>
                    <div v-if="current.irregularity_note" class="text-xs text-red-700 mt-1 whitespace-pre-line">
                        {{ current.irregularity_note }}
                    </div>
                    <div v-if="current.irregularity_resolved_at" class="text-xs text-emerald-700 mt-2 bg-emerald-50 rounded-lg px-2 py-1.5">
                        Resuelta por <strong>{{ current.irregularity_resolved_by?.name || 'Director General' }}</strong>
                        el {{ current.irregularity_resolved_at }}.
                        <span v-if="current.resolution_note" class="block mt-0.5 whitespace-pre-line">{{ current.resolution_note }}</span>
                    </div>
                </NAlert>

                <!-- Efectivo confirmado -->
                <NAlert v-if="current.status === 'confirmado'" type="success" :bordered="false">
                    <template #icon><NIcon><CheckmarkCircleOutline /></NIcon></template>
                    <div class="text-sm font-semibold text-emerald-800">Efectivo confirmado</div>
                    <div class="text-xs text-emerald-700 mt-0.5">
                        Confirmado por {{ current.confirmed_by?.name || 'Director General' }}
                        <span v-if="current.confirmed_at"> el {{ current.confirmed_at }}</span>.
                        El pago quedó registrado en la orden.
                    </div>
                </NAlert>

                <!-- Firmas registradas -->
                <div v-if="current.signatures?.length">
                    <div class="text-xs font-bold uppercase tracking-wider text-gray-400 mb-2">Firmas del proceso</div>
                    <div class="space-y-2">
                        <div
                            v-for="signature in current.signatures"
                            :key="signature.id"
                            class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3 rounded-xl border border-gray-200 bg-white p-2.5"
                        >
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-xs font-bold text-gray-800">{{ signature.action_label }}</span>
                                    <span class="text-[11px] text-gray-400">{{ signature.signed_at }}</span>
                                </div>
                                <div class="text-[11px] text-gray-600 mt-0.5">
                                    {{ signature.user_name }}
                                    <span v-if="signature.position" class="text-gray-400"> · {{ signature.position }}</span>
                                </div>
                                <div v-if="signature.notes" class="text-[11px] text-gray-500 mt-0.5 whitespace-pre-line">
                                    {{ signature.notes }}
                                </div>
                            </div>
                            <img
                                v-if="signature.signature_url"
                                :src="signature.signature_url"
                                alt="Firma"
                                class="h-14 w-32 object-contain rounded-lg border border-gray-100 bg-gray-50 flex-shrink-0"
                            />
                        </div>
                    </div>
                </div>

                <!-- Panel de acción -->
                <div v-if="actionConfig" class="rounded-xl border border-indigo-100 bg-indigo-50/40 p-3 space-y-3">
                    <div class="flex items-start gap-2">
                        <div class="w-8 h-8 rounded-lg bg-white text-indigo-600 flex items-center justify-center shadow-sm flex-shrink-0">
                            <NIcon size="18">
                                <ShieldCheckmarkOutline v-if="actionMode !== 'management'" />
                                <CashOutline v-else />
                            </NIcon>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="text-sm font-bold text-gray-900">{{ actionConfig.title }}</div>
                            <div class="text-[11px] text-gray-500">{{ actionConfig.description }}</div>
                            <div class="mt-1.5 inline-flex items-center gap-1.5 rounded-full bg-white border border-indigo-200 px-2.5 py-1 text-[11px] font-bold text-indigo-700">
                                <NIcon size="13"><ShieldCheckmarkOutline /></NIcon>
                                <template v-if="actionMode === 'management'">
                                    Tu rol: {{ currentManagementRoleLabel || 'Selecciona tu rol' }}
                                </template>
                                <template v-else>
                                    Tu rol: Director General
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Selección de rol cuando el usuario tiene ambos roles de Gerencia -->
                    <div v-if="actionMode === 'management' && availableRoleOptions.length > 1" class="bg-white rounded-lg border border-gray-200 p-3">
                        <div class="text-xs font-semibold text-gray-700 mb-2">¿Con qué rol firmas?</div>
                        <NRadioGroup v-model:value="selectedManagementRole" size="small">
                            <div class="flex flex-wrap gap-3">
                                <NRadio
                                    v-for="option in availableRoleOptions"
                                    :key="option.value"
                                    :value="option.value"
                                    :label="option.label"
                                />
                            </div>
                        </NRadioGroup>
                    </div>

                    <!-- Verificación de monto (Gerencia) -->
                    <template v-if="actionMode === 'management'">
                        <div class="bg-white rounded-lg border border-gray-200 p-3">
                            <div class="text-xs font-semibold text-gray-700 mb-2">¿El monto coincide?</div>
                            <NRadioGroup v-model:value="amountMatches" size="small">
                                <div class="flex flex-wrap gap-3">
                                    <NRadio :value="true" label="Sí coincide" />
                                    <NRadio :value="false" label="No coincide" />
                                </div>
                            </NRadioGroup>
                            <div v-if="!amountMatches" class="mt-2">
                                <NInput
                                    v-model:value="actionNotes"
                                    type="textarea"
                                    size="small"
                                    placeholder="Describe la diferencia o el motivo de la irregularidad (obligatorio)..."
                                    :autosize="{ minRows: 2, maxRows: 4 }"
                                    :maxlength="1500"
                                />
                            </div>
                            <div v-else class="mt-2">
                                <NInput
                                    v-model:value="actionNotes"
                                    size="small"
                                    placeholder="Observaciones (opcional)"
                                    :maxlength="1500"
                                />
                            </div>
                        </div>
                    </template>

                    <!-- Resolución de irregularidad (Director General) -->
                    <template v-if="actionMode === 'resolve'">
                        <div class="bg-white rounded-lg border border-gray-200 p-3">
                            <div class="text-xs font-semibold text-gray-700 mb-2">Descripción de la resolución</div>
                            <NInput
                                v-model:value="actionNotes"
                                type="textarea"
                                size="small"
                                placeholder="Explica cómo se resolvió la irregularidad (obligatorio)..."
                                :autosize="{ minRows: 2, maxRows: 4 }"
                                :maxlength="1500"
                            />
                        </div>
                    </template>

                    <SignaturePad
                        ref="signaturePad"
                        :active="show"
                        required
                        :label="actionConfig.signatureLabel"
                        @change="hasSignature = $event"
                    />

                    <div class="flex justify-end">
                        <NButton
                            type="primary"
                            :loading="submitting"
                            :disabled="!canSubmitAction"
                            @click="submitAction"
                        >
                            <template #icon><NIcon><CreateOutline /></NIcon></template>
                            {{ actionConfig.buttonLabel }}
                        </NButton>
                    </div>
                </div>

                <NAlert v-else-if="waitMessage" type="info" :bordered="false">
                    {{ waitMessage }}
                </NAlert>
            </div>

            <template #footer>
                <div class="flex w-full items-center justify-between gap-2">
                    <NButton
                        v-if="current?.can?.cancel"
                        type="error"
                        secondary
                        :loading="cancelling"
                        @click="cancelReception"
                    >
                        <template #icon><NIcon><CloseOutline /></NIcon></template>
                        Cancelar abono
                    </NButton>
                    <span v-else></span>
                    <NButton @click="close">Cerrar</NButton>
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
</style>
