<script setup>
import { computed, ref, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import {
    NButton,
    NCard,
    NIcon,
    NInput,
    NInputGroup,
    NList,
    NListItem,
    NModal,
    NSelect,
    NThing,
    createDiscreteApi,
} from 'naive-ui';
import { AddOutline, ChevronDownOutline, ChevronUpOutline, ListOutline, TrashOutline } from '@vicons/ionicons5';
import { sameId } from '@/utils/productTaxonomy';
import TaxonomyDeleteModal from './TaxonomyDeleteModal.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
    initialCategoryId: { type: [Number, String], default: null },
});

const emit = defineEmits(['update:show', 'deleted']);

const { notification } = createDiscreteApi(['notification']);

const showDeleteModal = ref(false);
const deleteTarget = ref(null);

const selectedCategoryId = ref(null);

const categoryOptions = computed(() =>
    props.categories.map((category) => ({ label: category.name, value: category.id }))
);

const selectedCategory = computed(() =>
    props.categories.find((category) => sameId(category.id, selectedCategoryId.value)) || null
);

const subcategories = computed(() => selectedCategory.value?.subcategories || []);

const orderedSubcategories = ref([]);
const reorderingId = ref(null);

watch(
    subcategories,
    (list) => {
        orderedSubcategories.value = [...(list || [])];
    },
    { immediate: true, deep: true }
);

watch(selectedCategoryId, () => {
    reorderingId.value = null;
});

const form = useForm({
    category_id: null,
    name: '',
});

const moveSubcategory = (index, direction) => {
    const targetIndex = index + direction;
    if (reorderingId.value !== null || targetIndex < 0 || targetIndex >= orderedSubcategories.value.length) {
        return;
    }

    const next = [...orderedSubcategories.value];
    const [moved] = next.splice(index, 1);
    next.splice(targetIndex, 0, moved);
    orderedSubcategories.value = next;

    reorderingId.value = moved.id;
    router.post(route('subcategories.reorder'), {
        category_id: selectedCategoryId.value,
        items: next.map((subcategory, position) => ({
            id: subcategory.id,
            order: position + 1,
        })),
    }, {
        preserveScroll: true,
        preserveState: true,
        onError: () => {
            orderedSubcategories.value = [...subcategories.value];
            notification.error({ title: 'Error', content: 'No se pudo guardar el orden de las subcategorías.' });
        },
        onFinish: () => {
            reorderingId.value = null;
        },
    });
};

watch(
    () => props.show,
    (isOpen) => {
        if (!isOpen) return;
        const initialExists = props.categories.some((category) => sameId(category.id, props.initialCategoryId));
        selectedCategoryId.value = initialExists
            ? props.initialCategoryId
            : (props.categories[0]?.id ?? null);
        form.clearErrors();
        form.name = '';
    }
);

const createSubcategory = () => {
    if (!selectedCategoryId.value || !form.name.trim()) return;

    form.category_id = selectedCategoryId.value;
    form.post(route('subcategories.store'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({ title: 'Éxito', content: 'Subcategoría agregada', duration: 2000 });
            form.name = '';
        },
        onError: () => {
            notification.error({ title: 'Error', content: 'No se pudo crear la subcategoría.' });
        },
    });
};

const openDeleteModal = (subcategory) => {
    deleteTarget.value = subcategory;
    showDeleteModal.value = true;
};

const handleSubcategoryDeleted = (subcategoryId) => {
    emit('deleted', subcategoryId);
};
</script>

<template>
    <n-modal :show="show" @update:show="emit('update:show', $event)">
        <n-card
            style="width: 520px; max-width: 94vw;"
            title="Gestionar Subcategorías"
            :bordered="false"
            size="huge"
            role="dialog"
            aria-modal="true"
        >
            <template #header-extra>
                <n-icon size="24"><ListOutline /></n-icon>
            </template>

            <div class="space-y-4">
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 space-y-3">
                    <div>
                        <p class="mb-1 text-xs font-bold uppercase tracking-wide text-gray-500">Categoría padre</p>
                        <n-select
                            v-model:value="selectedCategoryId"
                            :options="categoryOptions"
                            placeholder="Selecciona una categoría"
                            filterable
                            :disabled="categories.length === 0"
                        />
                        <p class="mt-1 text-[11px] text-gray-400">
                            La subcategoría se guardará ligada a la categoría seleccionada.
                        </p>
                    </div>

                    <n-input-group>
                        <n-input
                            v-model:value="form.name"
                            placeholder="Nueva Subcategoría"
                            :disabled="!selectedCategoryId"
                            @keydown.enter.prevent="createSubcategory"
                        />
                        <n-button
                            type="primary"
                            :loading="form.processing"
                            :disabled="!selectedCategoryId || !form.name.trim()"
                            @click="createSubcategory"
                        >
                            <template #icon><n-icon><AddOutline /></n-icon></template>
                            Agregar
                        </n-button>
                    </n-input-group>
                    <span v-if="form.errors.name" class="block text-xs text-red-500">
                        {{ form.errors.name }}
                    </span>
                    <span v-if="form.errors.category_id" class="block text-xs text-red-500">
                        {{ form.errors.category_id }}
                    </span>
                </div>

                <div>
                    <p class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-500">
                        Subcategorías
                        <span v-if="selectedCategory" class="font-normal normal-case text-gray-400">
                            · {{ selectedCategory.name }}
                        </span>
                    </p>
                </div>

                <div class="max-h-64 overflow-y-auto pr-2">
                    <n-list v-if="selectedCategory" hoverable>
                        <n-list-item v-for="(subcategory, index) in orderedSubcategories" :key="subcategory.id">
                            <template #suffix>
                                <div class="flex items-center gap-1">
                                    <span class="inline-flex h-5 min-w-5 items-center justify-center rounded bg-gray-100 px-1 text-[10px] font-bold text-gray-500">
                                        {{ index + 1 }}
                                    </span>
                                    <n-button
                                        size="tiny"
                                        quaternary
                                        circle
                                        title="Subir"
                                        :disabled="index === 0 || reorderingId !== null"
                                        @click="moveSubcategory(index, -1)"
                                    >
                                        <template #icon><n-icon :size="14"><ChevronUpOutline /></n-icon></template>
                                    </n-button>
                                    <n-button
                                        size="tiny"
                                        quaternary
                                        circle
                                        title="Bajar"
                                        :disabled="index === orderedSubcategories.length - 1 || reorderingId !== null"
                                        @click="moveSubcategory(index, 1)"
                                    >
                                        <template #icon><n-icon :size="14"><ChevronDownOutline /></n-icon></template>
                                    </n-button>
                                    <n-button size="tiny" type="error" ghost circle @click="openDeleteModal(subcategory)">
                                        <template #icon><n-icon><TrashOutline /></n-icon></template>
                                    </n-button>
                                </div>
                            </template>
                            <n-thing :title="subcategory.name" />
                        </n-list-item>

                        <div v-if="orderedSubcategories.length === 0" class="py-4 text-center text-xs text-gray-400">
                            Esta categoría aún no tiene subcategorías.
                        </div>
                    </n-list>

                    <div v-else class="py-4 text-center text-xs text-gray-400">
                        No hay categorías registradas.
                    </div>
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end">
                    <n-button @click="emit('update:show', false)">Cerrar</n-button>
                </div>
            </template>
        </n-card>
    </n-modal>

    <TaxonomyDeleteModal
        v-model:show="showDeleteModal"
        kind="subcategory"
        :target="deleteTarget"
        @deleted="handleSubcategoryDeleted"
    />
</template>
