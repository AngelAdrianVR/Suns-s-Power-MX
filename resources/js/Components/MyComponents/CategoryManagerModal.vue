<script setup>
import { ref, watch } from 'vue';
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
    NTag,
    NThing,
    createDiscreteApi,
} from 'naive-ui';
import { AddOutline, ChevronDownOutline, ChevronUpOutline, ListOutline, TrashOutline } from '@vicons/ionicons5';
import TaxonomyDeleteModal from './TaxonomyDeleteModal.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:show', 'deleted']);

const { notification } = createDiscreteApi(['notification']);

const showDeleteModal = ref(false);
const deleteTarget = ref(null);
const reorderingId = ref(null);

const orderedCategories = ref([]);

watch(
    () => props.categories,
    (categories) => {
        orderedCategories.value = [...(categories || [])];
    },
    { immediate: true, deep: true }
);

const categoryForm = useForm({
    name: '',
});

const moveCategory = (index, direction) => {
    const targetIndex = index + direction;
    if (reorderingId.value !== null || targetIndex < 0 || targetIndex >= orderedCategories.value.length) {
        return;
    }

    const next = [...orderedCategories.value];
    const [moved] = next.splice(index, 1);
    next.splice(targetIndex, 0, moved);
    orderedCategories.value = next;

    reorderingId.value = moved.id;
    router.post(route('categories.reorder'), {
        items: next.map((category, position) => ({
            id: category.id,
            order: position + 1,
        })),
    }, {
        preserveScroll: true,
        preserveState: true,
        onError: () => {
            orderedCategories.value = [...props.categories];
            notification.error({ title: 'Error', content: 'No se pudo guardar el orden de las categorías.' });
        },
        onFinish: () => {
            reorderingId.value = null;
        },
    });
};

const createCategory = () => {
    if (!categoryForm.name.trim()) return;

    categoryForm.post(route('categories.store'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({ title: 'Éxito', content: 'Categoría agregada', duration: 2000 });
            categoryForm.reset();
        },
        onError: () => {
            notification.error({ title: 'Error', content: 'No se pudo crear la categoría.' });
        },
    });
};

const openDeleteModal = (category) => {
    deleteTarget.value = category;
    showDeleteModal.value = true;
};

const handleCategoryDeleted = (categoryId) => {
    emit('deleted', categoryId);
};
</script>

<template>
    <n-modal :show="show" @update:show="emit('update:show', $event)">
        <n-card
            style="width: 560px; max-width: 94vw;"
            title="Gestionar Categorías"
            :bordered="false"
            size="huge"
            role="dialog"
            aria-modal="true"
            closable
            @close="emit('update:show', false)"
        >
            <template #header-extra>
                <n-icon size="24"><ListOutline /></n-icon>
            </template>

            <div class="space-y-4">
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <n-input-group>
                        <n-input
                            v-model:value="categoryForm.name"
                            placeholder="Nueva Categoría (Ej. Inversores)"
                            @keydown.enter.prevent="createCategory"
                        />
                        <n-button
                            type="primary"
                            :loading="categoryForm.processing"
                            :disabled="!categoryForm.name.trim()"
                            @click="createCategory"
                        >
                            <template #icon><n-icon><AddOutline /></n-icon></template>
                            Agregar
                        </n-button>
                    </n-input-group>
                    <span v-if="categoryForm.errors.name" class="mt-1 block text-xs text-red-500">
                        {{ categoryForm.errors.name }}
                    </span>
                </div>

                <div>
                    <p class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-500">
                        Orden de aparición
                    </p>
                    <div class="max-h-72 overflow-y-auto pr-2">
                        <n-list hoverable>
                            <n-list-item v-for="(category, index) in orderedCategories" :key="category.id">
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
                                            @click="moveCategory(index, -1)"
                                        >
                                            <template #icon><n-icon :size="14"><ChevronUpOutline /></n-icon></template>
                                        </n-button>
                                        <n-button
                                            size="tiny"
                                            quaternary
                                            circle
                                            title="Bajar"
                                            :disabled="index === orderedCategories.length - 1 || reorderingId !== null"
                                            @click="moveCategory(index, 1)"
                                        >
                                            <template #icon><n-icon :size="14"><ChevronDownOutline /></n-icon></template>
                                        </n-button>
                                        <n-button size="tiny" type="error" ghost circle @click="openDeleteModal(category)">
                                            <template #icon><n-icon><TrashOutline /></n-icon></template>
                                        </n-button>
                                    </div>
                                </template>
                                <n-thing :title="category.name">
                                    <template #description>
                                        <div v-if="category.subcategories?.length" class="mt-1 flex flex-wrap gap-1">
                                            <n-tag
                                                v-for="subcategory in category.subcategories"
                                                :key="subcategory.id"
                                                size="tiny"
                                                :bordered="false"
                                                type="info"
                                            >
                                                {{ subcategory.name }}
                                            </n-tag>
                                        </div>
                                        <span v-else class="mt-1 block text-xs text-gray-400">Sin subcategorías</span>
                                    </template>
                                </n-thing>
                            </n-list-item>

                            <div v-if="orderedCategories.length === 0" class="py-4 text-center text-xs text-gray-400">
                                No hay categorías registradas.
                            </div>
                        </n-list>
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
        kind="category"
        :target="deleteTarget"
        @deleted="handleCategoryDeleted"
    />
</template>
