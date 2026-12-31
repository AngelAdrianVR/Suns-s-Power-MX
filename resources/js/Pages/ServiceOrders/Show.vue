<script setup>
import { ref, computed, onMounted, h } from 'vue';
import { usePermissions } from '@/Composables/usePermissions'; 
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import axios from 'axios';
import TaskGanttChart from '@/Components/MyComponents/TaskGanttChart.vue'; 
import OrderItemsTab from './Components/OrderItemsTab.vue';
import OrderDetailsTab from './Components/OrderDetailsTab.vue';
import OrderFilesTab from './Components/OrderFilesTab.vue';
import OrderConditioningTab from './Components/OrderConditioningTab.vue';
import OrderMonitoringTab from './Components/OrderMonitoringTab.vue';
import ServiceDocumentationWizard from './Components/ServiceDocumentationWizard.vue';
import PaymentReceptionModal from '@/Components/MyComponents/PaymentReceptionModal.vue';
import ProductThumbButton from '@/Components/MyComponents/ProductThumbButton.vue';
import TaxonomyFilterBar from '@/Components/MyComponents/TaxonomyFilterBar.vue';
import { buildCategoriesFromProducts, productMatchesFilters } from '@/utils/productTaxonomy';

import { 
    NButton, NTag, NCard, NTabs, NTabPane, 
    NIcon, NAvatar, NBadge, createDiscreteApi, NPopselect,
    NModal, NForm, NFormItem, NInputNumber, NInput, NEmpty, NDropdown
} from 'naive-ui';
import { 
    ArrowBackOutline, CreateOutline, TrashOutline, LocationOutline, ChevronDownOutline, 
    CheckmarkCircleOutline, ClipboardOutline, InformationCircleOutline, 
    HomeOutline, SaveOutline, DocumentTextOutline, CopyOutline, EllipsisVerticalOutline,
    PulseOutline, CashOutline
} from '@vicons/ionicons5';
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';

const props = defineProps({
    order: Object,
    diagram_data: Array,
    stats: Object,
    assignable_users: Array,
    available_products: Array,
    product_categories: { type: Array, default: () => [] },
    breakdown: { type: Object, default: null },
    material_history: { type: Array, default: () => [] },
    can_manage_breakdown: { type: Boolean, default: false },
    can_confirm_breakdown: { type: Boolean, default: false },
    requires_breakdown_approval: { type: Boolean, default: false },
    can_view_product_costs: { type: Boolean, default: false },
    can_view_financials: Boolean,
    is_technician: { type: Boolean, default: false },
    is_engineer: { type: Boolean, default: false },
    documentation_steps: Array
});

const { hasPermission } = usePermissions();
const { dialog, notification } = createDiscreteApi(['dialog', 'notification']);

const simplifiedView = computed(() => props.is_technician || props.is_engineer);
// Los técnicos instaladores también pueden ver y elaborar listados de material.
const showItemsTab = computed(() => true);
const showMonitoringTab = computed(() => !simplifiedView.value);

// --- CONDICIONAMIENTO PREVIO (debe ir antes de activeTab) ---
const allConditioningsCompleted = computed(() => {
    if (!props.order.conditionings?.length) return true;
    return props.order.conditionings.every(c => c.status === 'Terminado');
});

const conditioningAttentionType = computed(() => {
    if (!props.order.requires_pre_installation) return 'none';
    return allConditioningsCompleted.value ? 'completed' : 'pending';
});

// --- REGISTRO DE PAGO EN EFECTIVO (RECEPCIÓN CON FIRMA) ---
const showPaymentReceptionModal = ref(false);

// --- LÓGICA DE PESTAÑAS Y URL ---
const activeTab = ref(
    props.order.requires_pre_installation && !allConditioningsCompleted.value
        ? 'conditioning'
        : 'gantt'
);

const isTabVisible = (name) => {
    if (name === 'gantt') return hasPermission('tasks.view_board');
    if (name === 'items') return showItemsTab.value;
    if (name === 'monitoring') return showMonitoringTab.value;
    return true;
};

onMounted(() => {
    const urlParams = new URLSearchParams(window.location.search);
    const tab = urlParams.get('tab');
    if (tab) {
        activeTab.value = tab;
    }

    if (!isTabVisible(activeTab.value)) {
        activeTab.value = isTabVisible('gantt') ? 'gantt' : 'details';
    }
});

const handleTabChange = (name) => {
    if (!isTabVisible(name)) {
        name = isTabVisible('gantt') ? 'gantt' : 'details';
    }

    activeTab.value = name;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', name);
    window.history.replaceState({}, '', url);
};

// Evidencias que pertenecen a la tarea seleccionada (para resaltarlas en la pestaña de evidencias).
const highlightedEvidenceIds = ref([]);
const highlightEvidenceTaskTitle = ref('');

const openEvidencesFromTask = (payload = {}) => {
    highlightedEvidenceIds.value = Array.isArray(payload?.evidenceIds) ? [...payload.evidenceIds] : [];
    highlightEvidenceTaskTitle.value = payload?.taskTitle || '';
    handleTabChange('files');
};

// NUEVO: Función para hacer el salto automático de pestaña y arreglar la carga de imagen en producción
const bounceTab = () => {
    handleTabChange('details'); // Salta rápido a una pestaña vecina
    
    // Regresa a evidencias después de 100 milisegundos (suficiente para que la url actualice y Vue re-renderice sin que apenas se note)
    setTimeout(() => {
        handleTabChange('files');
    }, 100);
};

// --- ESTADO Y UTILIDADES ---
const formatMoneyMX = (amount) => {
    const value = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(amount ?? 0));
    return `$${value} MXN`;
};
const formatDate = (dateString) => {
    if(!dateString) return 'Sin definir';
    const date = new Date(dateString);
    const day = date.toLocaleDateString('es-MX', { year: 'numeric', month: 'long', day: 'numeric' });
    const time = date.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
    return `${day} a las ${time}`;
};

