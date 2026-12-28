<script setup>
import { computed, watch } from 'vue';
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
    NTag,
    NThing,
    createDiscreteApi,
} from 'naive-ui';
import { AddOutline, TrashOutline } from '@vicons/ionicons5';

const props = defineProps({
    show: { type: Boolean, default: false },
    product: { type: Object, default: null },
    categories: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:show']);

const { notification } = createDiscreteApi(['notification']);

const normalizeId = (value) => (value === null || value === undefined || value === '' ? null : Number(value));

const assignForm = useForm({
    category_id: null,
    subcategory_id: null,
});

const createForm = useForm({
    category_id: null,
    name: '',
});

const categoryOptions = computed(() =>
    props.categories.map((category) => ({
        label: category.name,
        value: category.id,
    }))
);

const currentCategory = computed(() =>
    props.categories.find((category) => String(category.id) === String(assignForm.category_id)) || null
);

const subcategories = computed(() => currentCategory.value?.subcategories || []);

const subcategoryOptions = computed(() =>
    subcategories.value.map((subcategory) => ({
        label: subcategory.name,
        value: subcategory.id,
    }))
);

watch(
    () => props.show,
    (isOpen) => {
        if (!isOpen) return;
        assignForm.category_id = normalizeId(props.product?.category_id);
        assignForm.subcategory_id = normalizeId(props.product?.subcategory_id);
        assignForm.clearErrors();
        createForm.clearErrors();
        createForm.name = '';
    }
);

const handleCategoryChange = (value) => {
    const nextCategoryId = normalizeId(value);
    if (String(nextCategoryId) === String(assignForm.category_id)) return;
    assignForm.category_id = nextCategoryId;
    assignForm.subcategory_id = null;
};

const handleSubcategoryChange = (value) => {
    assignForm.subcategory_id = normalizeId(value);
};

const createSubcategory = () => {
    if (!assignForm.category_id || !createForm.name.trim()) return;

    createForm.category_id = assignForm.category_id;
    const previousIds = subcategories.value.map((subcategory) => String(subcategory.id));

    createForm.post(route('subcategories.store'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            const created = subcategories.value.find(
                (subcategory) => !previousIds.includes(String(subcategory.id))
            );
            if (created) assignForm.subcategory_id = created.id;
            createForm.name = '';
            notification.success({ title: 'Éxito', content: 'Subcategoría agregada', duration: 2000 });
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
            if (String(assignForm.subcategory_id) === String(subcategory.id)) {
                assignForm.subcategory_id = null;
            }
            notification.success({ title: 'Éxito', content: 'Subcategoría eliminada', duration: 2000 });
        },
        onError: (errors) => {
            const message = errors?.subcategory || 'No se pudo eliminar la subcategoría.';
            notification.error({ title: 'Error', content: message, duration: 4000 });
        },
    });
};

const saveSubcategory = () => {
    if (!props.product) return;

    assignForm.patch(route('products.update_subcategory', props.product.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            emit('update:show', false);
            notification.success({ title: 'Éxito', content: 'Categoría y subcategoría actualizadas', duration: 2500 });
        },
        onError: () => {
            notification.error({ title: 'Error', content: 'No se pudo guardar la clasificación.' });
        },
    });
};
</script>

<template>
    <n-modal :show="show" @update:show="emit('update:show', $event)">
        <n-card
            style="width: 620px; max-width: 94vw;"
            title="Categoría y subcategoría del producto"
            :bordered="false"
            size="huge"
            role="dialog"
            aria-modal="true"
            closable
            @close="emit('update:show', false)"
        >
            <div v-if="product" class="space-y-4">
                <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                    <p class="text-[11px] font-bold uppercase tracking-wide text-gray-400">Producto</p>
                    <p class="text-sm font-bold text-gray-800">{{ product.name }}</p>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                        <n-tag size="small" :bordered="false" type="info">{{ product.category }}</n-tag>
                        <n-tag v-if="product.subcategory" size="small" :bordered="false" type="default">
                            {{ product.subcategory }}
                        </n-tag>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <p class="mb-1 text-xs font-bold uppercase tracking-wide text-gray-400">Categoría</p>
                        <n-select
                            :value="assignForm.category_id"
                            :options="categoryOptions"
                            placeholder="Selecciona una categoría"
                            filterable
                            @update:value="handleCategoryChange"
                        />
                        <span v-if="assignForm.errors.category_id" class="mt-1 block text-xs text-red-500">
                            {{ assignForm.errors.category_id }}
                        </span>
                    </div>

                    <div>
                        <p class="mb-1 text-xs font-bold uppercase tracking-wide text-gray-400">Subcategoría (Opcional)</p>
                        <n-select
                            :value="assignForm.subcategory_id"
                            :options="subcategoryOptions"
                            placeholder="Opcional · solo categoría"
                            clearable
                            filterable
                            :disabled="!currentCategory"
                            @update:value="handleSubcategoryChange"
                        />
                        <span v-if="assignForm.errors.subcategory_id" class="mt-1 block text-xs text-red-500">
                            {{ assignForm.errors.subcategory_id }}
                        </span>
                    </div>
                </div>

                <p class="text-[11px] text-gray-400">
                    La subcategoría se guardará ligada a la categoría seleccionada. Puedes dejarla vacía si el producto solo pertenece a la categoría.
                </p>

                <div class="flex justify-end">
                    <n-button
                        type="primary"
                        :loading="assignForm.processing"
                        :disabled="!assignForm.category_id"
                        @click="saveSubcategory"
                    >
                        Guardar cambios
                    </n-button>
                </div>

                <div class="border-t border-gray-100 pt-4">
                    <p class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-400">
                        Administrar subcategorías
                        <span v-if="currentCategory" class="font-normal normal-case text-gray-400">
                            · {{ currentCategory.name }}
                        </span>
                    </p>

                    <n-input-group>
                        <n-input
                            v-model:value="createForm.name"
                            placeholder="Nueva subcategoría"
                            :disabled="!currentCategory"
                            @keydown.enter.prevent="createSubcategory"
                        />
                        <n-button
                            type="primary"
                            secondary
                            :loading="createForm.processing"
                            :disabled="!currentCategory || !createForm.name.trim()"
                            @click="createSubcategory"
                        >
                            <template #icon><n-icon><AddOutline /></n-icon></template>
                            Agregar
                        </n-button>
                    </n-input-group>
                    <span v-if="createForm.errors.name" class="mt-1 block text-xs text-red-500">
                        {{ createForm.errors.name }}
                    </span>

                    <div class="mt-3 max-h-52 overflow-y-auto pr-1">
                        <n-list v-if="subcategories.length" hoverable>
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
                        </n-list>
                        <div v-else class="py-4 text-center text-xs text-gray-400">
                            Esta categoría aún no tiene subcategorías.
                        </div>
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
