<script setup>
import { ref, computed } from 'vue';
import { usePermissions } from '@/Composables/usePermissions';
import { useForm, router } from '@inertiajs/vue3';
import { 
    NButton, NIcon, NPopconfirm, NModal, NInputNumber, NInput, NEmpty, createDiscreteApi, NTag, NCard
} from 'naive-ui';
import { AddOutline, TrashOutline, SearchOutline, TimeOutline, CreateOutline, CheckmarkCircleOutline, CloseOutline } from '@vicons/ionicons5';
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';
import ProductThumbButton from '@/Components/MyComponents/ProductThumbButton.vue';
import ProductCategoryBrowser from '@/Components/MyComponents/ProductCategoryBrowser.vue';
import CategorySubcategoryFilter from '@/Components/MyComponents/CategorySubcategoryFilter.vue';
import OrderBreakdownSection from './OrderBreakdownSection.vue';
import { buildCategoriesFromProducts, productMatchesFilters } from '@/utils/productTaxonomy';

const props = defineProps({
    order: Object,
    available_products: { type: Array, default: () => [] },
    product_categories: { type: Array, default: () => [] },
    breakdown: { type: Object, default: null },
    material_history: { type: Array, default: () => [] },
    can_manage_breakdown: { type: Boolean, default: false },
    can_confirm_breakdown: { type: Boolean, default: false },
    requires_breakdown_approval: { type: Boolean, default: false },
    can_view_product_costs: { type: Boolean, default: false },
    can_view_financials: Boolean
});

const emit = defineEmits(['highlight-reconcile']);

const { hasPermission } = usePermissions();
const { notification } = createDiscreteApi(['notification']);

const showProductModal = ref(false);

const productForm = useForm({
    items: []
});

const selectedProductIds = ref([]);
const selectedQuantities = ref({});
const addError = ref('');

const selectedCategoryId = ref(null);
const selectedSubcategoryId = ref(null);
const productSearch = ref('');
const showHistoryModal = ref(false);

const quantityDrafts = ref({});
const editingQuantityItemId = ref(null);
const savingQuantityId = ref(null);

const canEditAssignedQuantity = computed(() =>
    hasPermission('service_orders.edit')
    && !['Completado', 'Facturado'].includes(props.order?.status)
);

const isEditingQuantity = (item) => String(editingQuantityItemId.value) === String(item.id);
const displayedQuantity = (item) => quantityDrafts.value[item.id] ?? item.quantity;

const clearQuantityDraft = (itemId) => {
    const nextDrafts = { ...quantityDrafts.value };
    delete nextDrafts[itemId];
    quantityDrafts.value = nextDrafts;
};

const startEditingQuantity = (item) => {
    quantityDrafts.value = { ...quantityDrafts.value, [item.id]: Number(item.quantity) };
    editingQuantityItemId.value = item.id;
};

const cancelEditingQuantity = (item) => {
    clearQuantityDraft(item.id);
    if (isEditingQuantity(item)) {
        editingQuantityItemId.value = null;
    }
};

const setQuantityDraft = (item, value) => {
    const quantity = Number(value);
    if (!Number.isFinite(quantity)) return;
    quantityDrafts.value = { ...quantityDrafts.value, [item.id]: quantity };
};

const commitAssignedQuantity = (item) => {
    const normalized = Math.max(1, Math.round(Number(displayedQuantity(item) || 0)));
    const previousQuantity = Number(item.quantity);

    if (normalized === previousQuantity) {
        cancelEditingQuantity(item);
        return;
    }

    savingQuantityId.value = item.id;

    router.patch(route('service-orders.update-item-quantity', item.id), { quantity: normalized }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            clearQuantityDraft(item.id);
            if (isEditingQuantity(item)) {
                editingQuantityItemId.value = null;
            }
            notification.success({
                title: 'Cantidad actualizada',
                content: `${item.product?.name || 'Material'}: ${previousQuantity} → ${normalized}`,
                duration: 3000,
            });
        },
        onError: (errors) => {
            const message = Object.values(errors || {}).flat().filter(Boolean)[0] || 'No se pudo actualizar la cantidad asignada.';
            notification.error({ title: 'Error', content: message, duration: 4000 });
        },
        onFinish: () => {
            if (String(savingQuantityId.value) === String(item.id)) {
                savingQuantityId.value = null;
            }
        },
    });
};

const formatCurrency = (amount) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(amount);