const formattedAddress = computed(() => {
    const o = props.order;
    const parts = [
        o.installation_street ? (o.installation_street + (o.installation_exterior_number ? ` #${o.installation_exterior_number}` : '')) : null,
        o.installation_interior_number ? `Int. ${o.installation_interior_number}` : null,
        o.installation_neighborhood ? `Col. ${o.installation_neighborhood}` : null,
        o.installation_zip_code ? `CP ${o.installation_zip_code}` : null,
        o.installation_municipality,
        o.installation_state
    ];
    const atomized = parts.filter(Boolean).join(', ');
    if (!atomized && o.installation_address) return o.installation_address;
    return atomized || 'Sin dirección registrada';
});

const mapsQuery = computed(() => {
    const o = props.order;
    if (o.installation_lat && o.installation_lng) {
        return `${o.installation_lat},${o.installation_lng}`;
    }
    const addressQuery = [
        o.installation_street, o.installation_exterior_number, o.installation_neighborhood,
        o.installation_municipality, o.installation_state, o.installation_country || 'México'
    ].filter(Boolean).join(', ');

    return addressQuery || o.installation_address || null;
});

const googleMapsUrl = computed(() => {
    if (!mapsQuery.value) return null;
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(mapsQuery.value)}`;
});

const mapsSearchUrl = computed(() => {
    if (!mapsQuery.value) return null;
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(mapsQuery.value)}`;
});

const mapsEmbedUrl = computed(() => {
    if (!mapsQuery.value) return null;
    return `https://www.google.com/maps?q=${encodeURIComponent(mapsQuery.value)}&z=16&output=embed`;
});

const totalTasks = computed(() => props.stats?.total_tasks ?? 0);
const completedTasks = computed(() => props.stats?.completed_tasks ?? 0);

const generalProgress = computed(() => {
    if (totalTasks.value === 0) return 0;
    return Math.round((completedTasks.value / totalTasks.value) * 100);
});

const allTasksCompleted = computed(() => {
    if (totalTasks.value === 0) return true;
    return completedTasks.value === totalTasks.value;
});

const formattedTotal = computed(() => formatMoneyMX(props.order.total_amount ?? 0));

const paymentMethodLabel = computed(() => {
    const map = {
        'Contado': 'Contado', '3 MSI': '3 Meses', '6 MSI': '6 Meses',
        '9 MSI': '9 Meses', '12 MSI': '12 Meses', 'Personalizado': 'Personalizado'
    };
    return map[props.order.payment_method] || props.order.payment_method || 'No definido';
});

const formattedDownPayment = computed(() => {
    if (!props.order.down_payment) return null;
    return formatMoneyMX(props.order.down_payment);
});

const downPaymentPercentage = computed(() => {
    const total = Number(props.order.total_amount || 0);
    const downPayment = Number(props.order.down_payment || 0);
    if (total <= 0 || downPayment <= 0) return null;
    return Math.round((downPayment / total) * 100);
});

const remainingAmount = computed(() => {
    if (!props.order.total_amount || !props.order.down_payment) return null;
    const remaining = Number(props.order.total_amount) - Number(props.order.down_payment);
    if (remaining <= 0) return null;
    return formatMoneyMX(remaining);
});

const formattedPricePerModule = computed(() => {
    if (!props.order.price_per_module) return null;
    return formatMoneyMX(props.order.price_per_module);
});

const canSeeAmounts = computed(() => props.can_view_financials && hasPermission('sales.view_sales_amount'));

const showPaymentBlock = computed(() => {
    if (!hasPermission('sales.view_sales_amount')) return false;
    return canSeeAmounts.value || !!(props.order.payment_method || props.order.down_payment || props.order.price_per_module);
});

const monitoringSiteCount = computed(() => {
    const list = Array.isArray(props.order.monitoring_credentials) ? props.order.monitoring_credentials : [];
    return list.filter((row) =>
        row && typeof row === 'object' &&
        ['page_name', 'username', 'password', 'url'].some((key) => String(row[key] || '').trim() !== '')
    ).length;
});

// --- INLINE EDIT: PRECIO DE MANTENIMIENTO POR MÓDULO ---
const isEditingPrice = ref(false);
const editingPrice = ref(null);
const isSavingPrice = ref(false);

const startEditPrice = () => {
    editingPrice.value = props.order.price_per_module || null;
    isEditingPrice.value = true;
};

const cancelEditPrice = () => {
    isEditingPrice.value = false;
    editingPrice.value = props.order.price_per_module || null;
};

const savePrice = async () => {
    isSavingPrice.value = true;
    try {
        await axios.patch(
            route('api.service-orders.update-maintenance-price', props.order.id),
            { price_per_module: editingPrice.value }
        );
        isEditingPrice.value = false;
        notification.success({ title: 'Actualizado', content: 'Precio de mantenimiento guardado.', duration: 3000 });
        router.reload({ only: ['order'] });
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudo guardar el precio.', duration: 3000 });
    } finally {
        isSavingPrice.value = false;
    }
};

const refreshOrder = () => {
    router.reload({ only: ['order'] });
};

// --- INLINE EDIT: COORDENADAS (LATITUD / LONGITUD) ---
const isEditingCoords = ref(false);
const isSavingCoords = ref(false);
const coordsForm = ref({ lat: null, lng: null });

const hasCoordinates = computed(() => {
    const lat = props.order.installation_lat;
    const lng = props.order.installation_lng;
    return lat !== null && lat !== undefined && lat !== '' && lng !== null && lng !== undefined && lng !== '';
});

const startEditCoords = () => {
    coordsForm.value = {
        lat: hasCoordinates.value ? Number(props.order.installation_lat) : null,
        lng: hasCoordinates.value ? Number(props.order.installation_lng) : null
    };
    isEditingCoords.value = true;
};

const cancelEditCoords = () => {
    isEditingCoords.value = false;
    coordsForm.value = { lat: null, lng: null };
};

