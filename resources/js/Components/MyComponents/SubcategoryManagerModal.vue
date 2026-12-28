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
    NPopconfirm,
    NSelect,
    NThing,
    createDiscreteApi,
} from 'naive-ui';
import { AddOutline, ListOutline, TrashOutline } from '@vicons/ionicons5';
import { sameId } from '@/utils/productTaxonomy';

const props = defineProps({
    show: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
    initialCategoryId: { type: [Number, String], default: null },
});

const emit = defineEmits(['update:show', 'deleted']);

const { notification } = createDiscreteApi(['notification']);

const selectedCategoryId = ref(null);

const categoryOptions = computed(() =>
    props.categories.map((category) => ({ label: category.name, value: category.id }))
);

const selectedCategory = computed(() =>
    props.categories.find((category) => sameId(category.id, selectedCategoryId.value)) || null
);

const subcategories = computed(() => selectedCategory.value?.subcategories || []);

const form = useForm({
    category_id: null,
    name: '',
});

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

const deleteSubcategory = (subcategory) => {
    router.delete(route('subcategories.destroy', subcategory.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({ title: 'Éxito', content: 'Subcategoría eliminada', duration: 2000 });
            emit('deleted', subcategory.id);
        },
        onError: (errors) => {
            const message = errors?.subcategory || 'No se pudo eliminar la subcategoría.';
            notification.error({ title: 'Error', content: message, duration: 4000 });
        },
    });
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
                        <n-list-item v-for="subcategory in subcategories" :key="subcategory.id">
                            <template #suffix>
                                <n-popconfirm
                                    positive-text="Sí, eliminar"
                                    negative-text="Cancelar"
                                    @positive-click="deleteSubcategory(subcategory)"
                                >
                                    <template #trigger>
                                        <n-button size="tiny" type="error" ghost circle>
                                            <template #icon><n-icon><TrashOutline /></n-icon></template>
                                        </n-button>
                                    </template>
                                    ¿Estás seguro de eliminar "{{ subcategory.name }}"?
                                </n-popconfirm>
                            </template>
                            <n-thing :title="subcategory.name" />
                        </n-list-item>

                        <div v-if="subcategories.length === 0" class="py-4 text-center text-xs text-gray-400">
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
</template>
