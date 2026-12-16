<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import {
    NDescriptions, NDescriptionsItem, NIcon, NAvatar,
    NInput, NButton, createDiscreteApi
} from 'naive-ui';
import {
    CalendarOutline, CheckmarkCircleOutline, FlashOutline,
    PricetagOutline, HardwareChipOutline, SaveOutline, BarcodeOutline
} from '@vicons/ionicons5';

const props = defineProps({
    order: Object
});

const { notification } = createDiscreteApi(['notification']);

const formatDate = (dateString) => {
    if (!dateString) return 'Sin definir';
    const date = new Date(dateString);
    return date.toLocaleDateString('es-MX', { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' });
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

const hasDirtySerials = computed(() =>
    localSerials.value.some((serial, i) => serial.trim() !== (originalSerials.value[i] ?? '').trim())
);

const saveSerials = async () => {
    if (!hasDirtySerials.value || isSavingSerials.value) return;

    isSavingSerials.value = true;
    try {
        const payload = Array.from({ length: units.value }, (_, i) => (localSerials.value[i] || '').trim());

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
</script>

<template>
    <!-- Agregamos w-full y overflow-x-auto al contenedor principal -->
    <div class="p-2 md:p-4 w-full overflow-x-auto">
        <!-- Forzamos un ancho mínimo para móviles, permitiendo el scroll horizontal -->
        <div class="min-w-[800px] xl:min-w-full">
            <n-descriptions label-placement="top" bordered column="3">
                <n-descriptions-item label="Fecha de Inicio Real">
                    <div class="flex items-center gap-2">
                        <n-icon class="text-gray-400">
                            <CalendarOutline />
                        </n-icon>
                        {{ formatDate(order.start_date) }}
                    </div>
                </n-descriptions-item>
                <n-descriptions-item label="Fecha de Finalización">
                    <div class="flex items-center gap-2"
                        :class="order.completion_date ? 'text-green-600 font-medium' : 'text-gray-400'">
                        <n-icon>
                            <CheckmarkCircleOutline />
                        </n-icon>
                        {{ order.completion_date ? formatDate(order.completion_date) : 'En progreso' }}
                    </div>
                </n-descriptions-item>
                <n-descriptions-item label="Representante de Ventas">
                    <div v-if="order.sales_rep" class="flex items-center gap-3">
                        <n-avatar size="small" round :src="order.sales_rep.profile_photo_url"
                            :fallback-src="'https://ui-avatars.com/api/?name=' + order.sales_rep.name" />
                        <span>{{ order.sales_rep.name }}</span>
                    </div>
                    <span v-else class="text-gray-400 italic">No asignado</span>
                </n-descriptions-item>

                <n-descriptions-item label="Número de Servicio / N° Medidor">
                    <div v-if="order.service_number"
                        class="flex items-center gap-2 font-mono text-indigo-700 bg-indigo-50 px-2 py-1 rounded w-fit">
                        <n-icon>
                            <FlashOutline />
                        </n-icon> {{ order.service_number }} / {{ order.meter_number }}
                    </div>
                    <span v-else class="text-gray-400 italic">No especificado</span>
                </n-descriptions-item>

                <n-descriptions-item label="Tipo de Tarifa">
                    <div v-if="order.rate_type" class="flex items-center gap-2">
                        <n-icon class="text-gray-500">
                            <PricetagOutline />
                        </n-icon> {{ order.rate_type }}
                    </div>
                    <span v-else class="text-gray-400 italic">N/A</span>
                </n-descriptions-item>

                <n-descriptions-item label="Tipo de Sistema">
                    <div v-if="order.system_type" class="flex items-center gap-2">
                        <n-icon class="text-gray-500">
                            <HardwareChipOutline />
                        </n-icon> {{ order.system_type }}
                    </div>
                    <span v-else class="text-gray-400 italic">N/A</span>
                </n-descriptions-item>

                <n-descriptions-item label="Notas">
                    {{ order.notes || 'Sin notas registradas.' }}
                </n-descriptions-item>
            </n-descriptions>

            <!-- SECCIÓN DE ESPECIFICACIONES ELÉCTRICAS -->
            <h4 class="font-bold text-gray-700 mt-8 mb-4 border-b pb-2 flex items-center gap-2">
                <n-icon class="text-amber-500">
                    <FlashOutline />
                </n-icon> Especificaciones Eléctricas
            </h4>

            <n-descriptions label-placement="top" bordered column="4">
                <n-descriptions-item label="Voltaje">
                    <span v-if="order.voltage" class="font-medium text-gray-800">{{ order.voltage }}</span>
                    <span v-else class="text-gray-400 italic">-</span>
                </n-descriptions-item>

                <n-descriptions-item label="Número de Hilos">
                    <span v-if="order.number_of_wires" class="font-medium text-gray-800">{{ order.number_of_wires
                        }}</span>
                    <span v-else class="text-gray-400 italic">-</span>
                </n-descriptions-item>

                <n-descriptions-item label="Capacidad Unitaria">
                    <span v-if="order.unit_capacity" class="font-medium text-gray-800">{{ order.unit_capacity }}
                        W</span>
                    <span v-else class="text-gray-400 italic">-</span>
                </n-descriptions-item>

                <n-descriptions-item label="Microinversores">
                    <span v-if="order.number_of_units" class="font-medium text-gray-800">{{ order.number_of_units }}
                        pzs</span>
                    <span v-else class="text-gray-400 italic">-</span>
                </n-descriptions-item>

                <n-descriptions-item label="Paneles solares">
                    <span v-if="order.panel_count" class="font-medium text-gray-800">{{ order.panel_count }}
                        pzs</span>
                    <span v-else class="text-gray-400 italic">-</span>
                </n-descriptions-item>

                <!-- NÚMEROS DE SERIE POR UNIDAD (SIEMPRE EDITABLES) -->
                <n-descriptions-item label="Números de Serie por Unidad" :span="4">
                    <div v-if="units" class="space-y-3">
                        <div class="flex items-center gap-2 text-xs text-gray-500">
                            <n-icon class="text-indigo-500">
                                <BarcodeOutline />
                            </n-icon>
                            Captura el número de serie de cada panel. Se guarda automáticamente y se usa en el
                            diagrama unifilar.
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                            <div v-for="index in units" :key="index" class="flex items-center gap-2">
                                <span class="shrink-0 w-14 text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-100 rounded px-1.5 py-1 text-center font-mono">
                                    PV-{{ index }}
                                </span>
                                <n-input
                                    v-model:value="localSerials[index - 1]"
                                    size="small"
                                    placeholder="Número de serie"
                                    @blur="saveSerials"
                                    @keyup.enter="saveSerials"
                                />
                            </div>
                        </div>
                        <div class="flex justify-end min-h-[32px]">
                            <n-button
                                v-if="hasDirtySerials"
                                size="small"
                                type="primary"
                                @click="saveSerials"
                                :loading="isSavingSerials"
                            >
                                <template #icon><n-icon><SaveOutline /></n-icon></template>
                                Guardar series
                            </n-button>
                        </div>
                    </div>
                    <span v-else class="text-gray-400 italic text-sm">
                        Define la cantidad de unidades instaladas para capturar los números de serie de cada panel.
                    </span>
                </n-descriptions-item>

                <n-descriptions-item label="Capacidad Total (Generación)" :span="4">
                    <div class="bg-indigo-50 border border-indigo-100 rounded-lg p-3 inline-flex items-center gap-3">
                        <div class="bg-indigo-600 text-white rounded-full p-1.5 flex items-center justify-center">
                            <n-icon>
                                <FlashOutline />
                            </n-icon>
                        </div>
                        <div>
                            <div class="text-xs text-indigo-800 uppercase font-bold tracking-wider">Potencia Total</div>
                            <div class="text-2xl font-black text-indigo-700">
                                {{ order.total_capacity ? order.total_capacity : '0.00' }} <span
                                    class="text-sm font-medium">KW</span>
                            </div>
                        </div>
                    </div>
                </n-descriptions-item>
            </n-descriptions>
        </div>
    </div>
</template>