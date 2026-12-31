<script setup>
import { computed, ref, watch } from 'vue';
import { NEmpty, NIcon, NInput } from 'naive-ui';
import {
    CheckmarkCircleOutline,
    ChevronDownOutline,
    ChevronUpOutline,
    FolderOpenOutline,
    SearchOutline,
} from '@vicons/ionicons5';
import CategorySubcategoryFilter from './CategorySubcategoryFilter.vue';
import ProductPickerCard from './ProductPickerCard.vue';
import {
    NO_SUBCATEGORY,
    buildCategoriesFromProducts,
    productMatchesTaxonomy,
    sameId,
} from '@/utils/productTaxonomy';

const props = defineProps({
    categories: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    selectable: { type: Boolean, default: true },
    multiple: { type: Boolean, default: false },
    selectedId: { type: [Number, String], default: null },
    selectedIds: { type: Array, default: () => [] },
    showPrices: { type: Boolean, default: false },
    priceKey: { type: String, default: 'sale_price' },
    actionLabel: { type: String, default: 'Seleccionar' },
    searchPlaceholder: { type: String, default: 'Buscar por nombre o SKU...' },
    emptyText: { type: String, default: 'No hay productos disponibles.' },
    split: { type: Boolean, default: false },
});

const emit = defineEmits(['select', 'update:selectedId', 'update:selectedIds']);

const searchTerm = ref('');
const selectedCategoryId = ref(null);
const selectedSubcategoryId = ref(null);
const expandedSplitCategoryId = ref(null);
const visitedCategoryIds = ref([]);
const visitedSubcategoryKeys = ref([]);

const searchTermTrim = computed(() => searchTerm.value.trim());

const browserCategories = computed(() => {
    const baseCategories = props.categories?.length
        ? props.categories
        : buildCategoriesFromProducts(props.products);

    return baseCategories
        .map((category) => {
            const subcategories = [...(category.subcategories || [])];
            const hasUncategorized = props.products.some(
                (product) => sameId(product.category_id, category.id) && !product.subcategory_id
            );

            if (hasUncategorized && !subcategories.some((sub) => String(sub.id) === NO_SUBCATEGORY)) {
                subcategories.push({ id: NO_SUBCATEGORY, name: 'Sin subcategoría' });
            }

            return { ...category, subcategories };
        })
        .filter((category) => category.subcategories.length > 0);
});

const activeSubcategoryForCategory = (category) => {
    if (!sameId(selectedCategoryId.value, category.id)) return null;
    if (selectedSubcategoryId.value === null || selectedSubcategoryId.value === undefined) return null;
    return (category.subcategories || []).find((sub) => sameId(sub.id, selectedSubcategoryId.value)) || null;
};

const categoryDisplayProducts = (category) => {
    const activeSubcategory = activeSubcategoryForCategory(category);

    if (activeSubcategory) {
        return props.products.filter(
            (product) => sameId(product.category_id, category.id)
                && productMatchesTaxonomy(product, category.id, activeSubcategory.id)
        );
    }

    return props.products.filter((product) => sameId(product.category_id, category.id));
};

const categoryProductsTitle = (category) => {
    const activeSubcategory = activeSubcategoryForCategory(category);

    if (activeSubcategory) {
        return activeSubcategory.id === NO_SUBCATEGORY
            ? 'Productos sin subcategoría'
            : `Productos en "${activeSubcategory.name}"`;
    }

    return `Productos de "${category.name}"`;
};

const activeSplitCategory = computed(() =>
    browserCategories.value.find((category) => sameId(category.id, selectedCategoryId.value)) || null
);

const splitProducts = computed(() =>
    activeSplitCategory.value ? categoryDisplayProducts(activeSplitCategory.value) : []
);

const subcategoryVisitKey = (categoryId, subcategoryId) => `${categoryId}::${subcategoryId}`;

const isCategoryVisited = (categoryId) => visitedCategoryIds.value.some((id) => sameId(id, categoryId));

const isSubcategoryVisited = (categoryId, subcategoryId) =>
    visitedSubcategoryKeys.value.includes(subcategoryVisitKey(categoryId, subcategoryId));

const markCategoryVisited = (categoryId) => {
    if (!isCategoryVisited(categoryId)) {
        visitedCategoryIds.value = [...visitedCategoryIds.value, categoryId];
    }
};