// ================= CÁLCULO SEGURO =================
// Se agregó 'props.order?.items' para evitar errores si la página carga antes de tener los datos listos.
const sortedItems = computed(() => {
    if (!props.order || !props.order.items) return [];
    return [...props.order.items].sort((a, b) => (a.order || 0) - (b.order || 0));
});

const normalizedItems = computed(() => sortedItems.value.map((item) => {
    const product = item.product || {};
    return {
        ...item,
        name: product.name || '',
        sku: product.sku || '',
        product_deleted: Boolean(item.product_deleted || product.deleted_at || !item.product),
        category_id: product.category_id ?? null,
        subcategory_id: product.subcategory_id ?? null,
        category_name: product.category?.name ?? product.category_name ?? 'Sin Categoría',
        subcategory_name: product.subcategory?.name ?? product.subcategory_name ?? null,
    };
}));

const itemCategories = computed(() => buildCategoriesFromProducts(normalizedItems.value));

const activeSearch = computed(() => productSearch.value.trim());
const hasActiveFilter = computed(() =>
    Boolean(activeSearch.value)
    || selectedCategoryId.value !== null && selectedCategoryId.value !== undefined
    || selectedSubcategoryId.value !== null && selectedSubcategoryId.value !== undefined
);

const filteredItems = computed(() => {
    if (!hasActiveFilter.value) return [];

    if (activeSearch.value) {
        return normalizedItems.value.filter((item) =>
            productMatchesFilters(item, { search: activeSearch.value })
        );
    }

    const categoryIds = selectedCategoryId.value !== null && selectedCategoryId.value !== undefined
        ? [selectedCategoryId.value]
        : [];
    const subcategoryIds = selectedSubcategoryId.value !== null && selectedSubcategoryId.value !== undefined
        ? [selectedSubcategoryId.value]
        : [];

    return normalizedItems.value.filter((item) =>
        productMatchesFilters(item, { categoryIds, subcategoryIds })
    );
});

const historyActionClass = (action) => ({
    added: 'text-emerald-600',
    updated: 'text-amber-600',
    removed: 'text-red-500',
}[action] || 'text-gray-600');

const productForItem = (item) => {
    const product = item.product;
    if (!product) return null;
    return {
        id: product.id,
        name: product.name,
        sku: product.sku,
        description: product.description,
        category: product.category?.name ?? item.category_name,
        subcategory: product.subcategory?.name ?? item.subcategory_name,
        image_url: product.image_url ?? '',
        attachments: product.attachments ?? [],
    };
};

