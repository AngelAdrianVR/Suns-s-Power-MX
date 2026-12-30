<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { NButton, NCard, NIcon, NModal, NSpin, createDiscreteApi } from 'naive-ui';
import { AlertCircleOutline, CubeOutline, TrashOutline } from '@vicons/ionicons5';

const props = defineProps({
    show: { type: Boolean, default: false },
    kind: { type: String, default: 'category' },
    target: { type: Object, default: null },
});

const emit = defineEmits(['update:show', 'deleted']);

const { notification } = createDiscreteApi(['notification']);

const loading = ref(false);
const deleting = ref(false);
const products = ref([]);
const subcategories = ref([]);

const isCategory = computed(() => props.kind === 'category');
const entityLabel = computed(() => (isCategory.value ? 'categoría' : 'subcategoría'));

const close = () => {
    if (deleting.value) return;
    emit('update:show', false);
};

const handleShowChange = (value) => {
    if (value) {
        emit('update:show', true);
        return;
    }
    close();
};

const loadDetails = async () => {
    if (!props.target?.id) return;

    loading.value = true;
    products.value = [];
    subcategories.value = props.target.subcategories || [];

    try {
        const routeName = isCategory.value ? 'categories.products' : 'subcategories.products';
        const response = await axios.get(route(routeName, props.target.id));
        products.value = response.data.products || [];
        subcategories.value = response.data.subcategories || subcategories.value;
    } catch {
        notification.error({
            title: 'Error',
            content: 'No se pudieron cargar los productos asociados.',
            duration: 4000,
        });
    } finally {
        loading.value = false;
    }
};

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) loadDetails();
    }
);

const confirmDelete = () => {
    if (!props.target?.id || deleting.value) return;

    deleting.value = true;
    const routeName = isCategory.value ? 'categories.destroy' : 'subcategories.destroy';

    router.delete(route(routeName, props.target.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({
                title: 'Éxito',
                content: isCategory.value ? 'Categoría eliminada' : 'Subcategoría eliminada',
                duration: 2000,
            });
            emit('deleted', props.target.id);
            emit('update:show', false);
        },
        onError: (errors) => {
            notification.error({
                title: 'Error',
                content: errors?.error || 'No se pudo eliminar el registro.',
                duration: 4000,
            });
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};
</script>

<template>
    <n-modal :show="show" @update:show="handleShowChange">
        <n-card
            style="width: 520px; max-width: 94vw;"
            :title="`Eliminar ${entityLabel}`"
            :bordered="false"
            size="huge"
            role="dialog"
            aria-modal="true"
            closable
            @close="close"
        >
            <div v-if="target" class="space-y-4">
                <p class="text-sm text-gray-700">
                    ¿Estás seguro de eliminar la {{ entityLabel }}
                    <strong>"{{ target.name }}"</strong>?
                </p>

                <div v-if="loading" class="flex flex-col items-center justify-center gap-2 py-6">
                    <n-spin size="medium" />
                    <span class="text-xs text-gray-400">Revisando productos asociados...</span>
                </div>

                <template v-else>
                    <div v-if="products.length" class="rounded-lg border border-amber-200 bg-amber-50 p-3">
                        <div class="flex items-start gap-2">
                            <n-icon size="18" class="mt-0.5 flex-shrink-0 text-amber-500">
                                <AlertCircleOutline />
                            </n-icon>
                            <div class="text-xs text-amber-800">
                                <p class="font-semibold">
                                    Hay {{ products.length }} {{ products.length === 1 ? 'producto' : 'productos' }} en esta {{ entityLabel }}.
                                </p>
                                <p class="mt-0.5">
                                    Al eliminarla, {{ products.length === 1 ? 'el producto quedará' : 'los productos quedarán' }}
                                    sin {{ isCategory ? 'categoría ni subcategoría' : 'subcategoría' }}.
                                </p>
                            </div>
                        </div>

                        <div class="mt-2 max-h-48 divide-y divide-amber-50 overflow-y-auto rounded-md border border-amber-100 bg-white">
                            <div v-for="product in products" :key="product.id" class="flex items-center gap-2 px-2.5 py-1.5">
                                <n-icon size="14" class="flex-shrink-0 text-gray-400">
                                    <CubeOutline />
                                </n-icon>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-semibold text-gray-800" :title="product.name">
                                        {{ product.name }}
                                    </p>
                                    <p class="truncate text-[10px] font-mono text-gray-400">{{ product.sku }}</p>
                                </div>
                                <span
                                    v-if="product.subcategory"
                                    class="flex-shrink-0 rounded-full bg-blue-50 px-1.5 py-0.5 text-[10px] font-semibold text-blue-600"
                                >
                                    {{ product.subcategory }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="isCategory && subcategories.length"
                        class="rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700"
                    >
                        <p class="font-semibold">
                            También se eliminarán en cascada sus {{ subcategories.length }}
                            {{ subcategories.length === 1 ? 'subcategoría' : 'subcategorías' }}:
                        </p>
                        <div class="mt-1.5 flex flex-wrap gap-1">
                            <span
                                v-for="subcategory in subcategories"
                                :key="subcategory.id"
                                class="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-red-600"
                            >
                                {{ subcategory.name }}
                            </span>
                        </div>
                    </div>
                </template>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2">
                    <n-button :disabled="deleting" @click="close">Cancelar</n-button>
                    <n-button type="error" :loading="deleting" :disabled="loading" @click="confirmDelete">
                        <template #icon><n-icon><TrashOutline /></n-icon></template>
                        Sí, eliminar
                    </n-button>
                </div>
            </template>
        </n-card>
    </n-modal>
</template>
