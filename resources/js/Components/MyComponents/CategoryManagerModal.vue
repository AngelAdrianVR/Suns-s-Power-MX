<script setup>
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
    NTag,
    NThing,
    createDiscreteApi,
} from 'naive-ui';
import { AddOutline, ListOutline, TrashOutline } from '@vicons/ionicons5';

const props = defineProps({
    show: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:show']);

const { notification } = createDiscreteApi(['notification']);

const categoryForm = useForm({
    name: '',
});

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

const deleteCategory = (category) => {
    router.delete(route('categories.destroy', category.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({ title: 'Éxito', content: 'Categoría eliminada', duration: 2000 });
        },
        onError: (errors) => {
            const message = errors?.category || errors?.error || 'No se pudo eliminar la categoría.';
            notification.error({ title: 'Error', content: message, duration: 4000 });
        },
    });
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

                <div class="max-h-72 overflow-y-auto pr-2">
                    <n-list hoverable>
                        <n-list-item v-for="category in props.categories" :key="category.id">
                            <template #suffix>
                                <n-popconfirm
                                    positive-text="Sí, eliminar"
                                    negative-text="Cancelar"
                                    @positive-click="deleteCategory(category)"
                                >
                                    <template #trigger>
                                        <n-button size="tiny" type="error" ghost circle>
                                            <template #icon><n-icon><TrashOutline /></n-icon></template>
                                        </n-button>
                                    </template>
                                    ¿Estás seguro de eliminar "{{ category.name }}"?
                                </n-popconfirm>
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

                        <div v-if="props.categories.length === 0" class="py-4 text-center text-xs text-gray-400">
                            No hay categorías registradas.
                        </div>
                    </n-list>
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
