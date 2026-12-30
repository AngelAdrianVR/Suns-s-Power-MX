<script setup>
import { computed, ref, watch } from 'vue';
import { NButton, NIcon } from 'naive-ui';
import { ChevronDownOutline, ChevronUpOutline } from '@vicons/ionicons5';
import { sameId } from '@/utils/productTaxonomy';

const props = defineProps({
    categories: { type: Array, default: () => [] },
    categoryId: { type: [Number, String], default: null },
    subcategoryId: { type: [Number, String], default: null },
    showClear: { type: Boolean, default: true },
    columns: { type: Number, default: 1 },
});

// En móvil siempre se muestra una columna para que los filtros no se desmaqueten.
const columnsClass = computed(() => {
    const count = Math.max(1, Number(props.columns) || 1);
    if (count >= 3) return 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3';
    if (count === 2) return 'grid-cols-1 sm:grid-cols-2';
    return 'grid-cols-1';
});

const emit = defineEmits(['update:categoryId', 'update:subcategoryId']);

const expandedCategories = ref([]);

const isExpanded = (categoryId) => expandedCategories.value.some((id) => sameId(id, categoryId));

const expandCategory = (categoryId) => {
    if (!isExpanded(categoryId)) {
        expandedCategories.value = [...expandedCategories.value, categoryId];
    }
};

const isSubcategoryActive = (category, subcategory) =>
    sameId(props.categoryId, category.id) && sameId(props.subcategoryId, subcategory.id);

watch(
    () => props.categoryId,
    (categoryId) => {
        if (categoryId !== null && categoryId !== undefined && categoryId !== '') {
            expandCategory(categoryId);
        }
    },
    { immediate: true }
);

const toggleCategory = (category) => {
    const alreadyExpanded = isExpanded(category.id);

    if (alreadyExpanded) {
        expandedCategories.value = expandedCategories.value.filter((id) => !sameId(id, category.id));
        if (sameId(props.categoryId, category.id)) {
            emit('update:categoryId', null);
            emit('update:subcategoryId', null);
        }
        return;
    }

    expandCategory(category.id);
    emit('update:categoryId', category.id);
    emit('update:subcategoryId', null);
};

const selectSubcategory = (category, subcategory) => {
    expandCategory(category.id);

    if (isSubcategoryActive(category, subcategory)) {
        emit('update:subcategoryId', null);
        return;
    }

    emit('update:categoryId', category.id);
    emit('update:subcategoryId', subcategory.id);
};

const clearFilter = () => {
    emit('update:categoryId', null);
    emit('update:subcategoryId', null);
};
</script>

<template>
    <div class="space-y-2">
        <div v-if="showClear && (categoryId || subcategoryId)" class="flex justify-end">
            <n-button text size="tiny" type="primary" @click="clearFilter">
                Limpiar filtro
            </n-button>
        </div>

        <div class="grid gap-2" :class="columnsClass">
            <div
                v-for="(category, categoryIndex) in categories"
                :key="category.id"
                class="self-start rounded-xl border transition-colors"
                :class="isExpanded(category.id) ? 'border-blue-200 bg-blue-50/70' : 'border-gray-200 bg-white'"
            >
                <button
                    type="button"
                    class="flex w-full items-center gap-3 px-3 py-2.5 text-left"
                    @click="toggleCategory(category)"
                >
                    <span
                        class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-md text-xs font-bold"
                        :class="isExpanded(category.id) ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-500'"
                    >
                        {{ categoryIndex + 1 }}
                    </span>
                    <span
                        class="min-w-0 flex-1 text-sm font-semibold leading-snug"
                        :class="isExpanded(category.id) ? 'text-blue-700' : 'text-gray-700'"
                    >
                        {{ category.name }}
                    </span>
                    <n-icon class="ml-auto flex-shrink-0 text-gray-400" :size="16">
                        <ChevronUpOutline v-if="isExpanded(category.id)" />
                        <ChevronDownOutline v-else />
                    </n-icon>
                </button>

                <div v-if="isExpanded(category.id)" class="px-3 pb-3">
                    <div v-if="category.subcategories && category.subcategories.length" class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <button
                            v-for="(subcategory, subcategoryIndex) in category.subcategories"
                            :key="subcategory.id"
                            type="button"
                            class="flex items-center gap-2 rounded-lg border bg-white px-2.5 py-2 text-left text-xs transition-all"
                            :class="isSubcategoryActive(category, subcategory)
                                ? 'border-blue-500 bg-blue-50 font-semibold text-blue-700 shadow-sm'
                                : 'border-gray-200 text-gray-600 hover:border-blue-300 hover:text-blue-600'"
                            @click="selectSubcategory(category, subcategory)"
                        >
                            <span
                                class="flex h-5 w-5 flex-shrink-0 items-center justify-center rounded text-[10px] font-bold"
                                :class="isSubcategoryActive(category, subcategory)
                                    ? 'bg-blue-600 text-white'
                                    : 'bg-gray-100 text-gray-500'"
                            >
                                {{ subcategoryIndex + 1 }}
                            </span>
                            <span class="min-w-0 flex-1 truncate">{{ subcategory.name }}</span>
                        </button>
                    </div>
                    <div v-else class="px-1 py-2 text-xs text-gray-400">
                        Sin subcategorías registradas
                    </div>

                    <slot name="category-content" :category="category" />
                </div>
            </div>
        </div>

        <div v-if="categories.length === 0" class="py-4 text-center text-xs text-gray-400">
            Sin categorías disponibles
        </div>
    </div>
</template>
