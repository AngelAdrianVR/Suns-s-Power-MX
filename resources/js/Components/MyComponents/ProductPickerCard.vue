<script setup>
import { computed } from 'vue';
import { NButton, NIcon } from 'naive-ui';
import { CheckmarkCircleOutline } from '@vicons/ionicons5';
import ProductThumbButton from './ProductThumbButton.vue';
import { sameId } from '@/utils/productTaxonomy';

const props = defineProps({
    product: { type: Object, required: true },
    selectedId: { type: [Number, String], default: null },
    selected: { type: Boolean, default: false },
    multiple: { type: Boolean, default: false },
    selectable: { type: Boolean, default: true },
    showPrices: { type: Boolean, default: false },
    priceKey: { type: String, default: 'sale_price' },
    actionLabel: { type: String, default: 'Seleccionar' },
    showTaxonomy: { type: Boolean, default: false },
});

const emit = defineEmits(['select']);

const isSelected = computed(() => props.selected || sameId(props.selectedId, props.product.id));

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
}).format(Number(value || 0));

const displayPrice = computed(() => {
    if (!props.showPrices) return '';
    const value = props.product?.[props.priceKey];
    if (value === null || value === undefined || value === '') return '';
    return formatCurrency(value);
});

const taxonomyLabel = computed(() => {
    const category = props.product.category_name || 'Sin categoría';
    const subcategory = props.product.subcategory_name || '';
    return subcategory ? `${category} › ${subcategory}` : category;
});

const selectProduct = () => {
    if (!props.selectable) return;
    emit('select', props.product);
};
</script>

<template>
    <div
        class="flex flex-col rounded-xl border bg-white p-2.5 transition-all"
        :class="[
            selectable ? 'cursor-pointer' : '',
            isSelected
                ? 'border-blue-500 shadow-sm ring-2 ring-blue-100'
                : 'border-gray-200 hover:border-blue-300 hover:shadow-sm',
        ]"
        @click="selectProduct"
    >
        <div class="flex items-start justify-between gap-2">
            <ProductThumbButton :product="product" :size="56" overlay />
            <n-icon v-if="isSelected" :size="20" class="text-blue-600">
                <CheckmarkCircleOutline />
            </n-icon>
        </div>

        <p class="mt-2 line-clamp-2 text-xs font-semibold leading-tight text-gray-800" :title="product.name">
            {{ product.name }}
        </p>
        <p class="mt-0.5 truncate text-[10px] font-mono text-gray-400">{{ product.sku }}</p>
        <p v-if="showTaxonomy" class="mt-1 truncate text-[10px] text-gray-400" :title="taxonomyLabel">
            {{ taxonomyLabel }}
        </p>
        <p v-if="displayPrice" class="mt-1 text-xs font-bold text-emerald-600">
            {{ displayPrice }}
        </p>

        <n-button
            v-if="selectable"
            size="tiny"
            class="mt-2 w-full"
            :type="isSelected ? 'primary' : 'default'"
            secondary
            @click.stop="selectProduct"
        >
            {{ isSelected ? (multiple ? 'Quitar' : 'Seleccionado') : actionLabel }}
        </n-button>
    </div>
</template>