const saveCoords = async () => {
    const hasLat = coordsForm.value.lat !== null && coordsForm.value.lat !== '';
    const hasLng = coordsForm.value.lng !== null && coordsForm.value.lng !== '';

    if (hasLat !== hasLng) {
        notification.warning({
            title: 'Datos incompletos',
            content: 'Ingresa latitud y longitud, o deja ambos campos vacíos para quitar las coordenadas.',
            duration: 5000
        });
        return;
    }

    isSavingCoords.value = true;
    try {
        await axios.patch(
            route('api.service-orders.update-coordinates', props.order.id),
            { installation_lat: hasLat ? coordsForm.value.lat : null, installation_lng: hasLng ? coordsForm.value.lng : null }
        );
        isEditingCoords.value = false;
        notification.success({ title: 'Ubicación actualizada', content: 'Las coordenadas se guardaron correctamente.', duration: 3000 });
        router.reload({ only: ['order'] });
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudieron guardar las coordenadas.', duration: 4000 });
    } finally {
        isSavingCoords.value = false;
    }
};

const copyCoordinates = async () => {
    const text = `${props.order.installation_lat}, ${props.order.installation_lng}`;
    try {
        await navigator.clipboard.writeText(text);
        notification.success({ title: 'Copiado', content: 'Coordenadas copiadas al portapapeles.', duration: 2500 });
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudieron copiar las coordenadas.', duration: 3000 });
    }
};

const moreOptions = computed(() => {
    const options = [];
    if (props.order?.client?.id) {
        options.push({ label: 'Ver cliente', key: 'client' });
    }
    if (mapsSearchUrl.value) {
        options.push({ label: 'Abrir en Google Maps', key: 'maps' });
    }
    if (hasCoordinates.value) {
        options.push({ label: 'Copiar coordenadas', key: 'copy_coords' });
    }
    return options;
});

const handleMoreSelect = (key) => {
    if (key === 'client') {
        router.visit(route('clients.show', { id: props.order.client.id, tab: 'services' }));
    }
    if (key === 'maps') {
        window.open(mapsSearchUrl.value, '_blank');
    }
    if (key === 'copy_coords') {
        copyCoordinates();
    }
};

// --- CONCILIACIÓN DE MATERIAL ---
const hasNoMaterials = computed(() => {
    return !props.order.items || props.order.items.length === 0;
});

const materialsReported = computed(() => {
    if (hasNoMaterials.value) return true; 
    return props.order.items.every(item => item.used_quantity !== null);
});


const showCompletionModal = ref(false);
const completionForm = useForm({
    items: [],
    installation_notes: ''
});
const completionCategoryFilters = ref([]);
const completionSubcategoryFilters = ref([]);
const completionSearch = ref('');

const completionCategories = computed(() => buildCategoriesFromProducts(completionForm.items));

const filteredCompletionItems = computed(() =>
    completionForm.items.filter((item) =>
        productMatchesFilters(item, {
            categoryIds: completionCategoryFilters.value,
            subcategoryIds: completionSubcategoryFilters.value,
            search: completionSearch.value,
        })
    )
);

const completionProductForItem = (item) => ({
    id: item.product_id,
    name: item.name,
    sku: item.sku,
    description: item.description,
    category: item.category_name,
    subcategory: item.subcategory_name,
    image_url: item.image_url,
    attachments: item.attachments || [],
});

const isPulseActive = ref(false);
const reconcileButtonRef = ref(null);
let pulseTimeout = null;

const triggerPulse = () => {
    isPulseActive.value = true;
    if (pulseTimeout) {
        clearTimeout(pulseTimeout);
    }
    pulseTimeout = setTimeout(() => {
        isPulseActive.value = false;
        pulseTimeout = null;
    }, 4000);
};

const highlightReconcileButton = () => {
    triggerPulse();
    const element = reconcileButtonRef.value?.$el ?? reconcileButtonRef.value;
    if (element?.scrollIntoView) {
        element.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
};

const openMaterialReportModal = () => {
    completionForm.items = props.order.items.map(item => {
        const product = item.product || {};
        return {
            id: item.id,
            product_id: product.id ?? null,
            name: product.name || 'Producto eliminado',
            sku: product.sku || 'N/A',
            product_deleted: Boolean(item.product_deleted || product.deleted_at || !item.product),
            description: product.description || '',
            image_url: product.image_url || '',
            attachments: product.attachments || [],
            category_id: product.category_id ?? null,
            subcategory_id: product.subcategory_id ?? null,
            category_name: product.category?.name ?? 'Sin categoría',
            subcategory_name: product.subcategory?.name ?? null,
            category: product.category?.name ?? 'Sin categoría',
            assigned_qty: item.quantity,
            used_quantity: item.used_quantity !== null ? item.used_quantity : item.quantity,
            sale_price: product.sale_price,
            purchase_price: product.purchase_price,
        };
    });
    completionCategoryFilters.value = [];
    completionSubcategoryFilters.value = [];
    completionSearch.value = '';
    completionForm.installation_notes = '';
    showCompletionModal.value = true;
    isPulseActive.value = false; 
};

const submitInstallationReport = () => {
    completionForm.post(route('service-orders.confirm-installation', props.order.id), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onSuccess: () => {
            showCompletionModal.value = false;
            notification.success({ title: 'Material Conciliado', content: 'Las cantidades se han guardado correctamente.', duration: 5000 });
        }
    });
};

// --- ESTATUS DE ORDEN ---
const orderStatusOptions = [
    { label: 'Cotización', value: 'Cotización' }, { label: 'Aceptado', value: 'Aceptado' },
    { label: 'En Proceso', value: 'En Proceso' }, { label: 'Completado', value: 'Completado' }, 
    { label: 'Facturado', value: 'Facturado' }, { label: 'Cancelado', value: 'Cancelado' }
];

const getStatusType = (status) => {
    const map = { 'Cotización': 'default', 'Aceptado': 'info', 'En Proceso': 'warning', 'Completado': 'success', 'Facturado': 'success', 'Cancelado': 'error' };
    return map[status] || 'default';
};

