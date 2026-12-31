<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import {
    NButton,
    NCard,
    NEmpty,
    NIcon,
    NInput,
    NInputNumber,
    NModal,
    NSelect,
    NTag,
    createDiscreteApi,
} from 'naive-ui';
import {
    AddOutline,
    CheckmarkCircleOutline,
    DocumentTextOutline,
    TrashOutline,
} from '@vicons/ionicons5';
import SignaturePad from '@/Components/MyComponents/SignaturePad.vue';
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';
import ProductThumbButton from '@/Components/MyComponents/ProductThumbButton.vue';
import ProductCategoryBrowser from '@/Components/MyComponents/ProductCategoryBrowser.vue';
import { buildCategoriesFromProducts } from '@/utils/productTaxonomy';

const props = defineProps({
    order: Object,
    breakdown: { type: Object, default: null },
    available_products: { type: Array, default: () => [] },
    product_categories: { type: Array, default: () => [] },
    can_edit: { type: Boolean, default: false },
    can_confirm: { type: Boolean, default: false },
    can_view_costs: { type: Boolean, default: false },
    requires_approval: { type: Boolean, default: false },
});

const { notification } = createDiscreteApi(['notification']);

const unitOptions = [
    { label: 'Pieza(s)', value: 'pieza' },
    { label: 'Metro(s)', value: 'metro' },
];

const unitLabels = {
    pieza: 'Pieza(s)',
    metro: 'Metro(s)',
};

const formatQuantity = (value) => {
    const number = Number(value || 0);
    return Number.isInteger(number) ? number.toString() : number.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value || 0));

const normalizeItem = (item) => ({
    id: item.id ?? null,
    product_id: item.product_id,
    name: item.name,
    sku: item.sku,
    product_deleted: Boolean(item.product_deleted),
    description: item.description,
    category_name: item.category_name,
    subcategory_name: item.subcategory_name,
    image_url: item.image_url,
    attachments: item.attachments || [],
    purchase_price: item.purchase_price ?? null,
    quantity: Number(item.quantity || 0),
    unit: item.unit || 'pieza',
});

const items = ref([]);

watch(
    () => props.breakdown,
    (value) => {
        items.value = (value?.items || []).map(normalizeItem);
    },
    { immediate: true, deep: true }
);

const breakdownStatus = computed(() => props.breakdown?.status || 'draft');
const isConfirmed = computed(() => Boolean(props.breakdown?.is_confirmed));
const isPending = computed(() => breakdownStatus.value === 'pending_confirmation');

const isCorrecting = ref(false);

const canDraftEdit = computed(() => {
    if (!props.can_edit) return false;
    if (!props.breakdown) return true;
    return props.breakdown.can?.edit ?? breakdownStatus.value === 'draft';
});

const canCorrectItems = computed(() => Boolean(props.breakdown?.can?.correct));
const canManageItems = computed(() => Boolean(props.breakdown?.can?.manage_items));

const canEditItems = computed(() => canDraftEdit.value || isCorrecting.value || canManageItems.value);

const canConfirmNow = computed(() => Boolean(props.breakdown?.can?.confirm ?? (props.can_confirm && isPending.value)));

const corrections = computed(() => props.breakdown?.corrections || []);

const statusLabel = computed(() => props.breakdown?.status_label || 'Sin despiece');
const statusColor = computed(() => props.breakdown?.status_color || 'default');

const summaryGroups = computed(() => {
    const groups = new Map();

    items.value.forEach((item) => {
        const category = item.category_name || 'Sin categoría';
        const subcategory = item.subcategory_name || '';
        const key = `${category}||${subcategory}`;
        if (!groups.has(key)) {
            groups.set(key, { category, subcategory: subcategory || null, items: [] });
        }
        groups.get(key).items.push(item);
    });

    return Array.from(groups.values());
});

const totalsByUnit = computed(() => {
    const totals = {};

    items.value.forEach((item) => {
        const unit = item.unit || 'pieza';
        totals[unit] = (totals[unit] || 0) + Number(item.quantity || 0);
    });

    return Object.entries(totals).map(([unit, quantity]) => ({
        unit,
        label: unitLabels[unit] || unit,
        quantity: Math.round(quantity * 100) / 100,
    }));
});

const totalCost = computed(() => {
    if (!props.can_view_costs) return null;
    return items.value.reduce(
        (sum, item) => sum + Number(item.purchase_price || 0) * Number(item.quantity || 0),
        0
    );
});

