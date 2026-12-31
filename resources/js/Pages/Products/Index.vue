<script setup>
import { ref, watch, h, computed } from 'vue';
import { usePermissions } from '@/Composables/usePermissions'; // Importamos el composable
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { 
    NButton, NDataTable, NInput, NSpace, NTag, NAvatar, NCard, NIcon, NModal, NEmpty, NPagination, createDiscreteApi, NBadge,
    NSelect
} from 'naive-ui';
import { 
    SearchOutline, AddOutline, CreateOutline, TrashOutline, CubeOutline, AlertCircleOutline,
    AttachOutline, CloudDownloadOutline, OpenOutline, DocumentTextOutline, ImageOutline, ListOutline,
    RefreshOutline
} from '@vicons/ionicons5';
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';
import ProductSubcategoryModal from '@/Components/MyComponents/ProductSubcategoryModal.vue';
import OrganizeProductsModal from '@/Components/MyComponents/OrganizeProductsModal.vue';

// Props desde el controlador
const props = defineProps({
    products: Object,
    filters: Object,
    categories: { type: Array, default: () => [] },
    show_deleted: { type: Boolean, default: false },
    trashed_count: { type: Number, default: 0 },
});

// Permisos
const { hasPermission } = usePermissions();

// Configuración de Notificaciones
const { notification, dialog } = createDiscreteApi(['notification', 'dialog']);

const normalizeFilterId = (value) => (value === null || value === undefined || value === '' ? null : Number(value));

// Estado para búsqueda y filtros
const search = ref(props.filters.search || '');
const categoryFilter = ref(normalizeFilterId(props.filters.category_id));
const subcategoryFilter = ref(normalizeFilterId(props.filters.subcategory_id));
const showDeleted = ref(Boolean(props.show_deleted));

const categoryFilterOptions = computed(() =>
    (props.categories || []).map((category) => ({ label: category.name, value: category.id }))
);

const subcategoryFilterOptions = computed(() => {
    const category = (props.categories || []).find((cat) => String(cat.id) === String(categoryFilter.value));
    return (category?.subcategories || []).map((subcategory) => ({
        label: subcategory.name,
        value: subcategory.id,
    }));
});

const buildFilterParams = (extra = {}) => ({
    ...(search.value ? { search: search.value } : {}),
    ...(categoryFilter.value ? { category_id: categoryFilter.value } : {}),
    ...(subcategoryFilter.value ? { subcategory_id: subcategoryFilter.value } : {}),
    ...(showDeleted.value ? { deleted: 1 } : {}),
    ...extra,
});

const applyFilters = () => {
    router.get(route('products.index'), buildFilterParams(), { preserveState: true, replace: true });
};

const toggleDeleted = () => {
    showDeleted.value = !showDeleted.value;
    router.get(route('products.index'), buildFilterParams(), { preserveState: true, replace: true });
};

const handleCategoryChange = (value) => {
    categoryFilter.value = normalizeFilterId(value);
    subcategoryFilter.value = null;
    applyFilters();
};

const handleSubcategoryChange = (value) => {
    subcategoryFilter.value = normalizeFilterId(value);
    applyFilters();
};

// Debounce para búsqueda
let timeout = null;
watch(search, () => {
    clearTimeout(timeout);
    timeout = setTimeout(() => {
        applyFilters();
    }, 300);
});

watch(
    () => props.show_deleted,
    (value) => {
        showDeleted.value = Boolean(value);
    }
);

// Modal de archivos
const showFilesModal = ref(false);
const filesModalProduct = ref(null);

const showSubcategoryModal = ref(false);
const subcategoryModalProduct = ref(null);
const showOrganizeModal = ref(false);

const openSubcategoryModal = (product) => {
    subcategoryModalProduct.value = product;
    showSubcategoryModal.value = true;
};

const handleOrganizeUpdated = () => {
    router.reload({
        only: ['products', 'categories'],
        preserveState: true,
        preserveScroll: true,
    });
};