const markSubcategoryVisited = (categoryId, subcategoryId) => {
    const key = subcategoryVisitKey(categoryId, subcategoryId);
    if (!visitedSubcategoryKeys.value.includes(key)) {
        visitedSubcategoryKeys.value = [...visitedSubcategoryKeys.value, key];
    }
};

const isSplitExpanded = (categoryId) => sameId(expandedSplitCategoryId.value, categoryId);

const toggleSplitCategory = (category) => {
    if (isSplitExpanded(category.id)) {
        expandedSplitCategoryId.value = null;
    } else {
        expandedSplitCategoryId.value = category.id;
    }

    const sameCategory = sameId(selectedCategoryId.value, category.id);
    if (!sameCategory || selectedSubcategoryId.value !== null) {
        selectedCategoryId.value = category.id;
        selectedSubcategoryId.value = null;
    }

    markCategoryVisited(category.id);
};

const selectSplitSubcategory = (category, subcategory) => {
    expandedSplitCategoryId.value = category.id;
    markCategoryVisited(category.id);

    const isActive = sameId(selectedCategoryId.value, category.id)
        && sameId(selectedSubcategoryId.value, subcategory.id);

    if (isActive) {
        selectedSubcategoryId.value = null;
        return;
    }

    selectedCategoryId.value = category.id;
    selectedSubcategoryId.value = subcategory.id;
    markSubcategoryVisited(category.id, subcategory.id);
};

watch(browserCategories, (categories) => {
    if (
        selectedCategoryId.value !== null
        && !categories.some((category) => sameId(category.id, selectedCategoryId.value))
    ) {
        selectedCategoryId.value = null;
        selectedSubcategoryId.value = null;
        expandedSplitCategoryId.value = null;
    }
});

const searchResults = computed(() => {
    const term = searchTermTrim.value.toLowerCase();
    if (!term) return [];

    return props.products.filter((product) =>
        `${product.name || ''}`.toLowerCase().includes(term) ||
        `${product.sku || ''}`.toLowerCase().includes(term)
    );
});

const isProductSelected = (product) => {
    if (props.multiple) {
        return (props.selectedIds || []).some((id) => sameId(id, product.id));
    }
    return sameId(props.selectedId, product.id);
};

const selectProduct = (product) => {
    if (!props.selectable) return;

    if (props.multiple) {
        const current = [...(props.selectedIds || [])];
        const index = current.findIndex((id) => sameId(id, product.id));
        if (index >= 0) {
            current.splice(index, 1);
        } else {
            current.push(product.id);
        }
        emit('update:selectedIds', current);
        emit('select', product);
        return;
    }

    emit('update:selectedId', product.id);
    emit('select', product);
};
</script>

