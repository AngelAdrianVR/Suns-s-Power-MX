<script setup>
import { computed } from 'vue';
import { NIcon, NInput, NSelect } from 'naive-ui';
import { SearchOutline } from '@vicons/ionicons5';
import { sameId } from '@/utils/productTaxonomy';

const props = defineProps({
    categories: { type: Array, default: () => [] },
    categoryIds: { type: Array, default: () => [] },
    subcategoryIds: { type: Array, default: () => [] },
    search: { type: String, default: '' },
    total: { type: Number, default: 0 },
    matched: { type: Number, default: 0 },
    searchPlaceholder: { type: String, default: 'Buscar por nombre o SKU...' },
});

const emit = defineEmits(['update:categoryIds', 'update:subcategoryIds', 'update:search']);

const categoryOptions = computed(() =>
    props.categories.map((category) => ({ label: category.name, value: category.id }))
);

const getSubcategoryOptions = (categoryIds) => {
    const selectedCategoryIds = categoryIds?.length ? categoryIds : null;
    const options = [];
    const seenValues = new Set();

    props.categories.forEach((category) => {
        if (selectedCategoryIds && !selectedCategoryIds.some((id) => sameId(id, category.id))) {
            return;
        }

        (category.subcategories || []).forEach((subcategory) => {
            const key = String(subcategory.id);
            if (seenValues.has(key)) return;
            seenValues.add(key);
            options.push({ label: subcategory.name, value: subcategory.id });
        });
    });

    return options;
};

const availableSubcategories = computed(() => getSubcategoryOptions(props.categoryIds));

const handleCategoriesChange = (values) => {
    const nextCategoryIds = values || [];
    emit('update:categoryIds', nextCategoryIds);

    const allowedSubcategoryIds = new Set(getSubcategoryOptions(nextCategoryIds).map((option) => String(option.value)));
    const nextSubcategoryIds = (props.subcategoryIds || []).filter((id) => allowedSubcategoryIds.has(String(id)));
    if (nextSubcategoryIds.length !== (props.subcategoryIds || []).length) {
        emit('update:subcategoryIds', nextSubcategoryIds);
    }
};
</script>

<template>
    <div class="flex flex-col gap-2 md:flex-row md:items-center">
        <n-select
            :value="categoryIds"
            :options="categoryOptions"
            multiple
            clearable
            filterable
            collapse-tags
            :max-tag-count="1"
            size="small"
            placeholder="Categorías"
            class="w-full md:w-48"
            @update:value="handleCategoriesChange"
        />
        <n-select
            :value="subcategoryIds"
            :options="availableSubcategories"
            multiple
            clearable
            filterable
            collapse-tags
            :max-tag-count="1"
            size="small"
            placeholder="Subcategorías"
            :disabled="availableSubcategories.length === 0"
            class="w-full md:w-48"
            @update:value="emit('update:subcategoryIds', $event || [])"
        />
        <n-input
            :value="search"
            size="small"
            clearable
            :placeholder="searchPlaceholder"
            class="min-w-0 flex-1"
            @update:value="emit('update:search', $event)"
        >
            <template #prefix>
                <n-icon :component="SearchOutline" class="text-gray-400" />
            </template>
        </n-input>
        <span v-if="total > 0" class="whitespace-nowrap text-xs text-gray-400">
            {{ matched }} de {{ total }}
        </span>
    </div>
</template>
