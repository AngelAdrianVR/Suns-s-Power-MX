<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { NButton, NIcon, createDiscreteApi } from 'naive-ui';
import { CashOutline, EyeOutline, CloseOutline, DocumentTextOutline } from '@vicons/ionicons5';
import { usePermissions } from '@/Composables/usePermissions';
import PaymentReceptionConfirmModal from '@/Components/MyComponents/PaymentReceptionConfirmModal.vue';

const props = defineProps({
    receptions: { type: Array, default: () => [] },
});

const emit = defineEmits(['changed']);

const { hasPermission } = usePermissions();
const { notification, dialog } = createDiscreteApi(['notification', 'dialog']);

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value || 0));

const items = ref([]);
watch(() => props.receptions, (value) => {
    items.value = Array.isArray(value) ? value.map((item) => ({ ...item })) : [];
}, { immediate: true, deep: true });

const pendingCount = computed(() => items.value.filter((item) => item.status !== 'confirmado').length);

const initials = (name) => {
    return String(name || '?')
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0])
        .join('')
        .toUpperCase() || '?';
};

const badgeClass = (status) => ({
    recibido: 'bg-blue-50 text-blue-600',
    en_gerencia: 'bg-amber-50 text-amber-700',
    irregularidad: 'bg-red-50 text-red-600',
    en_confirmacion: 'bg-indigo-50 text-indigo-600',
    confirmado: 'bg-emerald-50 text-emerald-700',
}[status] || 'bg-gray-100 text-gray-600');

const avatarClass = (status) => ({
    recibido: 'bg-blue-100 text-blue-700',
    en_gerencia: 'bg-amber-100 text-amber-700',
    irregularidad: 'bg-red-100 text-red-700',
    en_confirmacion: 'bg-indigo-100 text-indigo-700',
    confirmado: 'bg-emerald-100 text-emerald-700',
}[status] || 'bg-gray-100 text-gray-700');

const showConfirmModal = ref(false);
const selectedReception = ref(null);

const openReception = (reception) => {
    selectedReception.value = reception;
    showConfirmModal.value = true;
};

const goToServiceOrder = (item) => {
    if (!item?.service_order?.id) return;
    router.visit(route('service-orders.show', item.service_order.id));
};

const onUpdated = (updated) => {
    const index = items.value.findIndex((item) => item.id === updated.id);
    if (index !== -1) {
        items.value.splice(index, 1, { ...updated });
    }
    selectedReception.value = updated;
    emit('changed', updated);
};

const onCancelled = (receptionId) => {
    items.value = items.value.filter((item) => item.id !== receptionId);
    selectedReception.value = null;
    emit('changed');
};

const cancelReception = (item) => {
    dialog.warning({
        title: 'Cancelar abono',
        content: `¿Cancelar el abono de ${formatCurrency(item.amount)} del cliente ${item.client?.name || 'Cliente'}? Se eliminará la recepción pendiente y sus firmas.`,
        positiveText: 'Sí, cancelar',
        negativeText: 'No',
        onPositiveClick: async () => {
            try {
                const { data } = await axios.delete(route('payment-receptions.cancel', item.id));
                items.value = items.value.filter((row) => row.id !== item.id);
                notification.success({
                    title: 'Abono cancelado',
                    content: data?.message || 'El abono pendiente fue cancelado.',
                    duration: 4000,
                });
                emit('changed');
            } catch (error) {
                notification.error({
                    title: 'Error',
                    content: error?.response?.data?.message || 'No se pudo cancelar el abono.',
                    duration: 4500,
                });
            }
        },
    });
};
</script>