const handleStatusUpdate = (newStatus) => {
    if (!hasPermission('service_orders.change_status')) return;

    if (newStatus === 'Completado') {
        if (!allTasksCompleted.value) {
            notification.error({ 
                title: 'Tareas Pendientes', 
                content: 'Debes marcar todas las tareas como "Completado" en el cronograma antes de finalizar la orden.', 
                duration: 6000 
            });
            return;
        }

        if (!materialsReported.value) {
            notification.warning({ 
                title: 'Acción Requerida', 
                content: 'Debes conciliar el material utilizado antes de marcar la orden como Completada.', 
                duration: 5000 
            });
            triggerPulse(); 
            return;
        }
    }

    router.patch(route('service-orders.update-status', props.order.id), { status: newStatus }, {
        preserveScroll: true,
        onSuccess: () => notification.success({ title: 'Estatus Actualizado', content: `Orden cambió a ${newStatus}`, duration: 3000 })
    });
};

const confirmDelete = () => {
    dialog.warning({
        title: 'Eliminar Orden de Servicio',
        content: () => h('div', [
            h('p', { class: 'mb-2' }, `¿Estás seguro de eliminar la orden #${props.order.id}? Esta acción es irreversible y borrará por completo:`),
            h('ul', { class: 'list-disc pl-5 text-red-600 font-medium text-sm space-y-1' }, [
                h('li', 'Tareas y cronograma asignado.'),
                h('li', 'Todas las evidencias, fotografías y notas.'),
                h('li', 'Pagos y registros financieros asociados.'),
                h('li', 'Contratos y documentos generados.'),
                h('li', 'Tickets de soporte relacionados.'),
                h('li', 'Materiales asignados (el stock volverá al almacén).')
            ])
        ]),
        positiveText: 'Sí, Eliminar Todo',
        negativeText: 'Cancelar',
        onPositiveClick: () => {
            router.delete(route('service-orders.destroy', props.order.id), {
                onSuccess: () => notification.success({ title: 'Éxito', content: 'Orden y todos sus registros asociados eliminados', duration: 4000 }),
                onError: () => notification.error({ title: 'Error', content: 'No se puede eliminar una orden Completada o Facturada.', duration: 5000 })
            });
        }
    });
};

// --- GENERACIÓN DE DOCUMENTOS DE SERVICIO ---
const showDocWizard = ref(false);

// El menú ofrece el expediente completo (asistente paso a paso) y el diagrama unifilar.
// El diagrama unifilar no depende de los pasos configurados, por eso siempre aparece.
const documentationOptions = computed(() => {
    const options = [];

    options.push({
        label: 'Diagrama Unifilar',
        key: 'unifilar'
    });

    options.push({
        label: 'Solicitud Arco CFE',
        key: 'arco'
    });

    options.push({
        label: 'Carta Poder',
        key: 'carta'
    });

    options.push({
        label: 'Cambio de Nombre',
        key: 'cambio'
    });

    options.push({
        label: 'Anexo 2',
        key: 'anexo2'
    });

    if (props.documentation_steps?.length) {
        options.push({
            label: 'Expediente Completo (guía paso a paso)',
            key: 'full'
        });
    }

    return options;
});

const handleDocumentationSelect = (key) => {
    if (key === 'unifilar') {
        // Se abre en una pestaña nueva, sin AppLayout
        window.open(route('service-orders.diagram-unifilar', props.order.id), '_blank');
        return;
    }

    if (key === 'arco') {
        // Carta editable, se abre en una pestaña nueva, sin AppLayout
        window.open(route('service-orders.solicitud-arco-cfe', props.order.id), '_blank');
        return;
    }

    if (key === 'carta') {
        // Carta poder editable + hojas de INE, se abre en una pestaña nueva, sin AppLayout
        window.open(route('service-orders.carta-poder', props.order.id), '_blank');
        return;
    }

    if (key === 'cambio') {
        // Solicitud de cambio de nombre editable, se abre en una pestaña nueva, sin AppLayout
        window.open(route('service-orders.cambio-de-nombre', props.order.id), '_blank');
        return;
    }

    if (key === 'anexo2') {
        // Anexo 2 (solicitud de interconexión) editable, se abre en una pestaña nueva, sin AppLayout
        window.open(route('service-orders.anexo2', props.order.id), '_blank');
        return;
    }

    showDocWizard.value = true;
};
</script>

