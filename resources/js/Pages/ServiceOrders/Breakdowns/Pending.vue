<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    NButton,
    NCard,
    NEmpty,
    NIcon,
    NInput,
    NModal,
    NPagination,
    NTag,
    createDiscreteApi,
} from 'naive-ui';
import {
    CheckmarkCircleOutline,
    DocumentTextOutline,
    OpenOutline,
} from '@vicons/ionicons5';
import SignaturePad from '@/Components/MyComponents/SignaturePad.vue';

const props = defineProps({
    breakdowns: Object,
    can_approve: { type: Boolean, default: false },
});

const { notification } = createDiscreteApi(['notification']);

const showConfirmModal = ref(false);
const selectedRow = ref(null);
const confirmNotes = ref('');
const signaturePad = ref(null);
const modalKey = ref(0);
const processing = ref(false);

const formatQuantity = (value) => {
    const number = Number(value || 0);
    return Number.isInteger(number) ? number.toString() : number.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
};

const openConfirmModal = (row) => {
    selectedRow.value = row;
    confirmNotes.value = '';
    modalKey.value += 1;
    showConfirmModal.value = true;
};

const confirmBreakdown = () => {
    const signature = signaturePad.value?.toDataURL?.();
    if (!signature) {
        notification.warning({
            title: 'Firma requerida',
            content: 'Captura tu firma para confirmar el despiece.',
            duration: 3000,
        });
        return;
    }

    processing.value = true;
    router.post(route('service-orders.breakdown.confirm', selectedRow.value.service_order_id), {
        signature,
        notes: confirmNotes.value || null,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            showConfirmModal.value = false;
            notification.success({
                title: 'Despiece confirmado',
                content: 'La confirmación quedó registrada correctamente.',
                duration: 3500,
            });
        },
        onError: (errors) => {
            const message = Object.values(errors).flat().filter(Boolean)[0] || 'No se pudo confirmar el despiece.';
            notification.error({ title: 'Error', content: message, duration: 4000 });
        },
        onFinish: () => {
            processing.value = false;
        },
    });
};

const handlePageChange = (page) => {
    router.get(route('service-orders.breakdowns.pending'), { page }, { preserveState: true });
};

</script>