<template>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 sm:gap-3 px-4 sm:px-5 py-3 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <n-icon size="18" class="text-indigo-500"><CashOutline /></n-icon>
                <span class="text-sm sm:text-base font-bold text-gray-900">Confirmación de pagos en efectivo</span>
                <span
                    v-if="pendingCount > 0"
                    class="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full bg-amber-100 text-amber-700 text-[11px] font-bold"
                >
                    {{ pendingCount }}
                </span>
            </div>
            <span class="text-[11px] text-gray-400">
                Recepción → Gerencia (Comercial y Operaciones) → Dirección General
            </span>
        </div>

        <div v-if="!items.length" class="px-4 py-5 text-center text-xs text-gray-500">
            No hay pagos en efectivo pendientes por confirmar.
        </div>

        <div v-else class="divide-y divide-gray-100">
            <div
                v-for="item in items"
                :key="item.id"
                class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 px-4 sm:px-5 py-3 hover:bg-gray-50/70"
            >
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <div
                        class="w-9 h-9 rounded-full flex items-center justify-center text-xs font-bold flex-shrink-0"
                        :class="avatarClass(item.status)"
                    >
                        {{ initials(item.client?.name) }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <a
                                v-if="hasPermission('clients.index') && item.client?.id"
                                :href="route('clients.show', item.client.id)"
                                target="_blank"
                                rel="noopener"
                                class="text-sm font-semibold text-gray-800 truncate hover:text-blue-600 hover:underline"
                                title="Ver detalle del cliente"
                            >
                                {{ item.client?.name || 'Cliente' }}
                            </a>
                            <span v-else class="text-sm font-semibold text-gray-800 truncate">{{ item.client?.name || 'Cliente' }}</span>
                            <span class="text-[11px] font-semibold text-gray-700">
                                {{ item.service_order?.identifier || (item.service_order?.id ? `OS #${item.service_order.id}` : '') }}
                            </span>
                            <span
                                class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                :class="badgeClass(item.status)"
                            >
                                {{ item.status_label }}
                            </span>
                        </div>
                        <div class="text-[11px] text-gray-500 mt-0.5">
                            Recibió: {{ item.received_by?.name || '—' }}
                            <span v-if="item.received_by?.position">({{ item.received_by.position }})</span>
                            <span v-if="item.created_at"> · {{ item.created_at }}</span>
                        </div>
                        <div v-if="item.next_step" class="text-[11px] font-semibold text-indigo-600 mt-0.5">
                            {{ item.next_step }}
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between sm:justify-end gap-3 sm:gap-4 flex-shrink-0">
                    <div class="text-right">
                        <div class="text-sm font-bold" :class="item.status === 'confirmado' ? 'text-emerald-600' : 'text-gray-900'">
                            {{ formatCurrency(item.amount) }}
                        </div>
                        <div class="text-[10px] text-gray-400">
                            {{ item.status === 'confirmado' ? 'Efectivo confirmado' : 'Por confirmar' }}
                        </div>
                    </div>
                
                    <NButton
                        v-if="hasPermission('service_orders.index') && item.service_order?.id"
                        size="small"
                        secondary
                        type="info"
                        @click="goToServiceOrder(item)"
                    >
                        <template #icon>
                            <n-icon><DocumentTextOutline /></n-icon>
                        </template>
                        Ver orden
                    </NButton>
                    <NButton
                        v-if="item.can?.cancel"
                        circle
                        size="small"
                        type="error"
                        ghost
                        title="Cancelar abono pendiente por confirmar"
                        @click="cancelReception(item)"
                    >
                        <template #icon>
                            <n-icon><CloseOutline /></n-icon>
                        </template>
                    </NButton>
                    <NButton
                        size="small"
                        :type="item.status === 'confirmado' ? 'default' : 'primary'"
                        secondary
                        @click="openReception(item)"
                    >
                        <template #icon>
                            <n-icon>
                                <EyeOutline v-if="item.status === 'confirmado'" />
                                <CashOutline v-else />
                            </n-icon>
                        </template>
                        {{ item.status === 'confirmado' ? 'Ver' : 'Confirmar' }}
                    </NButton>
                </div>
            </div>
        </div>

        <PaymentReceptionConfirmModal
            v-model:show="showConfirmModal"
            :reception="selectedReception"
            @updated="onUpdated"
            @cancelled="onCancelled"
        />
    </div>
</template>