const openFilesModal = (product) => {
    filesModalProduct.value = product;
    showFilesModal.value = true;
};

const openFileInNewTab = (url) => {
    if (!url) return;
    window.open(url, '_blank', 'noopener,noreferrer');
};

const downloadFile = async (file) => {
    if (!file?.url) return;
    try {
        const response = await fetch(file.url);
        if (!response.ok) throw new Error('No se pudo descargar el archivo');
        const blob = await response.blob();
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = file.name || 'archivo';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(link.href);
    } catch (error) {
        openFileInNewTab(file.url);
    }
};

const getFileIcon = (mimeType) => {
    if (mimeType && mimeType.includes('image')) return ImageOutline;
    if (mimeType && mimeType.includes('pdf')) return DocumentTextOutline;
    return AttachOutline;
};

const attachmentsLabel = (product) => {
    const count = product?.attachments?.length || 0;
    return count > 0 ? `Archivos (${count})` : 'Archivos';
};

// Estado para el modal de imagen
const showImageModal = ref(false);
const selectedImage = ref('');

const openImageModal = (url) => {
    if(!url) return;
    selectedImage.value = url;
    showImageModal.value = true;
};

// Formateador de moneda (MXN)
const formatCurrency = (value) => {
    return new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN'
    }).format(value);
};

// Confirmar eliminación
const confirmDelete = (product) => {
    dialog.warning({
        title: 'Eliminar Producto',
        content: `¿Estás seguro de que deseas eliminar "${product.name}"? El producto se enviará a la papelera y podrás restaurarlo desde "Productos eliminados".`,
        positiveText: 'Eliminar',
        negativeText: 'Cancelar',
        onPositiveClick: () => {
            router.delete(route('products.destroy', product.id), {
                onSuccess: () => {
                    notification.success({
                        title: 'Éxito',
                        content: 'Producto eliminado correctamente',
                        duration: 3000
                    });
                }
            });
        }
    });
};

const restoreProduct = (product) => {
    router.post(route('products.restore', product.id), {}, {
        preserveScroll: true,
        onSuccess: () => {
            notification.success({
                title: 'Producto restaurado',
                content: `"${product.name}" volvió a estar activo.`,
                duration: 3000
            });
        },
        onError: (errors) => {
            const message = Object.values(errors || {}).flat().filter(Boolean)[0] || 'No se pudo restaurar el producto.';
            notification.error({ title: 'Error', content: message, duration: 4000 });
        }
    });
};

const confirmForceDelete = (product) => {
    dialog.warning({
        title: 'Eliminar definitivamente',
        content: `¿Eliminar definitivamente "${product.name}" de la base de datos? Esta acción no se puede deshacer. El producto se desvinculará de las órdenes, movimientos y registros históricos que lo referencian sin borrarlos.`,
        positiveText: 'Eliminar definitivamente',
        negativeText: 'Cancelar',
        onPositiveClick: () => {
            router.delete(route('products.force_destroy', product.id), {
                preserveScroll: true,
                onSuccess: () => {
                    notification.success({
                        title: 'Éxito',
                        content: 'Producto eliminado definitivamente',
                        duration: 3000
                    });
                },
                onError: (errors) => {
                    const message = Object.values(errors || {}).flat().filter(Boolean)[0] || 'No se pudo eliminar definitivamente el producto.';
                    notification.error({ title: 'No se puede eliminar', content: message, duration: 6000 });
                }
            });
        }
    });
};

const goToEdit = (id) => {
    router.get(route('products.edit', id));
};

const goToShow = (id) => {
    if (showDeleted.value) return;
    router.get(route('products.show', id));
};