const itemProduct = (item) => ({
    id: item.product_id,
    name: item.name,
    sku: item.sku,
    description: item.description,
    category: item.category_name,
    subcategory: item.subcategory_name,
    image_url: item.image_url,
    attachments: item.attachments || [],
});

const itemsPayload = () => items.value.map((item) => ({
    product_id: item.product_id,
    quantity: Number(item.quantity || 0),
    unit: item.unit || 'pieza',
}));

const validateItemsForSubmit = () => {
    if (items.value.length === 0) {
        return 'Agrega al menos un material al despiece.';
    }
    if (items.value.some((item) => !item.quantity || Number(item.quantity) <= 0)) {
        return 'Todas las cantidades deben ser mayores a cero.';
    }
    return '';
};

const firstError = (errors) => {
    if (!errors) return '';
    const values = Object.values(errors).flat().filter(Boolean);
    return values[0] || '';
};

// --- Agregar material al despiece (selección múltiple) ---
const showAddModal = ref(false);
const selectedProductIds = ref([]);
const selectedConfigs = ref({});
const addError = ref('');

const pickerCategories = computed(() => {
    if (props.product_categories?.length) return props.product_categories;
    return buildCategoriesFromProducts(props.available_products.map((product) => ({
        category_id: product.category_id,
        subcategory_id: product.subcategory_id,
        category_name: product.category_name,
        subcategory_name: product.subcategory_name,
    })));
});

const selectedProducts = computed(() =>
    selectedProductIds.value
        .map((id) => props.available_products.find((product) => String(product.id) === String(id)))
        .filter(Boolean)
);

const openAddModal = () => {
    selectedProductIds.value = [];
    selectedConfigs.value = {};
    addError.value = '';
    showAddModal.value = true;
};

const handleSelectionChange = (ids) => {
    const nextConfigs = {};
    (ids || []).forEach((id) => {
        const key = String(id);
        nextConfigs[key] = selectedConfigs.value[key] || { quantity: 1, unit: 'pieza' };
    });
    selectedProductIds.value = ids || [];
    selectedConfigs.value = nextConfigs;
    addError.value = '';
};

const removeSelectedProduct = (productId) => {
    const nextIds = selectedProductIds.value.filter((id) => String(id) !== String(productId));
    handleSelectionChange(nextIds);
};

const itemFromProduct = (product, quantity, unit) => ({
    product_id: product.id,
    name: product.name,
    sku: product.sku,
    product_deleted: false,
    description: product.description,
    category_name: product.category_name || 'Sin categoría',
    subcategory_name: product.subcategory_name || null,
    image_url: product.image_url || '',
    attachments: product.attachments || [],
    purchase_price: props.can_view_costs ? product.purchase_price : null,
    quantity: Number(quantity),
    unit: unit || 'pieza',
});

const confirmAddItems = () => {
    if (selectedProducts.value.length === 0) {
        addError.value = 'Selecciona al menos un producto de la lista.';
        return;
    }

    const invalid = selectedProducts.value.some((product) => {
        const config = selectedConfigs.value[String(product.id)];
        return !config || !config.quantity || Number(config.quantity) <= 0;
    });
    if (invalid) {
        addError.value = 'Todas las cantidades deben ser mayores a cero.';
        return;
    }

    const existingIds = new Set(items.value.map((item) => String(item.product_id)));
    let added = 0;
    let skipped = 0;

    selectedProducts.value.forEach((product) => {
        const key = String(product.id);
        if (existingIds.has(key)) {
            skipped += 1;
            return;
        }
        const config = selectedConfigs.value[key];
        items.value.push(itemFromProduct(product, config.quantity, config.unit));
        existingIds.add(key);
        added += 1;
    });

    showAddModal.value = false;

    if (added > 0) {
        notification.success({
            title: 'Materiales agregados',
            content: `${added} concepto(s) agregados al despiece.`,
            duration: 2500,
        });
    }
    if (skipped > 0) {
        notification.warning({
            title: 'Conceptos omitidos',
            content: `${skipped} producto(s) ya estaban en el despiece. Edita su cantidad en la tabla.`,
            duration: 4000,
        });
    }
};

// --- Corrección de listas de despieces ---
const openCorrectionMode = () => {
    isCorrecting.value = true;
};

const cancelCorrection = () => {
    isCorrecting.value = false;
    items.value = (props.breakdown?.items || []).map(normalizeItem);
};

