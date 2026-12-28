<script setup>
import { computed, ref } from 'vue';
import { NEmpty, NIcon, NInput } from 'naive-ui';
import { SearchOutline } from '@vicons/ionicons5';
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
});

const emit = defineEmits(['select', 'update:selectedId', 'update:selectedIds']);

const searchTerm = ref('');
const selectedCategoryId = ref(null);
const selectedSubcategoryId = ref(null);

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