<template>
    <div class="space-y-3">
        <n-input
            v-model:value="searchTerm"
            :placeholder="searchPlaceholder"
            clearable
            round
            size="small"
        >
            <template #prefix>
                <n-icon :component="SearchOutline" class="text-gray-400" />
            </template>
        </n-input>

        <template v-if="!searchTermTrim">
            <template v-if="split">
                <div
                    v-if="browserCategories.length"
                    class="flex h-[58vh] min-h-[340px] flex-col gap-2 md:grid md:grid-cols-[290px_minmax(0,1fr)] md:grid-rows-1 md:gap-3"
                >
                    <!-- Columna izquierda: categorías y subcategorías -->
                    <div class="flex max-h-[38%] min-h-0 flex-col overflow-hidden rounded-xl border border-gray-200 bg-gray-50/60 md:max-h-none md:h-full">
                        <div class="flex items-center justify-between border-b border-gray-100 bg-white px-3 py-2">
                            <span class="text-[11px] font-bold uppercase tracking-wide text-gray-500">Categorías</span>
                            <span class="text-[11px] text-gray-400">{{ browserCategories.length }}</span>
                        </div>

                        <div class="flex-1 min-h-0 space-y-1.5 overflow-y-auto p-1.5">
                            <div
                                v-for="(category, categoryIndex) in browserCategories"
                                :key="category.id"
                                class="rounded-lg border transition-colors"
                                :class="sameId(selectedCategoryId, category.id)
                                    ? 'border-blue-300 bg-blue-50/80'
                                    : isCategoryVisited(category.id)
                                        ? 'border-emerald-200 bg-emerald-50/70'
                                        : 'border-gray-200 bg-white'"
                            >
                                <button
                                    type="button"
                                    class="flex w-full items-center gap-2 px-2.5 py-2 text-left"
                                    @click="toggleSplitCategory(category)"
                                >
                                    <span
                                        class="flex h-5 w-5 flex-shrink-0 items-center justify-center rounded text-[10px] font-bold"
                                        :class="sameId(selectedCategoryId, category.id)
                                            ? 'bg-blue-600 text-white'
                                            : isCategoryVisited(category.id)
                                                ? 'bg-emerald-500 text-white'
                                                : 'bg-gray-100 text-gray-500'"
                                    >
                                        {{ categoryIndex + 1 }}
                                    </span>
                                    <span
                                        class="min-w-0 flex-1 text-xs font-semibold leading-snug"
                                        :class="sameId(selectedCategoryId, category.id)
                                            ? 'text-blue-700'
                                            : isCategoryVisited(category.id)
                                                ? 'text-emerald-700'
                                                : 'text-gray-700'"
                                    >
                                        {{ category.name }}
                                    </span>
                                    <n-icon
                                        v-if="isCategoryVisited(category.id) && !sameId(selectedCategoryId, category.id)"
                                        :size="13"
                                        class="flex-shrink-0 text-emerald-500"
                                    >
                                        <CheckmarkCircleOutline />
                                    </n-icon>
                                    <n-icon class="flex-shrink-0 text-gray-400" :size="14">
                                        <ChevronUpOutline v-if="isSplitExpanded(category.id)" />
                                        <ChevronDownOutline v-else />
                                    </n-icon>
                                </button>

                                <div v-if="isSplitExpanded(category.id)" class="px-2 pb-2">
                                    <div v-if="category.subcategories?.length" class="space-y-1">
                                        <button
                                            v-for="(subcategory, subcategoryIndex) in category.subcategories"
                                            :key="subcategory.id"
                                            type="button"
                                            class="flex items-center gap-2 rounded-md border px-2 py-1.5 text-left text-[11px] transition-all"
                                            :class="sameId(selectedCategoryId, category.id) && sameId(selectedSubcategoryId, subcategory.id)
                                                ? 'border-blue-500 bg-blue-50 font-semibold text-blue-700 shadow-sm'
                                                : isSubcategoryVisited(category.id, subcategory.id)
                                                    ? 'border-emerald-300 bg-emerald-50 text-emerald-700'
                                                    : 'border-gray-200 bg-white text-gray-600 hover:border-blue-300 hover:text-blue-600'"
                                            @click="selectSplitSubcategory(category, subcategory)"
                                        >
                                            <span
                                                class="flex h-4 w-4 flex-shrink-0 items-center justify-center rounded text-[9px] font-bold"
                                                :class="sameId(selectedCategoryId, category.id) && sameId(selectedSubcategoryId, subcategory.id)
                                                    ? 'bg-blue-600 text-white'
                                                    : isSubcategoryVisited(category.id, subcategory.id)
                                                        ? 'bg-emerald-500 text-white'
                                                        : 'bg-gray-100 text-gray-500'"
                                            >
                                                {{ subcategoryIndex + 1 }}
                                            </span>
                                            <span class="min-w-0 flex-1 truncate">{{ subcategory.name }}</span>
                                            <n-icon
                                                v-if="isSubcategoryVisited(category.id, subcategory.id) && !(sameId(selectedCategoryId, category.id) && sameId(selectedSubcategoryId, subcategory.id))"
                                                :size="12"
                                                class="flex-shrink-0 text-emerald-500"
                                            >
                                                <CheckmarkCircleOutline />
                                            </n-icon>
                                        </button>
                                    </div>
                                    <div v-else class="px-1 py-1 text-[10px] text-gray-400">
                                        Sin subcategorías registradas
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Columna derecha: productos -->
                    <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border border-blue-100 bg-white">
                        <div class="flex items-center justify-between gap-2 border-b border-gray-100 bg-gray-50/80 px-3 py-2">
                            <div class="min-w-0">
                                <p class="truncate text-xs font-semibold text-gray-700">
                                    {{ activeSplitCategory ? categoryProductsTitle(activeSplitCategory) : 'Productos' }}
                                </p>
                                <p v-if="activeSplitCategory" class="truncate text-[11px] text-blue-600">
                                    {{ activeSplitCategory.name }}
                                </p>
                                <p v-else class="text-[11px] text-gray-400">
                                    Elige una categoría o subcategoría de la izquierda
                                </p>
                            </div>
                            <span v-if="activeSplitCategory" class="whitespace-nowrap text-[11px] text-gray-400">
                                {{ splitProducts.length }} producto(s)
                            </span>
                        </div>

                        <div class="flex-1 min-h-0 overflow-y-auto p-2">
                            <div
                                v-if="activeSplitCategory && splitProducts.length"
                                class="grid gap-2"
                                style="grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));"
                            >
                                <ProductPickerCard
                                    v-for="product in splitProducts"
                                    :key="product.id"
                                    :product="product"
                                    :selected="isProductSelected(product)"
                                    :multiple="multiple"
                                    :selectable="selectable"
                                    :show-prices="showPrices"
                                    :price-key="priceKey"
                                    :action-label="actionLabel"
                                    @select="selectProduct"
                                />
                            </div>

                            <div
                                v-else-if="activeSplitCategory"
                                class="rounded-lg border border-dashed border-gray-200 bg-gray-50/60 py-6 text-center text-xs text-gray-400"
                            >
                                Sin productos en esta selección.
                            </div>

                            <div
                                v-else
                                class="flex h-full min-h-[140px] flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-gray-200 bg-gray-50/60 p-6 text-center"
                            >
                                <n-icon :size="26" class="text-gray-300"><FolderOpenOutline /></n-icon>
                                <p class="text-xs text-gray-400">
                                    Selecciona una categoría o subcategoría para ver los productos.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <n-empty v-else :description="emptyText" class="py-6" />
            </template>

            <template v-else>
                <CategorySubcategoryFilter
                    v-model:category-id="selectedCategoryId"
                    v-model:subcategory-id="selectedSubcategoryId"
                    :categories="browserCategories"
                >
                    <template #category-content="{ category }">
                        <div class="mt-3 rounded-xl border border-blue-100/80 bg-white/75 p-2.5">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <p class="truncate text-xs font-semibold text-gray-700">
                                    {{ categoryProductsTitle(category) }}
                                </p>
                                <span class="whitespace-nowrap text-[11px] text-gray-400">
                                    {{ categoryDisplayProducts(category).length }} producto(s)
                                </span>
                            </div>

                            <div
                                v-if="categoryDisplayProducts(category).length"
                                class="grid gap-2"
                                style="grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));"
                            >
                                <ProductPickerCard
                                    v-for="product in categoryDisplayProducts(category)"
                                    :key="product.id"
                                    :product="product"
                                    :selected="isProductSelected(product)"
                                    :multiple="multiple"
                                    :selectable="selectable"
                                    :show-prices="showPrices"
                                    :price-key="priceKey"
                                    :action-label="actionLabel"
                                    @select="selectProduct"
                                />
                            </div>

                            <div
                                v-else
                                class="rounded-lg border border-dashed border-gray-200 bg-white py-4 text-center text-xs text-gray-400"
                            >
                                Sin productos en esta selección.
                            </div>
                        </div>
                    </template>
                </CategorySubcategoryFilter>

                <n-empty v-if="browserCategories.length === 0" :description="emptyText" class="py-6" />
            </template>
        </template>

        <template v-else>
            <div class="flex items-center justify-between gap-2">
                <p class="text-sm font-semibold text-gray-700">
                    Resultados para "{{ searchTermTrim }}"
                </p>
                <span class="text-xs text-gray-400">{{ searchResults.length }} producto(s)</span>
            </div>

            <div
                v-if="searchResults.length"
                class="grid gap-2.5"
                :class="split ? 'max-h-[52vh] overflow-y-auto pr-1' : ''"
                style="grid-template-columns: repeat(auto-fill, minmax(155px, 1fr));"
            >
                <ProductPickerCard
                    v-for="product in searchResults"
                    :key="product.id"
                    :product="product"
                    :selected="isProductSelected(product)"
                    :multiple="multiple"
                    :selectable="selectable"
                    :show-prices="showPrices"
                    :price-key="priceKey"
                    :action-label="actionLabel"
                    show-taxonomy
                    @select="selectProduct"
                />
            </div>

            <n-empty v-else :description="emptyText" class="py-6" />
        </template>
    </div>
</template>
