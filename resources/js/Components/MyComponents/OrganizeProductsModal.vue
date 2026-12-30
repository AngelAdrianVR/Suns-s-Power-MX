<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import {
    NButton,
    NCard,
    NEmpty,
    NIcon,
    NInput,
    NModal,
    NSelect,
    NSpin,
    createDiscreteApi,
} from 'naive-ui';
import {
    AddOutline,
    ArrowForwardOutline,
    FolderOpenOutline,
    ListOutline,
    SearchOutline,
} from '@vicons/ionicons5';
import ProductThumbButton from './ProductThumbButton.vue';
import CategoryManagerModal from './CategoryManagerModal.vue';
import SubcategoryManagerModal from './SubcategoryManagerModal.vue';
import { sameId } from '@/utils/productTaxonomy';

const props = defineProps({
    show: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:show', 'updated']);

const { notification } = createDiscreteApi(['notification']);

const products = ref([]);
const loading = ref(false);
const selectedCategoryId = ref(null);
const selectedSubcategoryId = ref(null);
const leftSearch = ref('');
const rightSearch = ref('');
const movingId = ref(null);
const hasChanges = ref(false);
const showCategoryManager = ref(false);
const showSubcategoryManager = ref(false);

const categoryOptions = computed(() =>
    props.categories.map((category) => ({ label: category.name, value: category.id }))
);

const currentCategory = computed(() =>
    props.categories.find((category) => sameId(category.id, selectedCategoryId.value)) || null
);

const subcategoryOptions = computed(() =>
    (currentCategory.value?.subcategories || []).map((subcategory) => ({
        label: subcategory.name,
        value: subcategory.id,
    }))
);

const canAssign = computed(() => Boolean(selectedCategoryId.value));

const matchesSearch = (product, term) => {
    const query = `${term || ''}`.trim().toLowerCase();
    if (!query) return true;
    return `${product.name || ''} ${product.sku || ''}`.toLowerCase().includes(query);
};

const isInSelection = (product) => {
    if (!selectedCategoryId.value) return false;
    if (!sameId(product.category_id, selectedCategoryId.value)) return false;
    if (selectedSubcategoryId.value) {
        return sameId(product.subcategory_id, selectedSubcategoryId.value);
    }
    return !product.subcategory_id;
};

const selectionLabel = computed(() => {
    if (!currentCategory.value) return '';
    if (selectedSubcategoryId.value) {
        const subcategory = subcategoryOptions.value.find((option) => sameId(option.value, selectedSubcategoryId.value));
        return subcategory ? `${currentCategory.value.name} › ${subcategory.label}` : currentCategory.value.name;
    }
    return `${currentCategory.value.name} · Solo categoría`;
});

const rightProducts = computed(() =>
    canAssign.value
        ? products.value.filter((product) => isInSelection(product) && matchesSearch(product, rightSearch.value))
        : []
);

const leftProducts = computed(() =>
    products.value.filter((product) => !isInSelection(product) && matchesSearch(product, leftSearch.value))
);

const loadProducts = async () => {
    loading.value = true;
    try {
        const response = await axios.get(route('products.organize_data'));
        products.value = response.data.products || [];
    } catch (error) {
        notification.error({
            title: 'Error',
            content: error?.response?.data?.message || 'No se pudo cargar el catálogo de productos.',
            duration: 4000,
        });
    } finally {
        loading.value = false;
    }
};

watch(
    () => props.show,
    (isOpen) => {
        if (!isOpen) return;
        selectedCategoryId.value = null;
        selectedSubcategoryId.value = null;
        leftSearch.value = '';
        rightSearch.value = '';
        hasChanges.value = false;
        loadProducts();
    }
);

watch(
    () => props.categories,
    () => {
        if (selectedCategoryId.value && !props.categories.some((category) => sameId(category.id, selectedCategoryId.value))) {
            selectedCategoryId.value = null;
            selectedSubcategoryId.value = null;
        }
        if (
            selectedSubcategoryId.value
            && !(currentCategory.value?.subcategories || []).some((subcategory) => sameId(subcategory.id, selectedSubcategoryId.value))
        ) {
            selectedSubcategoryId.value = null;
        }
    },
    { deep: true }
);

const handleCategoryChange = (value) => {
    selectedCategoryId.value = value ?? null;
    selectedSubcategoryId.value = null;
};

const handleSubcategoryChange = (value) => {
    selectedSubcategoryId.value = value ?? null;
};

const moveProduct = async (product) => {
    if (!canAssign.value || movingId.value) return;

    movingId.value = product.id;
    try {
        const response = await axios.post(route('products.organize_assign'), {
            product_ids: [product.id],
            category_id: selectedCategoryId.value,
            subcategory_id: selectedSubcategoryId.value || null,
        });

        const { category, subcategory } = response.data;
        const index = products.value.findIndex((item) => item.id === product.id);
        if (index !== -1) {
            products.value[index] = {
                ...products.value[index],
                category_id: category.id,
                category_name: category.name,
                subcategory_id: subcategory?.id ?? null,
                subcategory_name: subcategory?.name ?? null,
            };
        }

        hasChanges.value = true;
        notification.success({
            title: 'Producto asignado',
            content: subcategory
                ? `${product.name} quedó en ${category.name} › ${subcategory.name}.`
                : `${product.name} quedó en ${category.name} (sin subcategoría).`,
            duration: 2000,
        });
    } catch (error) {
        notification.error({
            title: 'Error',
            content: error?.response?.data?.message || 'No se pudo asignar el producto.',
            duration: 4000,
        });
    } finally {
        movingId.value = null;
    }
};

const handleShowChange = (value) => {
    if (value) {
        emit('update:show', true);
        return;
    }

    emit('update:show', false);
    if (hasChanges.value) {
        hasChanges.value = false;
        emit('updated');
    }
};

const taxonomyLabel = (product) => {
    const category = product.category_name || 'Sin categoría';
    return product.subcategory_name ? `${category} › ${product.subcategory_name}` : category;
};

const handleCategoryDeleted = (categoryId) => {
    if (sameId(selectedCategoryId.value, categoryId)) {
        selectedCategoryId.value = null;
        selectedSubcategoryId.value = null;
    }
    loadProducts();
};

const handleSubcategoryDeleted = (subcategoryId) => {
    if (sameId(selectedSubcategoryId.value, subcategoryId)) {
        selectedSubcategoryId.value = null;
    }
    loadProducts();
};
</script>

<template>
    <n-modal :show="show" @update:show="handleShowChange">
        <n-card
            style="width: 1120px; max-width: 96vw;"
            title="Organizar productos"
            :bordered="false"
            size="huge"
            role="dialog"
            aria-modal="true"
            closable
            @close="handleShowChange(false)"
        >
            <div class="space-y-4">
                <div class="rounded-xl border border-gray-100 bg-gray-50/70 p-3">
                    <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                        <div>
                            <div class="mb-1 flex items-center justify-between">
                                <span class="text-xs font-bold uppercase tracking-wide text-gray-500">Categoría</span>
                                <n-button size="tiny" secondary type="primary" @click="showCategoryManager = true">
                                    <template #icon><n-icon :size="13"><ListOutline /></n-icon></template>
                                    Gestionar
                                </n-button>
                            </div>
                            <n-select
                                :value="selectedCategoryId"
                                :options="categoryOptions"
                                placeholder="Selecciona una categoría"
                                filterable
                                clearable
                                @update:value="handleCategoryChange"
                            />
                        </div>

                        <div>
                            <div class="mb-1 flex items-center justify-between">
                                <span class="text-xs font-bold uppercase tracking-wide text-gray-500">Subcategoría</span>
                                <n-button size="tiny" secondary type="primary" @click="showSubcategoryManager = true">
                                    <template #icon><n-icon :size="13"><AddOutline /></n-icon></template>
                                    Gestionar
                                </n-button>
                            </div>
                            <n-select
                                :value="selectedSubcategoryId"
                                :options="subcategoryOptions"
                                placeholder="Opcional · solo categoría"
                                filterable
                                clearable
                                :disabled="!currentCategory"
                                @update:value="handleSubcategoryChange"
                            />
                        </div>
                    </div>

                    <p class="mt-2 text-[11px] text-gray-400">
                        Selecciona una categoría y, si aplica, una subcategoría. Los productos de la izquierda que pases a la derecha quedarán asignados a esa selección.
                    </p>
                </div>

                <div v-if="loading" class="flex flex-col items-center justify-center gap-2 py-12">
                    <n-spin size="large" />
                    <span class="text-sm text-gray-400">Cargando productos...</span>
                </div>

                <div v-else class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <!-- Columna izquierda: productos fuera de la selección -->
                    <div class="flex h-full flex-col overflow-hidden rounded-2xl border border-gray-200 bg-gray-50/60">
                        <div class="border-b border-gray-100 bg-white p-3">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5">
                                    <n-icon class="text-amber-500"><FolderOpenOutline /></n-icon>
                                    <h4 class="text-sm font-bold text-gray-700">Productos sin asignar a esta selección</h4>
                                </div>
                                <span class="text-xs text-gray-400">{{ leftProducts.length }}</span>
                            </div>
                            <n-input v-model:value="leftSearch" size="small" placeholder="Buscar por nombre o SKU..." clearable round>
                                <template #prefix><n-icon :component="SearchOutline" class="text-gray-400" /></template>
                            </n-input>
                            <p v-if="!canAssign" class="mt-1 text-[11px] text-amber-600">
                                Selecciona una categoría para poder pasar productos.
                            </p>
                        </div>

                        <div class="min-h-[240px] max-h-[48vh] overflow-y-auto p-2 space-y-2">
                            <div
                                v-for="product in leftProducts"
                                :key="product.id"
                                class="flex items-center gap-3 rounded-xl border border-gray-100 bg-white p-2.5"
                            >
                                <ProductThumbButton :product="product" :size="42" :show-files="false" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-semibold text-gray-800" :title="product.name">{{ product.name }}</p>
                                    <p class="truncate text-[10px] font-mono text-gray-400">{{ product.sku }}</p>
                                    <p class="truncate text-[10px] font-medium text-blue-600" :title="taxonomyLabel(product)">{{ taxonomyLabel(product) }}</p>
                                </div>
                                <n-button
                                    size="small"
                                    secondary
                                    type="primary"
                                    :disabled="!canAssign || movingId === product.id"
                                    :loading="movingId === product.id"
                                    @click="moveProduct(product)"
                                >
                                    <template #icon><n-icon :size="14"><ArrowForwardOutline /></n-icon></template>
                                    Pasar
                                </n-button>
                            </div>

                            <n-empty
                                v-if="leftProducts.length === 0"
                                :description="products.length === 0 ? 'No hay productos registrados.' : 'No hay productos que coincidan con la búsqueda.'"
                                class="py-8"
                            />
                        </div>
                    </div>

                    <!-- Columna derecha: productos en la selección -->
                    <div class="flex h-full flex-col overflow-hidden rounded-2xl border border-blue-100 bg-blue-50/40">
                        <div class="border-b border-blue-100 bg-white/70 p-3">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <h4 class="text-sm font-bold text-blue-800 truncate">
                                        Productos en la selección
                                    </h4>
                                    <p v-if="canAssign" class="truncate text-[11px] text-blue-600">
                                        {{ selectionLabel }}
                                    </p>
                                </div>
                                <span class="text-xs text-gray-400">{{ rightProducts.length }}</span>
                            </div>
                            <n-input v-model:value="rightSearch" size="small" placeholder="Buscar por nombre o SKU..." clearable round>
                                <template #prefix><n-icon :component="SearchOutline" class="text-gray-400" /></template>
                            </n-input>
                        </div>

                        <div class="min-h-[240px] max-h-[48vh] overflow-y-auto p-2 space-y-2">
                            <template v-if="canAssign">
                                <div
                                    v-for="product in rightProducts"
                                    :key="product.id"
                                    class="flex items-center gap-3 rounded-xl border border-blue-100 bg-white p-2.5"
                                >
                                    <ProductThumbButton :product="product" :size="42" :show-files="false" />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-xs font-semibold text-gray-800" :title="product.name">{{ product.name }}</p>
                                        <p class="truncate text-[10px] font-mono text-gray-400">{{ product.sku }}</p>
                                    </div>
                                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-600">
                                        Asignado
                                    </span>
                                </div>

                                <n-empty
                                    v-if="rightProducts.length === 0"
                                    description="Aún no hay productos en esta subcategoría."
                                    class="py-8"
                                />
                            </template>
                            <n-empty
                                v-else
                                description="Selecciona una categoría para ver sus productos."
                                class="py-10"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end">
                    <n-button @click="handleShowChange(false)">Cerrar</n-button>
                </div>
            </template>
        </n-card>
    </n-modal>

    <CategoryManagerModal
        v-model:show="showCategoryManager"
        :categories="props.categories"
        @deleted="handleCategoryDeleted"
    />
    <SubcategoryManagerModal
        v-model:show="showSubcategoryManager"
        :categories="props.categories"
        :initial-category-id="selectedCategoryId"
        @deleted="handleSubcategoryDeleted"
    />
</template>