const availableCategories = computed(() => {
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

const openAssignModal = () => {
    productForm.clearErrors();
    productForm.items = [];
    selectedProductIds.value = [];
    selectedQuantities.value = {};
    addError.value = '';
    showProductModal.value = true;
};

const handleSelectionChange = (ids) => {
    const nextQuantities = {};
    (ids || []).forEach((id) => {
        const key = String(id);
        nextQuantities[key] = selectedQuantities.value[key] || 1;
    });
    selectedProductIds.value = ids || [];
    selectedQuantities.value = nextQuantities;
    addError.value = '';
};

const removeSelectedProduct = (productId) => {
    const nextIds = selectedProductIds.value.filter((id) => String(id) !== String(productId));
    handleSelectionChange(nextIds);
};

const addProduct = () => {
    if (selectedProducts.value.length === 0) {
        addError.value = 'Selecciona al menos un material de la lista.';
        return;
    }

    const invalid = selectedProducts.value.some((product) => {
        const quantity = Number(selectedQuantities.value[String(product.id)] || 0);
        return !Number.isInteger(quantity) || quantity < 1;
    });
    if (invalid) {
        addError.value = 'Las cantidades deben ser números enteros mayores o iguales a 1.';
        return;
    }

    productForm.items = selectedProducts.value.map((product) => ({
        product_id: product.id,
        quantity: Number(selectedQuantities.value[String(product.id)]),
    }));
    const itemsCount = productForm.items.length;

    productForm.post(route('service-orders.add-items', props.order.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            showProductModal.value = false;
            selectedProductIds.value = [];
            selectedQuantities.value = {};
            productForm.reset();
            notification.success({
                title: 'Éxito',
                content: `${itemsCount} material(es) asignado(s) a la orden`,
                duration: 3000
            });
        },
        onError: (errors) => {
            const message = Object.values(errors || {}).flat().filter(Boolean)[0] || 'No se pudieron asignar los materiales.';
            notification.error({ title: 'Error', content: message, duration: 4000 });
        }
    });
};

const removeProduct = (itemId) => {
    router.delete(route('service-orders.remove-item', itemId), {
        preserveScroll: true,
        onSuccess: () => notification.success({ title: 'Removido', content: 'Material removido', duration: 3000 })
    });
};
</script>

<template>
    <div class="bg-white rounded-2xl border border-gray-100 p-3 sm:p-6 shadow-sm min-h-[400px]">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between mb-4 sm:mb-6">
            <div class="min-w-0">
                <h3 class="text-base sm:text-lg font-bold text-gray-800">Material y Equipos Asignados</h3>
                <p class="text-xs sm:text-sm text-gray-500">Lista de productos que se descontarán del inventario para esta instalación.</p>
            </div>
            
            <div class="flex flex-wrap items-center gap-2">
                <n-button secondary size="small" @click="showHistoryModal = true">
                    <template #icon><n-icon><TimeOutline /></n-icon></template>
                    Historial
                </n-button>
                <PermissionTooltip permission="service_orders.edit" placement="bottom" :size="12" />
                <n-button 
                    v-if="hasPermission('service_orders.edit') && !['Completado', 'Facturado'].includes(order.status)" 
                    type="primary" class="bg-indigo-600" size="small" @click="openAssignModal">
                    <template #icon><n-icon><AddOutline /></n-icon></template>
                    Asignar Material Extra
                </n-button>
            </div>
        </div>

        <div v-if="normalizedItems.length > 0" class="mb-3 sm:mb-4 space-y-2.5 sm:space-y-3">
            <n-input
                v-model:value="productSearch"
                placeholder="Buscar material por nombre o SKU..."
                clearable
                size="small"
                class="w-full sm:max-w-md"
            >
                <template #prefix>
                    <n-icon :component="SearchOutline" class="text-gray-400" />
                </template>
            </n-input>

            <CategorySubcategoryFilter
                v-model:category-id="selectedCategoryId"
                v-model:subcategory-id="selectedSubcategoryId"
                :categories="itemCategories"
                :columns="2"
            />
        </div>

        <div v-if="normalizedItems.length === 0" class="mb-4 rounded-xl border border-dashed border-gray-200 bg-gray-50 p-5 sm:p-8 text-center text-sm text-gray-500">
            No hay productos asignados a esta orden.
        </div>

        <div v-else-if="!hasActiveFilter" class="mb-4 rounded-xl border border-dashed border-gray-200 bg-gray-50 p-4 sm:p-6 text-center text-sm text-gray-400">
            Selecciona una categoría o subcategoría, o busca por nombre/SKU para ver los materiales.
        </div>

        <div v-if="hasActiveFilter" class="h-[420px] overflow-auto rounded-xl border border-gray-200">
            <table class="min-w-[600px] w-full divide-y divide-gray-200">
                <thead class="sticky top-0 z-10 bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider rounded-tl-xl">Producto / SKU</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-32">Cant. Asignada</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider w-32">Cant. Usada Real</th>
                        <th v-if="can_view_product_costs" class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider w-32">
                            <div class="flex items-center justify-end gap-1">
                                Costo unit.
                                <PermissionTooltip permission="products.view_costs" placement="top" :size="10" />
                            </div>
                        </th>
                        <th v-if="can_view_product_costs" class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider w-32">Subtotal</th>
                        <th v-if="!['Completado', 'Facturado'].includes(order.status)" class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider rounded-tr-xl w-24">Acción</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-100">
                    <!-- Se agregó el operador '?' (item.product?.name) para prevenir crasheos si un producto fue borrado de la BD -->
                    <tr v-for="item in filteredItems" :key="item.id" class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3 text-sm text-gray-800 font-medium">
                            <div class="flex items-center gap-3">
                                <ProductThumbButton
                                    :product="productForItem(item)"
                                    :size="40"
                                />
                                <div>
                                    <p class="font-bold text-gray-800 flex flex-wrap items-center gap-1.5">
                                        <span>{{ item.product?.name || 'Producto eliminado' }}</span>
                                        <n-tag v-if="item.product_deleted" type="error" size="tiny" :bordered="false" round>
                                            Producto eliminado
                                        </n-tag>
                                    </p>
                                    <p class="text-xs text-gray-500">{{ item.product?.sku || 'N/A' }}</p>
                                    <p v-if="item.subcategory_name" class="text-[10px] text-indigo-500">
                                        {{ item.category_name }} › {{ item.subcategory_name }}
                                    </p>
                                    <p v-else class="text-[10px] text-gray-400">{{ item.category_name }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div v-if="isEditingQuantity(item)" class="flex items-center justify-center gap-1">
                                <n-input-number
                                    :value="displayedQuantity(item)"
                                    :min="1"
                                    :step="1"
                                    :precision="0"
                                    size="small"
                                    class="w-24"
                                    @update:value="(value) => setQuantityDraft(item, value)"
                                />
                                <n-button
                                    circle
                                    quaternary
                                    type="success"
                                    size="tiny"
                                    title="Guardar cantidad"
                                    :loading="String(savingQuantityId) === String(item.id)"
                                    @click="commitAssignedQuantity(item)"
                                >
                                    <template #icon><n-icon><CheckmarkCircleOutline /></n-icon></template>
                                </n-button>
                                <n-button
                                    circle
                                    quaternary
                                    type="error"
                                    size="tiny"
                                    title="Cancelar edición"
                                    @click="cancelEditingQuantity(item)"
                                >
                                    <template #icon><n-icon><CloseOutline /></n-icon></template>
                                </n-button>
                            </div>
                            <div v-else class="inline-flex items-center gap-1">
                                <n-tag type="info" size="small" font-bold>{{ item.quantity }}</n-tag>
                                <n-button
                                    v-if="canEditAssignedQuantity"
                                    circle
                                    quaternary
                                    size="tiny"
                                    title="Editar cantidad asignada"
                                    @click="startEditingQuantity(item)"
                                >
                                    <template #icon><n-icon><CreateOutline /></n-icon></template>
                                </n-button>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <n-tag v-if="item.used_quantity !== null" :type="item.used_quantity === item.quantity ? 'success' : 'warning'" size="small" font-bold>
                                {{ item.used_quantity }}
                            </n-tag>
                            <button
                                v-else
                                type="button"
                                class="rounded-md px-2 py-1 text-xs font-semibold italic text-amber-600 underline decoration-dotted underline-offset-2 transition hover:bg-amber-50 hover:text-amber-700"
                                @click="emit('highlight-reconcile')"
                            >
                                Pendiente de conciliación
                            </button>
                        </td>
                        <td v-if="can_view_product_costs" class="px-4 py-3 text-sm text-gray-600 text-right">
                            {{ formatCurrency(item.product?.purchase_price || 0) }}
                        </td>
                        <td v-if="can_view_product_costs" class="px-4 py-3 text-sm font-bold text-gray-800 text-right">
                            {{ formatCurrency((item.product?.purchase_price || 0) * (item.used_quantity !== null ? item.used_quantity : item.quantity)) }}
                        </td>
                        <td v-if="!['Completado', 'Facturado'].includes(order.status)" class="px-4 py-3 text-right">
                            <n-popconfirm @positive-click="removeProduct(item.id)" positive-text="Sí, quitar" negative-text="Cancelar">
                                <template #trigger>
                                    <n-button circle quaternary type="error" size="small">
                                        <template #icon><n-icon><TrashOutline /></n-icon></template>
                                    </n-button>
                                </template>
                                ¿Quitar este material de la orden?
                            </n-popconfirm>
                        </td>
                    </tr>
                    <tr v-if="filteredItems.length === 0">
                        <td :colspan="can_view_product_costs ? 6 : 4" class="px-4 py-8 text-center text-gray-500">
                            No hay productos que coincidan con la búsqueda o filtro seleccionado.
                        </td>
                    </tr>
                </tbody>
                <tfoot v-if="filteredItems.length > 0 && can_view_product_costs" class="bg-gray-50 font-bold border-t border-gray-200">
                    <tr>
                        <td colspan="4" class="px-4 py-3 text-right text-gray-700">Costo Total Materiales (Ref.):</td>
                        <td class="px-4 py-3 text-right text-indigo-700">
                            <!-- Se blindó el cálculo total con ?. para no crashear -->
                            {{ formatCurrency(order.items?.reduce((sum, i) => sum + ((i.product?.purchase_price || 0) * (i.used_quantity !== null ? i.used_quantity : i.quantity)), 0) || 0) }}
                        </td>
                        <td v-if="!['Completado', 'Facturado'].includes(order.status)"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- MODAL: Agregar Productos (selección múltiple) -->
        <n-modal v-model:show="showProductModal">
            <n-card
                style="width: 960px; max-width: 96vw;"
                title="Asignar Materiales a la Orden"
                :bordered="false"
                size="huge"
                role="dialog"
                aria-modal="true"
                closable
                @close="showProductModal = false"
            >
                <div class="space-y-3">
                    <div class="max-h-[42vh] overflow-y-auto pr-1">
                        <ProductCategoryBrowser
                            :categories="availableCategories"
                            :products="available_products"
                            multiple
                            :selected-ids="selectedProductIds"
                            :show-prices="can_view_product_costs"
                            price-key="purchase_price"
                            action-label="Seleccionar"
                            search-placeholder="Buscar producto por nombre o SKU..."
                            empty-text="No hay productos disponibles para asignar."
                            @update:selected-ids="handleSelectionChange"
                        />
                    </div>

                    <div v-if="selectedProducts.length" class="rounded-xl border border-indigo-100 bg-indigo-50/40 p-3">
                        <div class="mb-2 flex items-center justify-between">
                            <p class="text-xs font-bold uppercase tracking-wide text-indigo-700">
                                Materiales seleccionados ({{ selectedProducts.length }})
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
                                    v-model:value="selectedQuantities[String(product.id)]"
                                    :min="1"
                                    :step="1"
                                    :precision="0"
                                    size="small"
                                    style="width: 100px;"
                                />
                                <n-button circle quaternary type="error" size="small" @click="removeSelectedProduct(product.id)">
                                    <template #icon><n-icon><TrashOutline /></n-icon></template>
                                </n-button>
                            </div>
                        </div>
                    </div>

                    <p v-if="addError" class="text-xs text-red-500">{{ addError }}</p>
                    <p v-if="productForm.errors.items" class="text-xs text-red-500">{{ productForm.errors.items }}</p>
                </div>

                <template #footer>
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-xs text-gray-400">
                            {{ selectedProducts.length ? `${selectedProducts.length} material(es) seleccionado(s)` : 'Selecciona varios materiales y define su cantidad.' }}
                        </p>
                        <div class="flex items-center justify-end gap-2">
                            <n-button @click="showProductModal = false">Cancelar</n-button>
                            <n-button
                                type="primary"
                                class="bg-indigo-600"
                                @click="addProduct"
                                :loading="productForm.processing"
                                :disabled="selectedProducts.length === 0"
                            >
                                Asignar ({{ selectedProducts.length }})
                            </n-button>
                        </div>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <OrderBreakdownSection
            :order="order"
            :breakdown="breakdown"
            :available_products="available_products"
            :product_categories="product_categories"
            :can_edit="can_manage_breakdown"
            :can_confirm="can_confirm_breakdown"
            :requires_approval="requires_breakdown_approval"
            :can_view_costs="can_view_product_costs"
        />

        <!-- MODAL: Historial de movimientos de materiales -->
        <n-modal v-model:show="showHistoryModal">
            <n-card
                style="width: 780px; max-width: 96vw;"
                title="Historial de cambios de materiales"
                :bordered="false"
                size="huge"
                role="dialog"
                aria-modal="true"
                closable
                @close="showHistoryModal = false"
            >
                <div v-if="material_history.length" class="max-h-[58vh] space-y-2 overflow-y-auto pr-1">
                    <div
                        v-for="log in material_history"
                        :key="log.id"
                        class="rounded-xl border border-gray-100 bg-gray-50/70 p-3 text-xs"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm text-gray-800">
                                <span class="font-bold">{{ log.user_name }}</span>
                                <span v-if="log.user_position" class="font-normal text-gray-400"> · {{ log.user_position }}</span>
                                <span :class="historyActionClass(log.action)" class="font-semibold"> {{ log.action_label }}</span>
                                material
                            </p>
                            <span class="whitespace-nowrap text-[11px] text-gray-400">{{ log.created_at }}</span>
                        </div>
                        <p class="mt-1 font-semibold text-gray-800 flex flex-wrap items-center gap-1.5">
                            <span>{{ log.product_name }}</span>
                            <n-tag v-if="log.product_deleted" type="error" size="tiny" :bordered="false" round>
                                Producto eliminado
                            </n-tag>
                            <span v-if="log.product_sku" class="font-mono text-[11px] font-normal text-gray-400">{{ log.product_sku }}</span>
                        </p>
                        <p v-if="log.quantity_summary" class="mt-0.5 text-gray-600">{{ log.quantity_summary }}</p>
                        <p v-if="log.context" class="mt-0.5 text-[11px] text-gray-400">{{ log.context }}</p>
                    </div>
                </div>
                <n-empty v-else description="Aún no hay movimientos registrados." />
                <template #footer>
                    <div class="flex justify-end">
                        <n-button @click="showHistoryModal = false">Cerrar</n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>
    </div>
</template>