const showCorrectionModal = ref(false);
const correcting = ref(false);
const correctionSignaturePad = ref(null);
const correctionNotes = ref('');
const correctionModalKey = ref(0);

const openCorrectionModal = () => {
    const validationError = validateItemsForSubmit();
    if (validationError) {
        notification.warning({ title: 'Revisa el despiece', content: validationError, duration: 3000 });
        return;
    }
    correctionNotes.value = '';
    correctionModalKey.value += 1;
    showCorrectionModal.value = true;
};

const submitCorrection = () => {
    const signature = correctionSignaturePad.value?.toDataURL?.();
    if (!signature) {
        notification.warning({ title: 'Firma requerida', content: 'Captura tu firma como autor de la corrección.', duration: 3000 });
        return;
    }

    correcting.value = true;
    router.post(route('service-orders.breakdown.correct', props.order.id), {
        items: itemsPayload(),
        signature,
        notes: correctionNotes.value || null,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            showCorrectionModal.value = false;
            isCorrecting.value = false;
            notification.success({
                title: 'Corrección registrada',
                content: 'La corrección quedó guardada y firmada con tu usuario.',
                duration: 3500,
            });
        },
        onError: (errors) => {
            notification.error({ title: 'Error', content: firstError(errors) || 'No se pudo registrar la corrección.', duration: 4000 });
        },
        onFinish: () => {
            correcting.value = false;
        },
    });
};

const removeItem = (productId) => {
    items.value = items.value.filter((item) => String(item.product_id) !== String(productId));
};

// --- Guardar borrador ---
const savingDraft = ref(false);

const saveDraft = () => {
    if (!canEditItems.value) return;
    const validationError = items.value.some((item) => Number(item.quantity) <= 0)
        ? 'Todas las cantidades deben ser mayores a cero.'
        : '';
    if (validationError) {
        notification.warning({ title: 'Revisa el despiece', content: validationError, duration: 3000 });
        return;
    }

    savingDraft.value = true;
    router.put(route('service-orders.breakdown.save', props.order.id), {
        items: itemsPayload(),
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({
                title: canDraftEdit.value ? 'Borrador guardado' : 'Cambios guardados',
                content: canDraftEdit.value
                    ? 'El despiece quedó guardado como borrador.'
                    : 'Los cambios quedaron guardados y registrados en el historial.',
                duration: 3000,
            });
        },
        onError: (errors) => {
            notification.error({ title: 'Error', content: firstError(errors) || 'No se pudo guardar el despiece.', duration: 4000 });
        },
        onFinish: () => {
            savingDraft.value = false;
        },
    });
};

// --- Firmar y finalizar despiece ---
const showSubmitModal = ref(false);
const submitting = ref(false);
const submitSignaturePad = ref(null);
const submitModalKey = ref(0);

const openSubmitModal = () => {
    const validationError = validateItemsForSubmit();
    if (validationError) {
        notification.warning({ title: 'Revisa el despiece', content: validationError, duration: 3000 });
        return;
    }
    submitModalKey.value += 1;
    showSubmitModal.value = true;
};

const submitBreakdown = () => {
    const signature = submitSignaturePad.value?.toDataURL?.();
    if (!signature) {
        notification.warning({ title: 'Firma requerida', content: 'Captura tu firma para finalizar el despiece.', duration: 3000 });
        return;
    }

    submitting.value = true;
    router.post(route('service-orders.breakdown.submit', props.order.id), {
        items: itemsPayload(),
        signature,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            showSubmitModal.value = false;
            notification.success({
                title: 'Despiece firmado',
                content: 'El despiece quedó firmado y pendiente de aprobación y firma del Director General.',
                duration: 4000,
            });
        },
        onError: (errors) => {
            notification.error({ title: 'Error', content: firstError(errors) || 'No se pudo firmar el despiece.', duration: 4000 });
        },
        onFinish: () => {
            submitting.value = false;
        },
    });
};

// --- Confirmación de Gerencia / Ingeniero Responsable ---
const showConfirmModal = ref(false);
const confirming = ref(false);
const confirmSignaturePad = ref(null);
const confirmNotes = ref('');
const confirmModalKey = ref(0);

const openConfirmModal = () => {
    confirmNotes.value = '';
    confirmModalKey.value += 1;
    showConfirmModal.value = true;
};