// --- Configuración de Columnas (Naive UI DataTable) ---
const createColumns = () => [
    {
        title: 'Imagen',
        key: 'image_url',
        width: 80,
        align: 'center',
        render(row) {
            if (row.image_url) {
                return h(NAvatar, {
                    shape: 'square',
                    size: 48, 
                    src: row.image_url,
                    class: 'cursor-pointer hover:opacity-80 transition-opacity rounded-lg shadow-sm border border-gray-100',
                    objectFit: 'cover',
                    onClick: (e) => {
                        e.stopPropagation();
                        openImageModal(row.image_url);
                    }
                });
            } else {
                return h(NAvatar, {
                    shape: 'square',
                    size: 48,
                    class: 'bg-gray-50 text-gray-300 rounded-lg border border-dashed border-gray-200'
                }, { default: () => h(NIcon, { size: 24 }, { default: () => h(CubeOutline) }) });
            }
        }
    },
    {
        title: 'Producto / SKU',
        key: 'name',
        width: 250,
        sorter: 'default',
        render(row) {
            const isDeleted = Boolean(row.deleted_at);

            return h('div', { class: 'flex flex-col' }, [
                h('div', { class: 'flex items-center gap-1.5 flex-wrap' }, [
                    h('span', { class: 'font-bold text-gray-800 text-sm' }, row.name),
                    isDeleted
                        ? h(NTag, { type: 'error', size: 'tiny', bordered: false, round: true }, () => 'Producto eliminado')
                        : null,
                ]),
                h('span', { class: 'text-xs text-gray-400 font-mono mt-0.5' }, row.sku),
                isDeleted
                    ? h('span', { class: 'text-[10px] text-red-400 mt-0.5' }, `Eliminado: ${row.deleted_at}`)
                    : null,
            ]);
        }
    },
    {
        title: 'Stock',
        key: 'stock',
        width: 140, // Aumenté un poco el ancho para el ícono
        render(row) {
            let type = 'success';
            let showIcon = false;

            if (row.stock <= 0) {
                type = 'error';
                showIcon = true;
            } 
            else if (row.min_stock > 0 && row.stock <= row.min_stock) {
                type = 'warning';
                showIcon = true;
            }

            // Renderizamos un Tag que contiene opcionalmente el ícono
            return h(NTag, { type: type, size: 'small', bordered: false, round: true }, { 
                default: () => h('div', { class: 'flex items-center gap-1' }, [
                    showIcon ? h(NIcon, { component: AlertCircleOutline, class: 'text-xs' }) : null,
                    h('span', `${row.stock} uni.`)
                ])
            });
        }
    },
    {
        title: 'Categoría',
        key: 'category',
        width: 175,
        render(row) {
            const canEdit = hasPermission('products.edit') && !row.deleted_at;
            const tag = h(NTag, { type: 'default', size: 'small', bordered: false, round: true, class: 'bg-gray-100 text-gray-600' }, () => row.category);

            if (!canEdit) return tag;

            return h('div', { class: 'flex items-center gap-1.5' }, [
                tag,
                h(
                    NButton,
                    {
                        size: 'tiny',
                        circle: true,
                        secondary: true,
                        type: 'primary',
                        title: 'Editar categoría y subcategoría',
                        onClick: (e) => {
                            e.stopPropagation();
                            openSubcategoryModal(row);
                        }
                    },
                    { icon: () => h(NIcon, { size: 13 }, { default: () => h(CreateOutline) }) }
                )
            ]);
        }
    },
    {
        title: 'Subcategoría',
        key: 'subcategory',
        width: 175,
        render(row) {
            const canEdit = hasPermission('products.edit') && !row.deleted_at;

            if (!row.subcategory) {
                if (!canEdit) {
                    return h('span', { class: 'text-xs text-gray-400' }, 'Sin subcategoría');
                }

                return h(
                    NButton,
                    {
                        size: 'small',
                        secondary: true,
                        type: 'primary',
                        round: true,
                        onClick: (e) => {
                            e.stopPropagation();
                            openSubcategoryModal(row);
                        }
                    },
                    {
                        default: () => h('span', { class: 'flex items-center gap-1' }, [
                            h(NIcon, { size: 14 }, { default: () => h(AddOutline) }),
                            h('span', 'Agrega')
                        ])
                    }
                );
            }

            const tag = h(NTag, { type: 'info', size: 'small', bordered: false, round: true, class: 'bg-indigo-50 text-indigo-600' }, () => row.subcategory);

            if (!canEdit) return tag;

            return h('div', { class: 'flex items-center gap-1.5' }, [
                tag,
                h(
                    NButton,
                    {
                        size: 'tiny',
                        circle: true,
                        secondary: true,
                        type: 'primary',
                        title: 'Editar categoría y subcategoría',
                        onClick: (e) => {
                            e.stopPropagation();
                            openSubcategoryModal(row);
                        }
                    },
                    { icon: () => h(NIcon, { size: 13 }, { default: () => h(CreateOutline) }) }
                )
            ]);
        }
    },
    {
        title: 'Archivos',
        key: 'attachments',
        width: 140,
        align: 'center',
        render(row) {
            if (!row.attachments?.length) {
                return h('span', { class: 'text-xs italic text-gray-400' }, 'Sin archivos');
            }
            return h(
                NButton,
                {
                    size: 'small',
                    secondary: true,
                    type: 'info',
                    round: true,
                    onClick: (e) => {
                        e.stopPropagation();
                        openFilesModal(row);
                    }
                },
                {
                    default: () => h('span', { class: 'flex items-center gap-1' }, [
                        h(NIcon, { size: 14 }, { default: () => h(AttachOutline) }),
                        h('span', attachmentsLabel(row))
                    ])
                }
            );
        }
    },
    {
        title: () => {
            if (!hasPermission('products.view_costs')) return '';
            return h('div', { class: 'flex items-center gap-1' }, [
                h('span', 'Costo'),
                h(PermissionTooltip, { permission: 'products.view_costs', placement: 'top', size: 13 })
            ]);
        },
        key: 'purchase_price',
        width: 110,
        render(row) {
            if ( hasPermission('products.view_costs') ) {
                return h('div', { class: 'font-semibold text-emerald-600' }, formatCurrency(row.purchase_price));
            }
        }
    },
    {
        title: 'Precio Venta',
        key: 'sale_price',
        width: 90,
        render(row) {
            return h('div', { class: 'font-semibold text-emerald-600' }, formatCurrency(row.sale_price));
        }
    },
    {
        title: () => h('div', { class: 'flex items-center gap-1' }, [
            h(PermissionTooltip, { permission: 'products.edit', placement: 'top', size: 13 }),
            h(PermissionTooltip, { permission: 'products.restore', placement: 'top', size: 13 }),
            h(PermissionTooltip, { permission: 'products.delete', placement: 'top', size: 13 }),
        ]),
        key: 'actions',
        width: 110,
        render(row) {
            const isDeleted = Boolean(row.deleted_at);
            const canEdit = hasPermission('products.edit');
            const canRestore = hasPermission('products.restore');
            const canDelete = hasPermission('products.delete');

            if (isDeleted) {
                if (!canRestore && !canDelete) return null;

                return h(NSpace, { justify: 'end' }, () => [
                    canRestore ? h(
                        NButton,
                        {
                            circle: true,
                            size: 'small',
                            type: 'success',
                            ghost: true,
                            title: 'Restaurar producto',
                            onClick: (e) => {
                                e.stopPropagation();
                                restoreProduct(row);
                            }
                        },
                        { icon: () => h(NIcon, null, { default: () => h(RefreshOutline) }) }
                    ) : null,
                    canDelete ? h(
                        NButton,
                        {
                            circle: true,
                            size: 'small',
                            type: 'error',
                            ghost: true,
                            title: 'Eliminar definitivamente',
                            onClick: (e) => {
                                e.stopPropagation();
                                confirmForceDelete(row);
                            }
                        },
                        { icon: () => h(NIcon, null, { default: () => h(TrashOutline) }) }
                    ) : null
                ]);
            }

            if (!canEdit && !canDelete) return null;

            return h(NSpace, { justify: 'end' }, () => [
                canEdit ? h(
                    NButton,
                    {
                        circle: true,
                        size: 'small',
                        type: 'warning',
                        ghost: true,
                        onClick: (e) => {
                            e.stopPropagation();
                            goToEdit(row.id);
                        }
                    },
                    { icon: () => h(NIcon, null, { default: () => h(CreateOutline) }) }
                ) : null,
                canDelete ? h(
                    NButton,
                    {
                        circle: true,
                        size: 'small',
                        type: 'error',
                        ghost: true,
                        onClick: (e) => {
                            e.stopPropagation();
                            confirmDelete(row);
                        }
                    },
                    { icon: () => h(NIcon, null, { default: () => h(TrashOutline) }) }
                ) : null
            ]);
        }
    }
];

