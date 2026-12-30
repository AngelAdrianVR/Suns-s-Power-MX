<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import {
    NIcon, NInput, NInputNumber, NButton, createDiscreteApi
} from 'naive-ui';
import {
    CalendarOutline, CheckmarkCircleOutline, FlashOutline,
    PricetagOutline, HardwareChipOutline, BarcodeOutline,
    DocumentTextOutline, ReaderOutline, CopyOutline, CreateOutline, AddOutline
} from '@vicons/ionicons5';
import { usePermissions } from '@/Composables/usePermissions';
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';

const props = defineProps({
    order: Object
});

const { hasPermission } = usePermissions();
const { notification } = createDiscreteApi(['notification']);

const formatDate = (dateString) => {
    if (!dateString) return 'Sin definir';
    const date = new Date(dateString);
    const day = date.toLocaleDateString('es-MX', { year: 'numeric', month: 'long', day: 'numeric' });
    const time = date.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
    return `${day} a las ${time}`;
};

const formatNumber = (value, decimals = 2) => {
    if (value === null || value === undefined || value === '') return null;
    return new Intl.NumberFormat('es-MX', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }).format(Number(value));
};

// --- DATOS GENERALES Y ELÉCTRICOS ---
const salesRepInitials = computed(() => {
    const parts = (props.order.sales_rep?.name || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '?';
    return (parts[0][0] + (parts[1]?.[0] || '')).toUpperCase();
});

const formattedVoltage = computed(() => {
    const voltage = props.order.voltage;
    if (!voltage) return '—';
    return /^\d+\s*V$/i.test(voltage) ? voltage.replace(/(\d+)\s*V/i, '$1 V') : voltage;
});

const formattedUnitCapacity = computed(() => {
    const formatted = formatNumber(props.order.unit_capacity);
    return formatted ? `${formatted} W` : '—';
});

const formattedTotalCapacity = computed(() => formatNumber(props.order.total_capacity) || '0.00');

const equipmentSummary = computed(() => {
    const inverters = Number(props.order.number_of_units || 0);
    const panels = Number(props.order.panel_count || 0);
    if (!inverters && !panels) return '—';
    const inverterLabel = inverters === 1 ? 'microinversor' : 'microinversores';
    const panelLabel = panels === 1 ? 'panel solar' : 'paneles solares';
    return `${inverters} ${inverterLabel} • ${panels} ${panelLabel}`;
});

const copyServiceNumber = async () => {
    const meter = props.order.meter_number ? ` / ${props.order.meter_number}` : '';
    const text = `${props.order.service_number || ''}${meter}`;
    try {
        await navigator.clipboard.writeText(text);
        notification.success({ title: 'Copiado', content: 'Número de servicio copiado al portapapeles.', duration: 2500 });
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudo copiar el número de servicio.', duration: 3000 });
    }
};

// --- EDICIÓN RÁPIDA DE EQUIPOS INSTALADOS ---
const canEditEquipment = computed(() =>
    hasPermission('service_orders.create') || hasPermission('service_orders.edit')
);

const isEditingEquipment = ref(false);
const isSavingEquipment = ref(false);
const equipmentForm = ref({ number_of_units: 0, panel_count: 0 });

const startEditEquipment = () => {
    equipmentForm.value = {
        number_of_units: Number(props.order.number_of_units || 0),
        panel_count: Number(props.order.panel_count || 0)
    };
    isEditingEquipment.value = true;
};

const cancelEditEquipment = () => {
    isEditingEquipment.value = false;
};

const saveEquipment = async () => {
    if (isSavingEquipment.value) return;

    isSavingEquipment.value = true;
    try {
        await axios.patch(route('api.service-orders.update-equipment', props.order.id), {
            number_of_units: Number(equipmentForm.value.number_of_units || 0),
            panel_count: Number(equipmentForm.value.panel_count || 0)
        });

        isEditingEquipment.value = false;

        notification.success({
            title: 'Equipos actualizados',
            content: 'Las cantidades se guardaron correctamente.',
            duration: 3000
        });

        router.reload({ only: ['order'] });
    } catch (error) {
        notification.error({
            title: 'Error',
            content: error?.response?.data?.message || 'No se pudieron actualizar las cantidades.',
            duration: 3500
        });
    } finally {
        isSavingEquipment.value = false;
    }
};

// --- NÚMEROS DE SERIE DE PANELES (siempre editables) ---
const units = computed(() => Number(props.order.number_of_units) || 0);

const localSerials = ref([]);
const originalSerials = ref([]);
const isSavingSerials = ref(false);

const syncSerials = () => {
    const stored = Array.isArray(props.order.panel_serials) ? props.order.panel_serials : [];
    localSerials.value = Array.from({ length: units.value }, (_, i) => stored[i] ?? '');
    originalSerials.value = [...localSerials.value];
};

watch(units, syncSerials, { immediate: true });

const registeredSerialsCount = computed(() =>
    localSerials.value.filter((serial) => String(serial || '').trim() !== '').length
);

const hasDirtySerials = computed(() =>
    localSerials.value.some((serial, i) => String(serial || '').trim() !== String(originalSerials.value[i] ?? '').trim())
);

const saveSerials = async () => {
    if (!hasDirtySerials.value || isSavingSerials.value) return;

    isSavingSerials.value = true;
    try {
        const payload = Array.from({ length: units.value }, (_, i) => String(localSerials.value[i] || '').trim());

        await axios.patch(route('api.service-orders.update-panel-serials', props.order.id), {
            panel_serials: payload
        });

        originalSerials.value = [...payload];
        localSerials.value = [...payload];

        notification.success({
            title: 'Números de serie guardados',
            content: 'Los datos quedaron registrados y listos para el diagrama unifilar.',
            duration: 3000
        });
    } catch (error) {
        notification.error({
            title: 'Error',
            content: 'No se pudieron guardar los números de serie.',
            duration: 3000
        });
    } finally {
        isSavingSerials.value = false;
    }
};

// --- NOTAS OPERATIVAS ---
const isEditingNotes = ref(false);
const notesDraft = ref('');
const isSavingNotes = ref(false);

const startEditNotes = () => {
    notesDraft.value = props.order.notes || '';
    isEditingNotes.value = true;
};

const cancelEditNotes = () => {
    isEditingNotes.value = false;
    notesDraft.value = '';
};

const saveNotes = async () => {
    if (isSavingNotes.value) return;

    isSavingNotes.value = true;
    try {
        const notes = notesDraft.value.trim();

        await axios.patch(route('api.service-orders.update-notes', props.order.id), {
            notes: notes || null
        });

        isEditingNotes.value = false;

        notification.success({
            title: 'Notas guardadas',
            content: 'Las notas operativas se actualizaron correctamente.',
            duration: 3000
        });

        router.reload({ only: ['order'] });
    } catch (error) {
        notification.error({
            title: 'Error',
            content: error?.response?.data?.message || 'No se pudieron guardar las notas operativas.',
            duration: 3500
        });
    } finally {
        isSavingNotes.value = false;
    }
};
</script>

<template>
    <div class="p-1 sm:p-2 md:p-4 w-full space-y-4 sm:space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Información General y Seguimiento -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden lg:col-span-2">
                <div class="flex items-center gap-2 px-5 py-4 border-b border-gray-100">
                    <n-icon size="20" class="text-indigo-600"><DocumentTextOutline /></n-icon>
                    <h4 class="font-bold text-gray-900">Información General y Seguimiento</h4>
                </div>

                <div class="p-5 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-x-8 gap-y-6">
                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-2">N° Servicio / Medidor</div>
                        <div v-if="order.service_number" class="flex items-center gap-1.5">
                            <span class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-50 border border-indigo-100 px-3 py-1.5 text-sm font-semibold text-indigo-700 font-mono">
                                <n-icon size="15"><FlashOutline /></n-icon>
                                {{ order.service_number }}<template v-if="order.meter_number"> / {{ order.meter_number }}</template>
                            </span>
                            <n-button size="tiny" quaternary circle @click="copyServiceNumber" title="Copiar número de servicio">
                                <template #icon><n-icon :size="16"><CopyOutline /></n-icon></template>
                            </n-button>
                        </div>
                        <span v-else class="text-sm text-gray-400 italic">No especificado</span>
                    </div>

                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-2">Tipo de Tarifa</div>
                        <div v-if="order.rate_type" class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                            <n-icon size="17" class="text-gray-500"><PricetagOutline /></n-icon>
                            {{ order.rate_type }}
                        </div>
                        <span v-else class="text-sm text-gray-400 italic">N/A</span>
                    </div>

                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-2">Tipo de Sistema</div>
                        <div v-if="order.system_type" class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                            <n-icon size="17" class="text-gray-500"><HardwareChipOutline /></n-icon>
                            {{ order.system_type }}
                        </div>
                        <span v-else class="text-sm text-gray-400 italic">N/A</span>
                    </div>

                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-2">Fecha de Inicio Real</div>
                        <div class="flex items-start gap-2 text-sm font-semibold text-gray-800">
                            <n-icon size="17" class="text-gray-500 mt-0.5 shrink-0"><CalendarOutline /></n-icon>
                            <span class="leading-snug">{{ formatDate(order.start_date) }}</span>
                        </div>
                    </div>

                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-2">Fecha de Finalización</div>
                        <div v-if="order.completion_date" class="flex items-start gap-2 text-sm font-semibold text-emerald-600">
                            <n-icon size="17" class="mt-0.5 shrink-0"><CheckmarkCircleOutline /></n-icon>
                            <span class="leading-snug">{{ formatDate(order.completion_date) }}</span>
                        </div>
                        <span v-else class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 border border-amber-100 px-3 py-1 text-xs font-medium text-amber-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                            En progreso
                        </span>
                    </div>

                    <div>
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-2">Representante de Ventas</div>
                        <div v-if="order.sales_rep" class="flex items-center gap-2.5">
                            <span class="h-8 w-8 rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold flex items-center justify-center shrink-0">
                                {{ salesRepInitials }}
                            </span>
                            <span class="text-sm font-semibold text-gray-800 leading-snug">{{ order.sales_rep.name }}</span>
                        </div>
                        <span v-else class="text-sm text-gray-400 italic">No asignado</span>
                    </div>
                </div>
            </div>

            <!-- Notas Operativas -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden flex flex-col">
                <div class="flex items-center gap-2 px-5 py-4 border-b border-gray-100">
                    <n-icon size="20" class="text-indigo-600"><ReaderOutline /></n-icon>
                    <h4 class="font-bold text-gray-900">Notas Operativas</h4>
                    <PermissionTooltip permission="service_orders.edit" placement="top" :size="12" />
                </div>

                <div class="p-5 flex-1 flex flex-col">
                    <template v-if="isEditingNotes">
                        <n-input
                            v-model:value="notesDraft"
                            type="textarea"
                            placeholder="Escribe las notas operativas de la orden..."
                            :autosize="{ minRows: 5, maxRows: 10 }"
                        />
                        <div class="flex justify-end gap-2 mt-4">
                            <n-button size="small" @click="cancelEditNotes">Cancelar</n-button>
                            <n-button size="small" type="primary" :loading="isSavingNotes" @click="saveNotes">
                                Guardar nota
                            </n-button>
                        </div>
                    </template>

                    <template v-else-if="order.notes">
                        <div class="rounded-xl border border-gray-200 bg-gray-50/50 p-4 text-sm text-gray-700 whitespace-pre-line leading-relaxed flex-1">
                            {{ order.notes }}
                        </div>
                        <div v-if="hasPermission('service_orders.edit')" class="mt-3 flex justify-end">
                            <n-button size="small" quaternary type="primary" @click="startEditNotes">
                                <template #icon><n-icon><CreateOutline /></n-icon></template>
                                Editar nota
                            </n-button>
                        </div>
                    </template>

                    <div v-else class="flex-1 min-h-[150px] rounded-xl border border-dashed border-gray-200 bg-gray-50/40 p-6 flex flex-col items-center justify-center text-center">
                        <p class="text-sm text-gray-500">Sin notas registradas.</p>
                        <n-button
                            v-if="hasPermission('service_orders.edit')"
                            size="small"
                            text
                            type="primary"
                            class="mt-2"
                            @click="startEditNotes"
                        >
                            <template #icon><n-icon size="16"><AddOutline /></n-icon></template>
                            Agregar nota
                        </n-button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Especificaciones Eléctricas -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
            <div class="flex flex-wrap items-center justify-between gap-4 mb-5">
                <div class="flex items-center gap-2">
                    <n-icon size="20" class="text-amber-500"><FlashOutline /></n-icon>
                    <h4 class="font-bold text-gray-900">Especificaciones Eléctricas</h4>
                </div>

                <div class="flex items-center gap-3 rounded-xl bg-indigo-50 border border-indigo-100 px-4 py-2.5">
                    <div class="h-9 w-9 rounded-full bg-indigo-600 text-white flex items-center justify-center shrink-0">
                        <n-icon size="18"><FlashOutline /></n-icon>
                    </div>
                    <div class="leading-tight">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-indigo-700">Potencia Total</div>
                        <div class="text-xl font-bold text-indigo-700">
                            {{ formattedTotalCapacity }} <span class="text-sm font-semibold text-indigo-500">kW</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="rounded-xl border border-gray-200 bg-gray-50/60 px-4 py-3">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-1">Voltaje</div>
                    <div class="text-sm font-bold text-gray-800">{{ formattedVoltage }}</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-gray-50/60 px-4 py-3">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-1">Número de Hilos</div>
                    <div class="text-sm font-bold text-gray-800">{{ order.number_of_wires || '—' }}</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-gray-50/60 px-4 py-3">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-1">Capacidad Unitaria</div>
                    <div class="text-sm font-bold text-gray-800">{{ formattedUnitCapacity }}</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-gray-50/60 px-4 py-3">
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Equipos Instalados</div>
                        <n-button
                            v-if="canEditEquipment && !isEditingEquipment"
                            size="tiny"
                            quaternary
                            circle
                            title="Editar cantidades"
                            @click="startEditEquipment"
                        >
                            <template #icon><n-icon :size="14"><CreateOutline /></n-icon></template>
                        </n-button>
                        <PermissionTooltip permission="service_orders.edit" placement="top" :size="11" />
                    </div>

                    <template v-if="!isEditingEquipment">
                        <div class="text-sm font-bold text-gray-800">{{ equipmentSummary }}</div>
                    </template>

                    <div v-else class="space-y-2 pt-1">
                        <div>
                            <label class="block text-[10px] text-gray-500 mb-1">Microinversores</label>
                            <n-input-number
                                v-model:value="equipmentForm.number_of_units"
                                size="small"
                                :min="0"
                                :precision="0"
                                :show-button="false"
                                class="w-full"
                            />
                        </div>
                        <div>
                            <label class="block text-[10px] text-gray-500 mb-1">Paneles solares</label>
                            <n-input-number
                                v-model:value="equipmentForm.panel_count"
                                size="small"
                                :min="0"
                                :precision="0"
                                :show-button="false"
                                class="w-full"
                            />
                        </div>
                        <div class="flex justify-end gap-1.5">
                            <n-button size="tiny" @click="cancelEditEquipment">Cancelar</n-button>
                            <n-button size="tiny" type="primary" :loading="isSavingEquipment" @click="saveEquipment">
                                Guardar
                            </n-button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Números de Serie por Unidad -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
            <div class="flex flex-wrap items-start justify-between gap-4 mb-5">
                <div class="flex items-start gap-2">
                    <n-icon size="20" class="text-indigo-600 mt-0.5"><BarcodeOutline /></n-icon>
                    <div>
                        <h4 class="font-bold text-gray-900">Números de Serie por Unidad</h4>
                        <p class="text-xs text-gray-500 mt-0.5">Captura el número de serie de cada panel para el diagrama unifilar</p>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-600">
                        <n-icon size="16"><CheckmarkCircleOutline /></n-icon>
                        {{ isSavingSerials ? 'Guardando...' : 'Guardado automático' }}
                    </span>
                    <span class="rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-600">
                        {{ registeredSerialsCount }} / {{ units }} Registrados
                    </span>
                </div>
            </div>

            <div v-if="units" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <div
                    v-for="index in units"
                    :key="index"
                    class="rounded-xl border border-gray-200 bg-gray-50/50 p-4"
                >
                    <span class="inline-flex items-center rounded-full bg-indigo-50 border border-indigo-100 px-2.5 py-1 text-xs font-bold text-indigo-700 mb-3">
                        PV-{{ index }}
                    </span>
                    <n-input
                        v-model:value="localSerials[index - 1]"
                        placeholder="Ingresar número de serie..."
                        @blur="saveSerials"
                        @keyup.enter="saveSerials"
                    >
                        <template #suffix>
                            <n-icon class="text-gray-400"><BarcodeOutline /></n-icon>
                        </template>
                    </n-input>
                </div>
            </div>

            <div v-else class="rounded-xl border border-dashed border-gray-200 bg-gray-50/40 p-6 text-center text-sm text-gray-500">
                Define la cantidad de unidades instaladas para capturar los números de serie de cada panel.
            </div>
        </div>
    </div>
</template>