const confirmBreakdown = () => {
    const signature = confirmSignaturePad.value?.toDataURL?.();
    if (!signature) {
        notification.warning({ title: 'Firma requerida', content: 'Captura tu firma para confirmar el despiece.', duration: 3000 });
        return;
    }

    confirming.value = true;
    router.post(route('service-orders.breakdown.confirm', props.order.id), {
        signature,
        notes: confirmNotes.value || null,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            showConfirmModal.value = false;
            notification.success({ title: 'Despiece aprobado', content: 'La aprobación quedó registrada correctamente.', duration: 3500 });
        },
        onError: (errors) => {
            notification.error({ title: 'Error', content: firstError(errors) || 'No se pudo confirmar el despiece.', duration: 4000 });
        },
        onFinish: () => {
            confirming.value = false;
        },
    });
};

const openClientFormat = () => {
    window.open(route('service-orders.breakdown.client-format', props.order.id), '_blank', 'noopener,noreferrer');
};

const hasBreakdownItems = computed(() => items.value.length > 0);
</script>

<template>
    <div class="mt-4 sm:mt-6 rounded-2xl border border-gray-100 bg-white p-3 sm:p-6 shadow-sm">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h3 class="flex items-center gap-2 text-lg font-bold text-gray-800">
                    <n-icon class="text-indigo-500"><DocumentTextOutline /></n-icon>
                    Despiece de materiales utilizados
                </h3>
                <p class="mt-1 text-sm text-gray-500">
                    Registra los conceptos utilizados con su cantidad en piezas o metros. El despiece requiere firma y confirmación.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <n-tag :type="statusColor" round size="small" :bordered="false">{{ statusLabel }}</n-tag>

                <n-button
                    v-if="canEditItems"
                    type="primary"
                    class="bg-indigo-600"
                    size="small"
                    @click="openAddModal"
                >
                    <template #icon><n-icon><AddOutline /></n-icon></template>
                    Agregar material
                </n-button>
                <PermissionTooltip
                    v-if="canEditItems"
                    permission="service_orders.breakdowns.create"
                    placement="bottom"
                    :size="12"
                />

                <n-button
                    v-if="breakdown?.id && isConfirmed && hasBreakdownItems"
                    type="info"
                    secondary
                    size="small"
                    @click="openClientFormat"
                >
                    <template #icon><n-icon><DocumentTextOutline /></n-icon></template>
                    Formato cliente
                </n-button>
            </div>
        </div>

        <!-- Datos de elaboración / confirmación -->
        <div class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2">
            <div class="rounded-xl border border-gray-100 bg-gray-50/70 p-3 text-xs text-gray-600">
                <p class="mb-1 text-[11px] font-bold uppercase tracking-wide text-gray-400">Elaborado por</p>
                <template v-if="breakdown?.elaboration_signature || breakdown?.created_by">
                    <p class="font-semibold text-gray-800">
                        {{ breakdown?.elaboration_signature?.user_name || breakdown?.created_by?.name }}
                        <span class="font-normal text-gray-400">
                            · {{ breakdown?.elaboration_signature?.position || breakdown?.created_by?.position }}
                        </span>
                    </p>
                    <p v-if="breakdown?.elaboration_signature?.signed_at" class="mt-0.5 text-[11px] text-gray-400">
                        {{ breakdown.elaboration_signature.signed_at }}
                    </p>
                    <img
                        v-if="breakdown?.elaboration_signature?.signature_url"
                        :src="breakdown.elaboration_signature.signature_url"
                        alt="Firma de elaboración"
                        class="mt-1 max-h-16 object-contain"
                    />
                </template>
                <p v-else class="italic text-gray-400">Sin firma de elaboración registrada.</p>
            </div>

            <div class="rounded-xl border border-gray-100 bg-gray-50/70 p-3 text-xs text-gray-600">
                <p class="mb-1 text-[11px] font-bold uppercase tracking-wide text-gray-400">Aprobación</p>
                <template v-if="breakdown?.confirmation_signature || breakdown?.confirmed_by">
                    <p class="font-semibold text-gray-800">
                        {{ breakdown?.confirmation_signature?.user_name || breakdown?.confirmed_by?.name }}
                        <span class="font-normal text-gray-400">
                            · {{ breakdown?.confirmation_signature?.position || breakdown?.confirmed_by?.position }}
                        </span>
                    </p>
                    <p v-if="breakdown?.confirmed_at || breakdown?.confirmation_signature?.signed_at" class="mt-0.5 text-[11px] text-gray-400">
                        {{ breakdown?.confirmed_at || breakdown?.confirmation_signature?.signed_at }}
                    </p>
                    <img
                        v-if="breakdown?.confirmation_signature?.signature_url"
                        :src="breakdown.confirmation_signature.signature_url"
                        alt="Firma de confirmación"
                        class="mt-1 max-h-16 object-contain"
                    />
                </template>
                <p v-else-if="isPending" class="italic text-amber-600">Pendiente de aprobación y firma del Director General.</p>
                <p v-else class="italic text-gray-400">Sin aprobación registrada.</p>
            </div>
        </div>

        <div v-if="isPending" class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
            Este despiece está pendiente de aprobación y firma del Director General.
        </div>
        <div v-if="isConfirmed" class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-800">
            Despiece aprobado y terminado correctamente.
        </div>

        <div v-if="corrections.length" class="mt-3 rounded-xl border border-indigo-100 bg-indigo-50/50 p-3">
            <p class="mb-2 text-[11px] font-bold uppercase tracking-wide text-indigo-700">Correcciones registradas</p>
            <div class="space-y-2">
                <div v-for="correction in corrections" :key="correction.id" class="rounded-lg border border-indigo-100 bg-white p-2.5 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-semibold text-gray-800">
                            {{ correction.user_name }}
                            <span v-if="correction.position" class="font-normal text-gray-400">· {{ correction.position }}</span>
                        </p>
                        <span class="text-[11px] text-gray-400">{{ correction.signed_at }}</span>
                    </div>
                    <p v-if="correction.notes" class="mt-1 whitespace-pre-line text-[11px] text-gray-500">{{ correction.notes }}</p>
                    <img
                        v-if="correction.signature_url"
                        :src="correction.signature_url"
                        alt="Firma de corrección"
                        class="mt-1 max-h-14 object-contain"
                    />
                </div>
            </div>
        </div>

        <div v-if="isCorrecting" class="mt-3 rounded-xl border border-indigo-200 bg-indigo-50 p-3 text-xs text-indigo-800">
            Modo corrección activo. Al guardar, se registrará tu firma como autor de la corrección.
        </div>

        <div v-if="canManageItems && !isCorrecting" class="mt-3 rounded-xl border border-sky-200 bg-sky-50 p-3 text-xs text-sky-800">
            Puedes editar cantidades, agregar o eliminar materiales. Cada cambio queda registrado en el historial con tu usuario y fecha/hora.
        </div>

        <!-- Tabla del despiece -->
        <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200">
            <table class="min-w-[600px] w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Concepto</th>
                        <th class="px-4 py-2 text-center text-xs font-medium uppercase tracking-wide text-gray-500 w-32">Cantidad</th>
                        <th class="px-4 py-2 text-center text-xs font-medium uppercase tracking-wide text-gray-500 w-36">Unidad</th>
                        <th v-if="can_view_costs" class="px-4 py-2 text-right text-xs font-medium uppercase tracking-wide text-gray-500 w-32">Costo unit.</th>
                        <th v-if="can_view_costs" class="px-4 py-2 text-right text-xs font-medium uppercase tracking-wide text-gray-500 w-32">Subtotal</th>
                        <th v-if="canEditItems" class="px-4 py-2 text-right text-xs font-medium uppercase tracking-wide text-gray-500 w-16"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    <tr v-for="item in items" :key="item.id ?? item.product_id ?? item.name" class="hover:bg-gray-50/60">
                        <td class="px-4 py-2.5 text-sm text-gray-800">
                            <div class="flex items-center gap-3">
                                <ProductThumbButton :product="itemProduct(item)" :size="38" />
                                <div class="min-w-0">
                                    <p class="font-semibold text-gray-800 flex flex-wrap items-center gap-1.5">
                                        <span class="truncate">{{ item.name }}</span>
                                        <n-tag v-if="item.product_deleted" type="error" size="tiny" :bordered="false" round>
                                            Producto eliminado
                                        </n-tag>
                                    </p>
                                    <p class="text-xs text-gray-400 font-mono">{{ item.sku }}</p>
                                    <p class="text-[10px] text-indigo-500">
                                        {{ item.category_name }}<span v-if="item.subcategory_name"> › {{ item.subcategory_name }}</span>
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-2.5 text-center">
                            <n-input-number
                                v-if="canEditItems && item.product_id"
                                v-model:value="item.quantity"
                                :min="0"
                                :step="1"
                                :precision="2"
                                size="small"
                                class="w-28 mx-auto"
                            />
                            <span v-else class="font-bold text-gray-800">{{ formatQuantity(item.quantity) }}</span>
                        </td>
                        <td class="px-4 py-2.5 text-center">
                            <n-select
                                v-if="canEditItems && item.product_id"
                                v-model:value="item.unit"
                                :options="unitOptions"
                                size="small"
                                class="w-32 mx-auto"
                            />
                            <n-tag v-else size="small" :bordered="false" type="default">
                                {{ unitLabels[item.unit] || item.unit }}
                            </n-tag>
                        </td>
                        <td v-if="can_view_costs" class="px-4 py-2.5 text-right text-sm text-gray-600">
                            {{ formatCurrency(item.purchase_price || 0) }}
                        </td>
                        <td v-if="can_view_costs" class="px-4 py-2.5 text-right text-sm font-bold text-gray-800">
                            {{ formatCurrency(item.purchase_price * item.quantity) }}
                        </td>
                        <td v-if="canEditItems" class="px-4 py-2.5 text-right">
                            <n-button
                                v-if="item.product_id"
                                circle
                                quaternary
                                type="error"
                                size="small"
                                @click="removeItem(item.product_id)"
                            >
                                <template #icon><n-icon><TrashOutline /></n-icon></template>
                            </n-button>
                        </td>
                    </tr>
                    <tr v-if="items.length === 0">
                        <td :colspan="can_view_costs ? (canEditItems ? 6 : 5) : (canEditItems ? 4 : 3)" class="px-4 py-8">
                            <n-empty description="Aún no hay conceptos en el despiece." />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Acciones del despiece -->
        <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
            <n-button
                v-if="canCorrectItems && !isCorrecting"
                secondary
                type="warning"
                size="small"
                @click="openCorrectionMode"
            >
                Corregir lista
            </n-button>
            <PermissionTooltip
                v-if="canCorrectItems && !isCorrecting"
                permission="service_orders.breakdowns.correct"
                placement="top"
                :size="12"
            />

            <template v-if="isCorrecting">
                <n-button secondary size="small" @click="cancelCorrection">
                    Cancelar corrección
                </n-button>
                <n-button type="warning" size="small" @click="openCorrectionModal">
                    <template #icon><n-icon><CheckmarkCircleOutline /></n-icon></template>
                    Firmar corrección
                </n-button>
            </template>

            <template v-else>
                <n-button
                    v-if="canDraftEdit || (canManageItems && !isCorrecting)"
                    secondary
                    size="small"
                    :loading="savingDraft"
                    @click="saveDraft"
                >
                    {{ canDraftEdit ? 'Guardar borrador' : 'Guardar cambios' }}
                </n-button>
                <PermissionTooltip
                    v-if="canDraftEdit || (canManageItems && !isCorrecting)"
                    permission="service_orders.breakdowns.create"
                    placement="top"
                    :size="12"
                />
                <n-button
                    v-if="canDraftEdit"
                    type="primary"
                    size="small"
                    class="bg-indigo-600"
                    @click="openSubmitModal"
                >
                    <template #icon><n-icon><CheckmarkCircleOutline /></n-icon></template>
                    Firmar y finalizar despiece
                </n-button>
                <PermissionTooltip
                    v-if="canDraftEdit"
                    permission="service_orders.breakdowns.sign"
                    placement="top"
                    :size="12"
                />
                <n-button
                    v-if="canConfirmNow"
                    type="success"
                    size="small"
                    @click="openConfirmModal"
                >
                    <template #icon><n-icon><CheckmarkCircleOutline /></n-icon></template>
                    Aprobar y firmar
                </n-button>
                <PermissionTooltip
                    v-if="canConfirmNow"
                    permission="service_orders.breakdowns.approve"
                    placement="top"
                    :size="12"
                />
            </template>
        </div>

        <!-- Resumen del despiece -->
        <div v-if="items.length > 0" class="mt-6 rounded-2xl border border-gray-100 bg-gray-50/60 p-4">
            <h4 class="mb-3 text-sm font-bold text-gray-800">Resumen del despiece</h4>

            <div class="space-y-3">
                <div v-for="group in summaryGroups" :key="`${group.category}-${group.subcategory}`" class="rounded-xl bg-white p-3 border border-gray-100">
                    <p class="mb-2 text-xs font-bold text-gray-700">
                        {{ group.category }}
                        <span v-if="group.subcategory" class="font-normal text-indigo-500">› {{ group.subcategory }}</span>
                    </p>
                    <div class="flex flex-wrap gap-1.5">
                        <n-tag v-for="item in group.items" :key="item.id ?? item.product_id ?? item.name" size="small" :bordered="false" type="info">
                            {{ item.name }}: {{ formatQuantity(item.quantity) }} {{ item.unit === 'metro' ? 'm' : 'pza' }}
                            <span v-if="item.product_deleted" class="font-semibold text-red-500"> · Producto eliminado</span>
                        </n-tag>
                    </div>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-bold uppercase tracking-wide text-gray-400">Totales:</span>
                    <n-tag v-for="total in totalsByUnit" :key="total.unit" type="success" size="small" :bordered="false">
                        {{ formatQuantity(total.quantity) }} {{ total.unit === 'metro' ? 'metros' : 'piezas' }}
                    </n-tag>
                </div>
                <div v-if="can_view_costs" class="text-sm font-bold text-gray-800">
                    Costo total del despiece:
                    <span class="text-indigo-700">{{ formatCurrency(totalCost || 0) }}</span>
                </div>
            </div>
        </div>

        <!-- MODAL: Agregar material al despiece (selección múltiple) -->
        <n-modal v-model:show="showAddModal">
            <n-card
                style="width: 960px; max-width: 96vw;"
                title="Agregar materiales al despiece"
                :bordered="false"
                size="huge"
                role="dialog"
                aria-modal="true"
                closable
                @close="showAddModal = false"
            >
                <div class="space-y-3">
                    <div class="max-h-[42vh] overflow-y-auto pr-1">
                        <ProductCategoryBrowser
                            :categories="pickerCategories"
                            :products="available_products"
                            multiple
                            :selected-ids="selectedProductIds"
                            :show-prices="can_view_costs"
                            price-key="purchase_price"
                            action-label="Seleccionar"
                            search-placeholder="Buscar concepto por nombre o SKU..."
                            empty-text="No hay productos disponibles."
                            @update:selected-ids="handleSelectionChange"
                        />
                    </div>

                    <div v-if="selectedProducts.length" class="rounded-xl border border-indigo-100 bg-indigo-50/40 p-3">
                        <div class="mb-2 flex items-center justify-between">
                            <p class="text-xs font-bold uppercase tracking-wide text-indigo-700">
                                Conceptos seleccionados ({{ selectedProducts.length }})
                            </p>
                            <n-button size="tiny" quaternary @click="handleSelectionChange([])">Quitar todos</n-button>
                        </div>
                        <div class="max-h-44 space-y-2 overflow-y-auto pr-1">
                            <div
                                v-for="product in selectedProducts"
                                :key="product.id"
                                class="flex items-center gap-2 rounded-lg border border-indigo-100 bg-white p-2"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-semibold text-gray-800">{{ product.name }}</p>
                                    <p class="truncate text-[10px] font-mono text-gray-400">{{ product.sku }}</p>
                                </div>
                                <n-input-number
                                    v-model:value="selectedConfigs[String(product.id)].quantity"
                                    :min="0"
                                    :step="1"
                                    :precision="2"
                                    size="small"
                                    style="width: 100px;"
                                />
                                <n-select
                                    v-model:value="selectedConfigs[String(product.id)].unit"
                                    :options="unitOptions"
                                    size="small"
                                    style="width: 120px;"
                                />
                                <n-button circle quaternary type="error" size="small" @click="removeSelectedProduct(product.id)">
                                    <template #icon><n-icon><TrashOutline /></n-icon></template>
                                </n-button>
                            </div>
                        </div>
                    </div>

                    <p v-if="addError" class="text-xs text-red-500">{{ addError }}</p>
                </div>

                <template #footer>
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs text-gray-400">
                            {{ selectedProducts.length ? `${selectedProducts.length} concepto(s) seleccionado(s)` : 'Selecciona varios conceptos y define su cantidad y unidad.' }}
                        </p>
                        <div class="flex items-center gap-2">
                            <n-button @click="showAddModal = false">Cancelar</n-button>
                            <n-button
                                type="primary"
                                class="bg-indigo-600"
                                :disabled="selectedProducts.length === 0"
                                @click="confirmAddItems"
                            >
                                Agregar ({{ selectedProducts.length }})
                            </n-button>
                        </div>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- MODAL: Firmar corrección del despiece -->
        <n-modal v-model:show="showCorrectionModal" :mask-closable="false">
            <n-card
                style="width: 620px; max-width: 94vw;"
                title="Firmar corrección del despiece"
                :bordered="false"
                size="huge"
                role="dialog"
                aria-modal="true"
            >
                <div class="space-y-3 text-sm text-gray-600">
                    <p>
                        Se guardará la lista corregida y tu firma quedará registrada como autor de esta corrección.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <n-tag v-for="total in totalsByUnit" :key="total.unit" size="small" :bordered="false" type="info">
                            {{ formatQuantity(total.quantity) }} {{ total.unit === 'metro' ? 'metros' : 'piezas' }}
                        </n-tag>
                    </div>
                    <n-input
                        v-model:value="correctionNotes"
                        type="textarea"
                        placeholder="Observaciones de la corrección (opcional)"
                        :autosize="{ minRows: 2, maxRows: 3 }"
                    />
                    <SignaturePad
                        :key="correctionModalKey"
                        ref="correctionSignaturePad"
                        :active="showCorrectionModal"
                        label="Firma de quien realiza la corrección"
                        required
                    />
                </div>
                <template #footer>
                    <div class="flex justify-end gap-2">
                        <n-button @click="showCorrectionModal = false">Cancelar</n-button>
                        <n-button type="warning" :loading="correcting" @click="submitCorrection">
                            Firmar corrección
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- MODAL: Firmar y finalizar despiece -->
        <n-modal v-model:show="showSubmitModal" :mask-closable="false">
            <n-card
                style="width: 620px; max-width: 94vw;"
                title="Firmar y finalizar despiece"
                :bordered="false"
                size="huge"
                role="dialog"
                aria-modal="true"
            >
                <div class="space-y-3 text-sm text-gray-600">
                    <p>
                        Se registrarán <strong>{{ items.length }}</strong> concepto(s) en el despiece.
                        Tu firma dejará el despiece pendiente de aprobación y firma del Director General.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <n-tag v-for="total in totalsByUnit" :key="total.unit" size="small" :bordered="false" type="info">
                            {{ formatQuantity(total.quantity) }} {{ total.unit === 'metro' ? 'metros' : 'piezas' }}
                        </n-tag>
                    </div>
                    <SignaturePad
                        :key="submitModalKey"
                        ref="submitSignaturePad"
                        :active="showSubmitModal"
                        label="Firma de quien elabora el despiece"
                        required
                    />
                </div>
                <template #footer>
                    <div class="flex justify-end gap-2">
                        <n-button @click="showSubmitModal = false">Cancelar</n-button>
                        <n-button type="primary" class="bg-indigo-600" :loading="submitting" @click="submitBreakdown">
                            Firmar despiece
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- MODAL: Aprobar despiece -->
        <n-modal v-model:show="showConfirmModal" :mask-closable="false">
            <n-card
                style="width: 620px; max-width: 94vw;"
                title="Aprobar despiece de materiales"
                :bordered="false"
                size="huge"
                role="dialog"
                aria-modal="true"
            >
                <div class="space-y-3">
                    <div class="max-h-52 overflow-y-auto rounded-xl border border-gray-100 bg-gray-50/60 p-3 space-y-1.5">
                        <div v-for="item in items" :key="item.id ?? item.product_id ?? item.name" class="flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-gray-800">{{ item.name }}</p>
                                <p class="text-[10px] text-gray-400">{{ item.category_name }}<template v-if="item.subcategory_name"> › {{ item.subcategory_name }}</template></p>
                            </div>
                            <span class="whitespace-nowrap font-bold text-gray-700">
                                {{ formatQuantity(item.quantity) }} {{ item.unit === 'metro' ? 'm' : 'pza' }}
                            </span>
                        </div>
                    </div>

                    <n-input
                        v-model:value="confirmNotes"
                        type="textarea"
                        placeholder="Observaciones de la aprobación (opcional)"
                        :autosize="{ minRows: 2, maxRows: 3 }"
                    />

                    <SignaturePad
                        :key="confirmModalKey"
                        ref="confirmSignaturePad"
                        :active="showConfirmModal"
                        label="Firma de aprobación · Director General"
                        required
                    />
                </div>
                <template #footer>
                    <div class="flex justify-end gap-2">
                        <n-button @click="showConfirmModal = false">Cancelar</n-button>
                        <n-button type="success" :loading="confirming" @click="confirmBreakdown">
                            Aprobar y firmar
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>
    </div>
</template>