<template>
    <AppLayout :title="`Orden de servicio #${order.id}`">
        <template #header>
            <div class="w-full flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                <div class="flex items-start gap-3">
                    <Link :href="route('service-orders.index')" class="mt-0.5">
                        <n-button circle secondary size="small">
                            <template #icon><n-icon><ArrowBackOutline /></n-icon></template>
                        </n-button>
                    </Link>
                    <div>
                        <div class="flex items-center flex-wrap gap-2">
                            <h2 class="font-bold text-xl md:text-2xl text-gray-900 leading-tight">
                                Orden de Servicio <span class="text-blue-600 font-mono">#{{ order.id }}</span>
                            </h2>
                            <n-popselect
                                v-if="hasPermission('service_orders.change_status')"
                                :options="orderStatusOptions"
                                :value="order.status"
                                @update:value="handleStatusUpdate"
                                trigger="click"
                            >
                                <n-tag :type="getStatusType(order.status)" round size="small" class="cursor-pointer hover:opacity-80">
                                    {{ order.status }} <n-icon class="ml-1"><ChevronDownOutline /></n-icon>
                                </n-tag>
                            </n-popselect>
                            <n-tag v-else :type="getStatusType(order.status)" round size="small" :bordered="false">
                                {{ order.status }}
                            </n-tag>
                            <PermissionTooltip permission="service_orders.change_status" placement="right" :size="12" />
                        </div>
                        <p class="text-xs text-gray-500 mt-1">Creado {{ formatDate(order.created_at) }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <n-button
                        v-if="!is_technician"
                        ref="reconcileButtonRef"
                        @click="openMaterialReportModal"
                        :class="{'animate-attention': isPulseActive}"
                    >
                        <template #icon>
                            <n-icon>
                                <InformationCircleOutline v-if="hasNoMaterials" />
                                <CheckmarkCircleOutline v-else-if="materialsReported" />
                                <ClipboardOutline v-else />
                            </n-icon>
                        </template>
                        {{ hasNoMaterials ? 'Sin materiales' : (materialsReported ? 'Material Conciliado' : 'Conciliar Material') }}
                    </n-button>

                    <n-button v-if="!simplifiedView" type="primary" secondary @click="showPaymentReceptionModal = true">
                        <template #icon><n-icon><CashOutline /></n-icon></template>
                        Registrar pago
                    </n-button>

                    <PermissionTooltip permission="service_documentation.generate" placement="bottom" :size="13" />
                    <n-dropdown
                        v-if="hasPermission('service_documentation.generate') && documentationOptions.length"
                        :options="documentationOptions"
                        trigger="click"
                        placement="bottom-end"
                        @select="handleDocumentationSelect"
                    >
                        <n-button type="primary">
                            <template #icon><n-icon><DocumentTextOutline /></n-icon></template>
                            Generar Documentos
                            <n-icon size="12" class="ml-1"><ChevronDownOutline /></n-icon>
                        </n-button>
                    </n-dropdown>

                    <PermissionTooltip permission="service_orders.edit" placement="bottom" :size="13" />
                    <n-button
                        v-if="hasPermission('service_orders.edit')"
                        @click="() => router.visit(route('service-orders.edit', order.id))"
                    >
                        <template #icon><n-icon><CreateOutline /></n-icon></template> Editar
                    </n-button>

                    <PermissionTooltip permission="service_orders.delete" placement="bottom" :size="13" />
                    <n-button
                        v-if="hasPermission('service_orders.delete') && !['Completado', 'Facturado'].includes(order.status)"
                        @click="confirmDelete"
                    >
                        <template #icon><n-icon class="text-red-500"><TrashOutline /></n-icon></template>
                        <span class="text-red-600">Eliminar</span>
                    </n-button>

                    <n-dropdown
                        v-if="moreOptions.length"
                        :options="moreOptions"
                        trigger="click"
                        placement="bottom-end"
                        @select="handleMoreSelect"
                    >
                        <n-button circle>
                            <template #icon><n-icon><EllipsisVerticalOutline /></n-icon></template>
                        </n-button>
                    </n-dropdown>
                </div>
            </div>
        </template>

        <div class="pb-8 min-h-screen">
            <div class="max-w-7xl mx-auto px-0 sm:px-6 lg:px-8 space-y-4 sm:space-y-6">

                <!-- Resumen compacto para Técnico Instalador / Ingeniero Responsable -->
                <div v-if="simplifiedView" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-5 space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Cliente</div>
                            <div class="text-base font-bold text-gray-900 uppercase truncate">{{ order.client?.name || 'Sin cliente' }}</div>
                            <div class="mt-1 flex items-start gap-1.5 text-xs text-gray-600">
                                <n-icon size="15" class="text-rose-500 mt-0.5"><LocationOutline /></n-icon>
                                <span>{{ formattedAddress }}</span>
                            </div>
                        </div>
                        <div class="text-left sm:text-right">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Progreso</div>
                            <div class="text-sm font-bold text-gray-800">{{ generalProgress }}%</div>
                            <div class="text-xs text-gray-500">{{ completedTasks }} de {{ totalTasks }} tareas</div>
                        </div>
                    </div>
                    <div class="h-2 w-full rounded-full bg-gray-100 overflow-hidden">
                        <div
                            class="h-full rounded-full transition-all duration-500"
                            :class="generalProgress === 100 ? 'bg-emerald-500' : 'bg-gray-700'"
                            :style="{ width: generalProgress + '%' }"
                        ></div>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-3 text-xs">
                        <a v-if="mapsSearchUrl" :href="mapsSearchUrl" target="_blank" rel="noopener" class="font-medium text-blue-600 hover:underline">
                            Ver en Google Maps ↗
                        </a>
                        <a v-if="googleMapsUrl" :href="googleMapsUrl" target="_blank" rel="noopener" class="font-medium text-blue-600 hover:underline">
                            Cómo llegar ↗
                        </a>
                    </div>
                </div>

                <!-- Resumen principal + Ubicación -->
                <div v-else class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-6 lg:col-span-2 flex flex-col">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Cliente</div>
                                <div class="text-base font-bold text-gray-900 uppercase truncate">{{ order.client?.name || 'Sin cliente' }}</div>
                            </div>
                            <div>
                                <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Técnico Líder</div>
                                <div v-if="order.technician" class="flex items-center gap-2">
                                    <n-avatar round size="small" :src="order.technician.profile_photo_path" :fallback-src="'https://ui-avatars.com/api/?name='+order.technician.name" />
                                    <span class="text-sm font-medium text-gray-700">{{ order.technician.name }}</span>
                                </div>
                                <div v-else class="text-sm text-amber-500 italic">Sin asignar</div>
                            </div>
                        </div>

                        <div class="mt-6">
                            <div class="flex flex-wrap items-center gap-x-1.5 text-[11px] font-semibold uppercase tracking-wider text-gray-400">
                                <span>Progreso General:</span>
                                <span class="text-gray-600">{{ generalProgress }}%</span>
                                <span>({{ completedTasks }} / {{ totalTasks }} Tareas)</span>
                            </div>
                            <div class="mt-2 h-2.5 w-full rounded-full bg-gray-100 overflow-hidden">
                                <div
                                    class="h-full rounded-full transition-all duration-500"
                                    :class="generalProgress === 100 ? 'bg-emerald-500' : 'bg-gray-700'"
                                    :style="{ width: generalProgress + '%' }"
                                ></div>
                            </div>
                            <div class="mt-2 text-xs text-gray-500">
                                {{ completedTasks }} de {{ totalTasks }} tareas completadas
                            </div>
                        </div>

                        <div v-if="showPaymentBlock" class="mt-6 pt-5 border-t border-gray-100">
                            <div :class="canSeeAmounts ? 'grid grid-cols-2 lg:grid-cols-4 gap-5' : 'flex flex-wrap gap-5'">
                                <div v-if="canSeeAmounts">
                                    <div class="flex items-center gap-1 text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">
                                        Total Proyecto
                                        <PermissionTooltip permission="sales.view_sales_amount" placement="top" :size="12" />
                                    </div>
                                    <div class="text-base font-bold text-gray-900">{{ formattedTotal }}</div>
                                </div>

                                <div v-if="canSeeAmounts && formattedDownPayment">
                                    <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">
                                        Anticipo<span v-if="downPaymentPercentage !== null"> ({{ downPaymentPercentage }}%)</span>
                                    </div>
                                    <div class="text-base font-bold text-emerald-600">{{ formattedDownPayment }}</div>
                                </div>

                                <div v-if="canSeeAmounts && remainingAmount">
                                    <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Saldo Pendiente</div>
                                    <div class="text-base font-bold text-amber-500">{{ remainingAmount }}</div>
                                </div>

                                <div>
                                    <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-1">Plan de Pago</div>
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-base font-bold text-gray-900">{{ paymentMethodLabel }}</span>
                                        <Link
                                            v-if="order?.client?.id"
                                            :href="route('clients.show', { id: order.client.id, tab: 'services' })"
                                            class="text-xs font-medium text-blue-600 hover:underline"
                                        >
                                            Ver detalles ↗
                                        </Link>
                                    </div>
                                    <div v-if="!isEditingPrice" class="mt-1.5 text-[11px] text-gray-500 flex items-center gap-1 flex-wrap">
                                        <span>Precio Mantenimiento: <span class="font-semibold text-gray-700">{{ formattedPricePerModule || '—' }}</span></span>
                                        <n-button size="tiny" text type="primary" @click="startEditPrice">
                                            <template #icon><n-icon :size="12"><CreateOutline /></n-icon></template>
                                        </n-button>
                                    </div>
                                    <div v-else class="mt-1.5 flex items-center gap-1 flex-wrap">
                                        <n-input-number
                                            v-model:value="editingPrice"
                                            :min="0"
                                            :precision="2"
                                            size="small"
                                            placeholder="0.00"
                                            class="w-28"
                                        >
                                            <template #prefix>$</template>
                                        </n-input-number>
                                        <n-button size="tiny" type="primary" @click="savePrice" :loading="isSavingPrice">
                                            <template #icon><n-icon><SaveOutline /></n-icon></template>
                                        </n-button>
                                        <n-button size="tiny" @click="cancelEditPrice">Cancelar</n-button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-6 flex flex-col">
                        <div class="flex items-center gap-2 text-gray-900 font-semibold mb-3">
                            <n-icon size="20" class="text-gray-500"><LocationOutline /></n-icon>
                            <span>Ubicación</span>
                        </div>
                        <p class="text-sm text-gray-700 leading-snug">
                            {{ formattedAddress }}
                        </p>

                        <div class="mt-3">
                            <div class="text-[11px] text-gray-500 mb-1">Coordenadas:</div>

                            <!-- Coordenadas: modo vista -->
                            <div v-if="!isEditingCoords">
                                <div v-if="hasCoordinates" class="flex items-center gap-1 flex-wrap text-sm text-gray-700">
                                    <n-icon size="15" class="text-rose-500"><LocationOutline /></n-icon>
                                    <span class="font-medium tracking-tight">{{ order.installation_lat }}, {{ order.installation_lng }}</span>
                                    <n-button size="tiny" quaternary circle @click="copyCoordinates" title="Copiar coordenadas">
                                        <template #icon><n-icon :size="14"><CopyOutline /></n-icon></template>
                                    </n-button>
                                    <n-button
                                        v-if="hasPermission('service_orders.edit')"
                                        size="tiny" quaternary circle
                                        title="Editar coordenadas"
                                        @click="startEditCoords"
                                    >
                                        <template #icon><n-icon :size="14"><CreateOutline /></n-icon></template>
                                    </n-button>
                                    <PermissionTooltip permission="service_orders.edit" placement="top" :size="11" />
                                </div>
                                <div v-else class="flex items-center gap-2 text-sm text-gray-400 italic">
                                    <span>Sin coordenadas registradas</span>
                                    <n-button
                                        v-if="hasPermission('service_orders.edit')"
                                        size="tiny" secondary type="primary"
                                        @click="startEditCoords"
                                    >
                                        Agregar
                                    </n-button>
                                    <PermissionTooltip permission="service_orders.edit" placement="top" :size="11" />
                                </div>
                            </div>

                            <!-- Coordenadas: modo edición -->
                            <div v-else class="rounded-lg bg-white border border-gray-200 p-2">
                                <div class="flex items-center gap-2">
                                    <n-input-number
                                        v-model:value="coordsForm.lat"
                                        :min="-90" :max="90" :precision="6" :show-button="false"
                                        size="small" placeholder="Latitud" class="w-full"
                                    />
                                    <n-input-number
                                        v-model:value="coordsForm.lng"
                                        :min="-180" :max="180" :precision="6" :show-button="false"
                                        size="small" placeholder="Longitud" class="w-full"
                                    />
                                </div>
                                <div class="flex justify-end gap-2 mt-2">
                                    <n-button size="tiny" @click="cancelEditCoords">Cancelar</n-button>
                                    <n-button size="tiny" type="primary" :loading="isSavingCoords" @click="saveCoords">
                                        <template #icon><n-icon><SaveOutline /></n-icon></template>
                                        Guardar
                                    </n-button>
                                </div>
                                <p class="text-[10px] text-gray-400 leading-tight mt-2">
                                    Copia cada valor desde Google Maps (clic derecho sobre el punto → coordenadas).
                                    Deja ambos campos vacíos para quitarlas.
                                </p>
                            </div>
                        </div>

                        <div class="mt-3 rounded-xl overflow-hidden border border-gray-100 bg-gray-50">
                            <iframe
                                v-if="mapsEmbedUrl"
                                :src="mapsEmbedUrl"
                                class="w-full h-36 border-0 block"
                                loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade"
                                title="Ubicación de la instalación"
                            ></iframe>
                            <div v-else class="h-36 flex flex-col items-center justify-center text-xs text-gray-400 gap-1">
                                <n-icon size="24"><LocationOutline /></n-icon>
                                <span>Sin mapa disponible</span>
                            </div>
                        </div>

                        <div class="mt-auto pt-3 flex items-center justify-between gap-2 text-xs">
                            <a v-if="mapsSearchUrl" :href="mapsSearchUrl" target="_blank" rel="noopener" class="font-medium text-blue-600 hover:underline">
                                Ver en Google Maps ↗
                            </a>
                            <a v-if="googleMapsUrl" :href="googleMapsUrl" target="_blank" rel="noopener" class="font-medium text-blue-600 hover:underline ml-auto">
                                Cómo llegar ↗
                            </a>
                            <span v-if="!mapsSearchUrl && !googleMapsUrl" class="text-gray-400 italic">Sin ubicación precisa</span>
                        </div>
                    </div>
                </div>

                <!-- Acondicionamiento previo (compacto) -->
                <div v-if="order.requires_pre_installation" class="rounded-2xl border border-orange-100 bg-orange-50/40 px-4 py-3 flex flex-wrap items-center gap-x-6 gap-y-2">
                    <div class="flex items-center gap-2 text-orange-800 font-semibold text-sm">
                        <n-icon :component="HomeOutline" /> Acondicionamiento Previo
                    </div>
                    <div class="text-xs text-gray-600">
                        <span class="font-semibold text-gray-500">Coordinado por:</span>
                        <n-tag type="warning" size="small" round :bordered="false" class="ml-1">
                            {{ order.pre_installation_assigned_to || 'Sin asignar' }}
                        </n-tag>
                    </div>
                    <div v-if="order.conditionings?.length" class="text-xs text-gray-600">
                        <span class="font-semibold text-gray-500">Tareas:</span> {{ order.conditionings.length }} registradas
                    </div>
                    <p v-if="order.pre_installation_details" class="text-xs text-gray-500 w-full line-clamp-1">
                        {{ order.pre_installation_details }}
                    </p>
                </div>

                <div class="bg-white rounded-3xl shadow-lg border border-gray-100 overflow-hidden min-h-[500px]">
                    <n-tabs type="line" size="large" animated class="px-3 sm:px-6 pt-2 sm:pt-4" :value="activeTab" @update:value="handleTabChange">
                        
                        <n-tab-pane v-if="hasPermission('tasks.view_board')" name="gantt">
                            <template #tab>
                                <div class="flex items-center gap-1.5">
                                    <span>{{ simplifiedView ? 'Mis Tareas' : 'Cronograma y Tareas' }}</span>
                                    <PermissionTooltip permission="tasks.view_board" placement="top" :size="12" />
                                </div>
                            </template>
                            <div class="py-2 sm:py-4 space-y-4 sm:space-y-6">
                                <TaskGanttChart
                                    :tasks="diagram_data"
                                    :order-id="order.id"
                                    :assignable-users="assignable_users"
                                    :simplified="simplifiedView"
                                    @open-evidences="openEvidencesFromTask"
                                />
                            </div>
                        </n-tab-pane>

                        <!-- NUEVO: Agregamos el listener @upload-success para forzar el rebote -->
                        <n-tab-pane name="files" tab="Evidencias y Documentos">
                            <OrderFilesTab
                                :order="order"
                                :highlight-evidence-ids="highlightedEvidenceIds"
                                :highlight-task-title="highlightEvidenceTaskTitle"
                                @upload-success="bounceTab"
                            />
                        </n-tab-pane>

                        <n-tab-pane v-if="showItemsTab" name="items" tab="Materiales y Productos">
                             <OrderItemsTab 
                                :order="order" 
                                :available_products="available_products" 
                                :product_categories="product_categories"
                                :breakdown="breakdown"
                                :material_history="material_history"
                                :can_manage_breakdown="can_manage_breakdown"
                                :can_confirm_breakdown="can_confirm_breakdown"
                                :requires_breakdown_approval="requires_breakdown_approval"
                                :can_view_product_costs="can_view_product_costs"
                                :can_view_financials="can_view_financials" 
                                @highlight-reconcile="highlightReconcileButton"
                             />
                        </n-tab-pane>

                        <n-tab-pane name="details" tab="Detalles Operativos">
                            <OrderDetailsTab :order="order" />
                        </n-tab-pane>

                        <n-tab-pane v-if="showMonitoringTab" name="monitoring">
                            <template #tab>
                                <div class="flex items-center gap-1.5">
                                    <n-icon size="18"><PulseOutline /></n-icon>
                                    <span>Monitoreo</span>
                                    <n-badge
                                        v-if="monitoringSiteCount > 0"
                                        :value="monitoringSiteCount"
                                        type="success"
                                        :max="99"
                                        class="scale-90"
                                    />
                                </div>
                            </template>
                            <OrderMonitoringTab :order="order" />
                        </n-tab-pane>

                        <n-tab-pane name="conditioning"
                            :tab-props="conditioningAttentionType !== 'none' ? { class: conditioningAttentionType === 'pending' ? 'conditioning-tab-attention' : 'conditioning-tab-completed' } : undefined">
                            <template #tab>
                                <div class="flex items-center gap-1.5">
                                    <n-icon size="18"><HomeOutline /></n-icon>
                                    <span>Acondicionamiento</span>
                                    <n-badge v-if="conditioningAttentionType === 'pending'" dot type="error" />
                                    <n-badge v-if="conditioningAttentionType === 'completed'" dot type="success" />
                                </div>
                            </template>
                            <OrderConditioningTab 
                                :order="order" 
                                :assignable-users="assignable_users"
                                @refresh="refreshOrder"
                            />
                        </n-tab-pane>

                    </n-tabs>
                </div>
            </div>
        </div>

        <n-modal v-model:show="showCompletionModal" :mask-closable="false">
            <n-card style="width: 900px; max-width: 95vw;" title="📝 Conciliar Material Utilizado" :bordered="false" size="huge" closable @close="showCompletionModal = false">                <p class="text-gray-600 mb-4 text-sm">
                    Ingresa la cantidad exacta de material que utilizaste en el sitio. Puedes usar hasta 2 puntos decimales (ej. 2.5 metros).
                </p>

                <div v-if="completionForm.items.length > 0" class="mb-3">
                    <TaxonomyFilterBar
                        v-model:category-ids="completionCategoryFilters"
                        v-model:subcategory-ids="completionSubcategoryFilters"
                        v-model:search="completionSearch"
                        :categories="completionCategories"
                        :total="completionForm.items.length"
                        :matched="filteredCompletionItems.length"
                    />
                </div>

                <div class="max-h-96 overflow-y-auto border border-gray-200 rounded-lg mb-4">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50 sticky top-0 z-10">
                            <tr>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Producto</th>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Categoría</th>
                                <th class="px-4 py-2 text-center text-xs font-medium text-gray-500">Asignado</th>
                                <th class="px-4 py-2 text-center text-xs font-medium text-indigo-600">Usado Realmente</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            <tr v-for="item in filteredCompletionItems" :key="item.id" class="hover:bg-gray-50 transition-colors">
                                <td class="px-4 py-2 text-sm text-gray-800">
                                    <div class="flex items-center gap-2">
                                        <ProductThumbButton
                                            :product="completionProductForItem(item)"
                                            :size="36"
                                        />
                                        <div>
                                            <p class="font-semibold text-gray-800 flex flex-wrap items-center gap-1.5">
                                                <span>{{ item.name }}</span>
                                                <n-tag v-if="item.product_deleted" type="error" size="tiny" :bordered="false" round>
                                                    Producto eliminado
                                                </n-tag>
                                            </p>
                                            <span class="text-[10px] text-gray-400">{{ item.sku }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-2 text-sm text-gray-600">
                                    <div class="flex flex-col items-start gap-0.5">
                                        <n-tag size="small" :bordered="false" type="info">{{ item.category }}</n-tag>
                                        <span v-if="item.subcategory_name" class="text-[10px] text-indigo-500">{{ item.subcategory_name }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-2 text-sm text-center font-semibold text-gray-600">
                                    {{ item.assigned_qty }}
                                </td>
                                <td class="px-4 py-2 text-center">
                                    <n-input-number v-model:value="item.used_quantity" :min="0" :step="1" :precision="2" size="small" class="w-24 mx-auto" />
                                </td>
                            </tr>
                            <tr v-if="!filteredCompletionItems.length">
                                <td colspan="4" class="px-4 py-8">
                                    <n-empty :description="completionForm.items.length ? 'No hay materiales que coincidan con el filtro seleccionado.' : 'No se asignaron materiales a esta orden.'" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <n-form-item label="Notas / Observaciones de Material (Opcional)">
                    <n-input 
                        v-model:value="completionForm.installation_notes" 
                        type="textarea" 
                        placeholder="Ej. Sobraron 2.5 metros de cable y los regresaré a almacén..." 
                    />
                </n-form-item>

                <template #footer>
                    <div class="flex justify-end gap-3">
                        <n-button @click="showCompletionModal = false">Cancelar</n-button>
                        <n-button type="success" @click="submitInstallationReport" :loading="completionForm.processing">
                            <template #icon><n-icon><CheckmarkCircleOutline /></n-icon></template>
                            Confirmar y Guardar Cantidades
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- ASISTENTE DE DOCUMENTACIÓN DE SERVICIO (EXPEDIENTE COMPLETO) -->
        <ServiceDocumentationWizard
            v-model:show="showDocWizard"
            :order="order"
            :steps="documentation_steps || []"
        />

        <!-- REGISTRAR PAGO EN EFECTIVO (RECEPCIÓN CON FIRMA) -->
        <PaymentReceptionModal
            v-model:show="showPaymentReceptionModal"
            :client="order.client"
            :order-id="order.id"
            :modal-title="`Registrar pago · OS #${order.id}`"
        />

    </AppLayout>
</template>

<style scoped>
@keyframes pulse-warning {
    0% {
        box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7);
        background-color: rgba(254, 240, 138, 0.4);
        transform: scale(1);
    }
    50% {
        box-shadow: 0 0 0 7px rgba(245, 158, 11, 0), 0 0 18px 5px rgba(245, 158, 11, 0.55);
        background-color: rgba(253, 224, 71, 0.95);
        transform: scale(1.04);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(245, 158, 11, 0);
        background-color: rgba(254, 240, 138, 0.4);
        transform: scale(1);
    }
}

.animate-attention {
    animation: pulse-warning 0.85s ease-in-out infinite;
    color: #92400e !important; 
    border-color: #f59e0b !important;
    transition: all 0.3s ease;
}

:deep(.conditioning-tab-attention) {
    position: relative;
    background: linear-gradient(135deg, #fef3c7, #fde68a) !important;
    border-radius: 8px 8px 0 0 !important;
    font-weight: 700 !important;
    color: #92400e !important;
    animation: tab-glow 1.5s ease-in-out infinite;
}

@keyframes tab-glow {
    0%, 100% { box-shadow: inset 0 -2px 0 0 #f59e0b; }
    50% { box-shadow: inset 0 -2px 0 0 #f59e0b, 0 0 12px 2px rgba(245, 158, 11, 0.4); }
}

:deep(.conditioning-tab-completed) {
    background: linear-gradient(135deg, #d1fae5, #a7f3d0) !important;
    border-radius: 8px 8px 0 0 !important;
    font-weight: 700 !important;
    color: #065f46 !important;
    box-shadow: inset 0 -2px 0 0 #10b981;
}
</style>