<template>
    <AppLayout title="Despieces pendientes">
        <template #header>
            <div class="flex flex-col gap-1">
                <h2 class="text-2xl font-semibold leading-tight text-gray-800">Despieces pendientes por confirmar</h2>
                <p class="text-sm text-gray-500">
                    Despieces que requieren aprobación y firma del Director General.
                </p>
            </div>
        </template>

        <div class="py-8 min-h-[calc(100vh-100px)]">
            <div class="mx-auto max-w-[90rem] px-4 sm:px-6 lg:px-8">
                <div v-if="!breakdowns.data?.length" class="rounded-2xl border border-gray-100 bg-white p-10">
                    <n-empty description="No hay despieces pendientes por confirmar." />
                </div>

                <div v-else class="space-y-4">
                    <div
                        v-for="row in breakdowns.data"
                        :key="row.id"
                        class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm"
                    >
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <n-tag type="warning" size="small" :bordered="false">Pendiente de confirmación</n-tag>
                                    <Link
                                        :href="route('service-orders.show', row.service_order_id)"
                                        class="flex items-center gap-1 text-sm font-bold text-indigo-600 hover:underline"
                                    >
                                        Orden #{{ row.service_order_id }}
                                        <n-icon size="12"><OpenOutline /></n-icon>
                                    </Link>
                                    <span v-if="row.service_number" class="text-xs text-gray-400">· {{ row.service_number }}</span>
                                </div>
                                <p class="text-sm font-semibold text-gray-800">
                                    Cliente: {{ row.client_name }}
                                </p>
                                <p class="text-xs text-gray-500">
                                    Técnico: {{ row.technician_name || 'Sin asignar' }}
                                    · Elaborado por: {{ row.presentation?.elaboration_signature?.user_name || row.presentation?.created_by?.name || '—' }}
                                    · {{ row.created_at }}
                                </p>
                                <div class="flex flex-wrap gap-1.5 pt-1">
                                    <n-tag
                                        v-for="total in row.presentation?.totals_by_unit || []"
                                        :key="total.unit"
                                        size="small"
                                        :bordered="false"
                                        type="info"
                                    >
                                        {{ formatQuantity(total.quantity) }} {{ total.unit === 'metro' ? 'metros' : 'piezas' }}
                                    </n-tag>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <Link
                                    :href="route('service-orders.show', { serviceOrder: row.service_order_id, tab: 'items' })"
                                >
                                    <n-button size="small" secondary type="info">
                                        <template #icon><n-icon><DocumentTextOutline /></n-icon></template>
                                        Ver despiece
                                    </n-button>
                                </Link>
                                <n-button v-if="can_approve" type="success" size="small" @click="openConfirmModal(row)">
                                    <template #icon><n-icon><CheckmarkCircleOutline /></n-icon></template>
                                    Revisar y aprobar
                                </n-button>
                                <n-tag v-else size="small" :bordered="false" type="default">
                                    Solo consulta
                                </n-tag>
                            </div>
                        </div>
                    </div>

                    <div v-if="breakdowns.total > breakdowns.per_page" class="flex justify-center pt-2">
                        <n-pagination
                            :page="breakdowns.current_page"
                            :page-count="breakdowns.last_page"
                            :on-update:page="handlePageChange"
                        />
                    </div>
                </div>
            </div>
        </div>

        <n-modal v-model:show="showConfirmModal" :mask-closable="false">
            <n-card
                style="width: 760px; max-width: 95vw;"
                title="Revisar y confirmar despiece"
                :bordered="false"
                size="huge"
                role="dialog"
                aria-modal="true"
            >
                <div v-if="selectedRow" class="space-y-4">
                    <div class="rounded-xl border border-gray-100 bg-gray-50 p-3 text-sm">
                        <p class="font-bold text-gray-800">Orden #{{ selectedRow.service_order_id }} · {{ selectedRow.client_name }}</p>
                        <p class="text-xs text-gray-500">
                            Elaborado por {{ selectedRow.presentation?.elaboration_signature?.user_name || selectedRow.presentation?.created_by?.name || '—' }}
                            <span v-if="selectedRow.presentation?.elaboration_signature?.position">
                                · {{ selectedRow.presentation.elaboration_signature.position }}
                            </span>
                            <span v-if="selectedRow.presentation?.elaboration_signature?.signed_at">
                                · {{ selectedRow.presentation.elaboration_signature.signed_at }}
                            </span>
                        </p>
                    </div>

                    <div class="max-h-64 overflow-y-auto rounded-xl border border-gray-200">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="sticky top-0 bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium uppercase text-gray-500">Concepto</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium uppercase text-gray-500">Categoría</th>
                                    <th class="px-3 py-2 text-right text-xs font-medium uppercase text-gray-500">Cantidad</th>
                                    <th class="px-3 py-2 text-right text-xs font-medium uppercase text-gray-500">Unidad</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 bg-white">
                                <tr v-for="item in selectedRow.presentation?.items || []" :key="item.id ?? item.product_id">
                                    <td class="px-3 py-2">
                                        <p class="font-semibold text-gray-800 flex flex-wrap items-center gap-1.5">
                                            <span>{{ item.name }}</span>
                                            <n-tag v-if="item.product_deleted" type="error" size="tiny" :bordered="false" round>
                                                Producto eliminado
                                            </n-tag>
                                        </p>
                                        <p class="text-[10px] font-mono text-gray-400">{{ item.sku }}</p>
                                    </td>
                                    <td class="px-3 py-2 text-xs text-gray-600">
                                        {{ item.category_name }}<template v-if="item.subcategory_name"> › {{ item.subcategory_name }}</template>
                                    </td>
                                    <td class="px-3 py-2 text-right font-bold text-gray-800">{{ formatQuantity(item.quantity) }}</td>
                                    <td class="px-3 py-2 text-right text-gray-600">{{ item.unit_label }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <n-input
                        v-model:value="confirmNotes"
                        type="textarea"
                        placeholder="Observaciones de la confirmación (opcional)"
                        :autosize="{ minRows: 2, maxRows: 3 }"
                    />

                    <SignaturePad
                        :key="modalKey"
                        ref="signaturePad"
                        :active="showConfirmModal"
                        label="Firma de aprobación · Director General"
                        required
                    />
                </div>

                <template #footer>
                    <div class="flex justify-end gap-2">
                        <n-button @click="showConfirmModal = false">Cancelar</n-button>
                        <n-button type="success" :loading="processing" @click="confirmBreakdown">
                            Confirmar y firmar
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>
    </AppLayout>
</template>