const columns = computed(() => createColumns());

const handlePageChange = (page) => {
    router.get(route('products.index'), buildFilterParams({ page }), { preserveState: true });
};

// Propiedades de la fila
const rowProps = (row) => {
    if (row.deleted_at) {
        return { style: 'cursor: default;' };
    }

    return {
        style: 'cursor: pointer;',
        onClick: () => goToShow(row.id)
    };
};

</script>

<template>
    <AppLayout title="Inventario">
        <template #header>
            <div class="flex flex-col md:flex-row justify-between items-center gap-4">
                <div>
                    <h2 class="font-semibold text-2xl text-gray-800 leading-tight">
                        Catálogo de Productos
                    </h2>
                    <p class="text-sm text-gray-500 mt-1">
                        {{ showDeleted ? 'Mostrando únicamente productos eliminados' : 'Gestiona el inventario por sucursal' }}
                    </p>
                </div>
                <!-- Botones de acción -->
                <div class="flex flex-wrap items-center gap-2">
                    <PermissionTooltip permission="products.view_deleted" placement="bottom" :size="14" />
                    <n-button
                        v-if="hasPermission('products.view_deleted')"
                        :type="showDeleted ? 'primary' : 'default'"
                        :secondary="!showDeleted"
                        round
                        size="large"
                        @click="toggleDeleted"
                    >
                        <template #icon>
                            <n-icon><TrashOutline /></n-icon>
                        </template>
                        {{ showDeleted ? 'Ver productos activos' : 'Productos eliminados' }}
                        <span
                            v-if="!showDeleted && trashed_count > 0"
                            class="ml-1.5 inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full bg-red-100 text-red-600 text-[11px] font-bold"
                        >
                            {{ trashed_count }}
                        </span>
                    </n-button>

                    <PermissionTooltip permission="products.edit" placement="bottom" :size="14" />
                    <n-button
                        v-if="!showDeleted && hasPermission('products.edit')"
                        type="info"
                        secondary
                        round
                        size="large"
                        @click="showOrganizeModal = true"
                    >
                        <template #icon>
                            <n-icon><ListOutline /></n-icon>
                        </template>
                        Organizar productos
                    </n-button>

                    <PermissionTooltip permission="products.create" placement="bottom" :size="14" />
                    <Link v-if="!showDeleted && hasPermission('products.create')" :href="route('products.create')">
                        <n-button type="primary" round size="large" class="shadow-md hover:shadow-lg transition-shadow duration-300">
                            <template #icon>
                                <n-icon><AddOutline /></n-icon>
                            </template>
                            Nuevo Producto
                        </n-button>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8 min-h-screen">
            <div class="max-w-[95rem] mx-auto sm:px-6 lg:px-8">
                
                <!-- Barra de búsqueda y filtros -->
                <div class="mb-6 px-4 sm:px-0 flex flex-col lg:flex-row lg:items-center gap-3">
                    <n-input 
                        v-model:value="search" 
                        type="text" 
                        placeholder="Buscar por nombre, SKU o descripción..." 
                        class="w-full lg:max-w-md shadow-sm rounded-full"
                        clearable
                        round
                        size="large"
                    >
                        <template #prefix>
                            <n-icon :component="SearchOutline" class="text-gray-400" />
                        </template>
                    </n-input>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                        <n-select
                            :value="categoryFilter"
                            :options="categoryFilterOptions"
                            placeholder="Filtrar por categoría"
                            clearable
                            filterable
                            class="w-full sm:w-52"
                            @update:value="handleCategoryChange"
                        />
                        <n-select
                            :value="subcategoryFilter"
                            :options="subcategoryFilterOptions"
                            placeholder="Filtrar por subcategoría"
                            clearable
                            filterable
                            :disabled="!categoryFilter"
                            class="w-full sm:w-56"
                            @update:value="handleSubcategoryChange"
                        />
                    </div>
                </div>

                <!-- TABLA (Escritorio) -->
                <div class="hidden md:block bg-white/80 backdrop-blur-xl rounded-3xl shadow-lg border border-gray-100 overflow-flow">
                    <n-data-table
                        :columns="columns"
                        :data="products.data"
                        :pagination="false"
                        :bordered="false"
                        single-column
                        :row-props="rowProps"
                        class="custom-table"
                    />
                    <!-- Paginación -->
                    <div class="p-4 flex justify-end border-t border-gray-100" v-if="products.total > 0">
                        <n-pagination
                            :page="products.current_page"
                            :page-count="products.last_page"
                            :on-update:page="handlePageChange"
                        />
                    </div>
                </div>

                <!-- CARDS (Móvil) -->
                <div class="md:hidden space-y-4 px-4 sm:px-0">
                    <div v-if="products.data.length === 0" class="flex justify-center mt-10">
                        <n-empty description="No se encontraron productos" />
                    </div>

                    <div 
                        v-for="product in products.data" 
                        :key="product.id" 
                        class="bg-white rounded-2xl p-4 shadow-sm border border-gray-100 flex items-start gap-4 relative overflow-hidden"
                        :class="{ 'cursor-default': product.deleted_at, 'cursor-pointer': !product.deleted_at }"
                        @click="goToShow(product.id)"
                    >
                        <!-- Imagen -->
                        <div class="flex-shrink-0" @click.stop>
                            <n-avatar 
                                shape="square"
                                :size="72" 
                                :src="product.image_url" 
                                class="cursor-pointer border border-gray-100 shadow-sm rounded-xl bg-gray-50 object-cover"
                                @click="openImageModal(product.image_url)"
                            >
                                <template #fallback>
                                    <n-icon :size="32" class="text-gray-300"><CubeOutline/></n-icon>
                                </template>
                            </n-avatar>
                        </div>

                        <!-- Info -->
                        <div class="flex-grow min-w-0">
                            <div class="flex justify-between items-start">
                                <!-- Nombre del producto: eliminada clase 'truncate', agregada 'break-words' y pr-20 para espacio de botones -->
                                <div class="pr-20"> 
                                    <h3 class="text-lg font-bold text-gray-800 leading-tight break-words flex flex-wrap items-center gap-1.5">
                                        <span>{{ product.name }}</span>
                                        <n-tag v-if="product.deleted_at" type="error" size="tiny" :bordered="false" round>
                                            Producto eliminado
                                        </n-tag>
                                    </h3>
                                    <p class="text-xs text-gray-400 font-mono mt-0.5">{{ product.sku }}</p>
                                    <p v-if="product.deleted_at" class="text-[10px] text-red-400 mt-0.5">
                                        Eliminado: {{ product.deleted_at }}
                                    </p>
                                </div>
                                
                                <!-- Botones de Acción (Móvil) -->
                                <div class="flex gap-1 absolute top-4 right-4 md:static">
                                    <template v-if="product.deleted_at">
                                        <button 
                                            v-if="hasPermission('products.restore')"
                                            title="Restaurar producto"
                                            @click.stop="restoreProduct(product)"
                                            class="text-emerald-600 hover:bg-emerald-50 p-2 rounded-full transition"
                                        >
                                            <n-icon size="20"><RefreshOutline /></n-icon>
                                        </button>
                                        <button 
                                            v-if="hasPermission('products.delete')"
                                            title="Eliminar definitivamente"
                                            @click.stop="confirmForceDelete(product)"
                                            class="text-red-500 hover:bg-red-50 p-2 rounded-full transition"
                                        >
                                            <n-icon size="20"><TrashOutline /></n-icon>
                                        </button>
                                    </template>
                                    <template v-else>
                                        <button 
                                            v-if="hasPermission('products.edit')"
                                            @click.stop="goToEdit(product.id)"
                                            class="text-amber-500 hover:bg-amber-50 p-2 rounded-full transition"
                                        >
                                            <n-icon size="20"><CreateOutline /></n-icon>
                                        </button>
                                        <button 
                                            v-if="hasPermission('products.delete')"
                                            @click.stop="confirmDelete(product)"
                                            class="text-red-500 hover:bg-red-50 p-2 rounded-full transition"
                                        >
                                            <n-icon size="20"><TrashOutline /></n-icon>
                                        </button>
                                    </template>
                                </div>
                            </div>
                            
                                    <!-- Datos de Stock (Mobile) -->
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                
                                <div 
                                    class="flex items-center gap-1 px-2 py-1 rounded text-xs font-bold"
                                    :class="{
                                        'bg-red-50 text-red-600': product.stock <= 0,
                                        'bg-amber-50 text-amber-600': product.stock > 0 && product.min_stock > 0 && product.stock <= product.min_stock,
                                        'bg-green-50 text-green-600': product.stock > 0 && !(product.min_stock > 0 && product.stock <= product.min_stock)
                                    }"
                                >
                                    <n-icon v-if="product.stock <= 0 || (product.min_stock > 0 && product.stock <= product.min_stock)" :component="AlertCircleOutline"/>
                                    <n-icon v-else :component="CubeOutline"/>
                                    <span>{{ product.stock }} uni.</span>
                                </div>
                            </div>

                            <div class="mt-2 flex items-center justify-between gap-2">
                                <div class="flex flex-col min-w-0 items-start">
                                    <div class="flex items-center gap-1">
                                        <span class="text-xs text-gray-400 truncate">{{ product.category }}</span>
                                        <n-button
                                            v-if="hasPermission('products.edit') && !product.deleted_at"
                                            size="tiny"
                                            quaternary
                                            circle
                                            title="Editar categoría y subcategoría"
                                            @click.stop="openSubcategoryModal(product)"
                                        >
                                            <template #icon>
                                                <n-icon :size="13"><CreateOutline /></n-icon>
                                            </template>
                                        </n-button>
                                    </div>

                                    <div v-if="product.subcategory" class="flex items-center gap-1">
                                        <span class="text-xs font-medium text-indigo-500 truncate">{{ product.subcategory }}</span>
                                        <n-button
                                            v-if="hasPermission('products.edit') && !product.deleted_at"
                                            size="tiny"
                                            quaternary
                                            circle
                                            title="Editar categoría y subcategoría"
                                            @click.stop="openSubcategoryModal(product)"
                                        >
                                            <template #icon>
                                                <n-icon :size="13"><CreateOutline /></n-icon>
                                            </template>
                                        </n-button>
                                    </div>
                                    <template v-else>
                                        <n-button
                                            v-if="hasPermission('products.edit') && !product.deleted_at"
                                            size="tiny"
                                            secondary
                                            type="primary"
                                            round
                                            class="mt-1"
                                            @click.stop="openSubcategoryModal(product)"
                                        >
                                            <template #icon>
                                                <n-icon :size="13"><AddOutline /></n-icon>
                                            </template>
                                            Agrega
                                        </n-button>
                                        <span v-else class="text-xs italic text-gray-400">Sin subcategoría</span>
                                    </template>
                                </div>
                                <div class="flex items-center gap-2 flex-shrink-0">
                                    <n-button
                                        v-if="product.attachments?.length"
                                        size="tiny"
                                        secondary
                                        type="info"
                                        round
                                        @click.stop="openFilesModal(product)"
                                    >
                                        <template #icon>
                                            <n-icon :size="13"><AttachOutline /></n-icon>
                                        </template>
                                        {{ attachmentsLabel(product) }}
                                    </n-button>
                                    <span v-else class="text-xs italic text-gray-400">Sin archivos</span>
                                    <span class="text-lg font-bold text-emerald-600">
                                        {{ formatCurrency(product.sale_price) }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Paginación Móvil -->
                    <div class="flex justify-center mt-6" v-if="products.total > 0">
                        <n-pagination
                            simple
                            :page="products.current_page"
                            :page-count="products.last_page"
                            :on-update:page="handlePageChange"
                        />
                    </div>
                </div>

            </div>
        </div>

        <!-- Modal Imagen -->
        <n-modal v-model:show="showImageModal">
            <n-card
                style="width: 90%; max-width: 500px; padding: 0; overflow: hidden; border-radius: 16px;"
                :bordered="false"
                role="dialog"
                aria-modal="true"
                class="bg-transparent shadow-none"
            >
                <img :src="selectedImage" class="w-full h-auto object-contain block rounded-lg" />
            </n-card>
        </n-modal>

        <!-- Modal Archivos Vinculados -->
        <n-modal v-model:show="showFilesModal">
            <n-card
                style="width: 92%; max-width: 620px;"
                :title="`Archivos · ${filesModalProduct?.name || ''}`"
                :bordered="false"
                size="huge"
                role="dialog"
                aria-modal="true"
                closable
                @close="showFilesModal = false"
            >
                <div v-if="filesModalProduct?.attachments?.length" class="max-h-[60vh] overflow-y-auto pr-1 space-y-2">
                    <div
                        v-for="file in filesModalProduct.attachments"
                        :key="file.id"
                        class="flex items-center gap-3 rounded-xl border border-gray-100 bg-gray-50/60 p-3"
                    >
                        <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-lg bg-white text-blue-500 shadow-sm">
                            <n-icon :size="20">
                                <component :is="getFileIcon(file.mime_type)" />
                            </n-icon>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-gray-700" :title="file.name">{{ file.name }}</p>
                            <p class="text-xs text-gray-400">{{ file.size }}</p>
                        </div>
                        <div class="flex items-center gap-1.5 flex-shrink-0">
                            <n-button size="small" secondary type="primary" @click="openFileInNewTab(file.url)">
                                <template #icon><n-icon :size="15"><OpenOutline /></n-icon></template>
                                Abrir
                            </n-button>
                            <n-button size="small" secondary type="info" @click="downloadFile(file)">
                                <template #icon><n-icon :size="15"><CloudDownloadOutline /></n-icon></template>
                                Descargar
                            </n-button>
                        </div>
                    </div>
                </div>
                <n-empty v-else description="Este producto no tiene archivos vinculados" />
            </n-card>
        </n-modal>

        <ProductSubcategoryModal
            v-model:show="showSubcategoryModal"
            :product="subcategoryModalProduct"
            :categories="props.categories"
        />

        <OrganizeProductsModal
            v-model:show="showOrganizeModal"
            :categories="props.categories"
            @updated="handleOrganizeUpdated"
        />
    </AppLayout>
</template>

<style scoped>
:deep(.n-data-table .n-data-table-th) {
    background-color: transparent;
    font-weight: 600;
    color: #6b7280;
    border-bottom: 1px solid #f3f4f6;
    text-transform: uppercase;
    font-size: 0.75rem;
    letter-spacing: 0.05em;
}
:deep(.n-data-table .n-data-table-td) {
    background-color: transparent;
    border-bottom: 1px solid #f9fafb;
    padding-top: 12px;
    padding-bottom: 12px;
}
:deep(.n-data-table:hover .n-data-table-td) {
    background-color: rgba(249, 250, 251, 0.5);
}
</style>