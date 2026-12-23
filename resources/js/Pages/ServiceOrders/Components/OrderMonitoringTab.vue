<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import {
    NIcon, NInput, NButton, createDiscreteApi
} from 'naive-ui';
import {
    SaveOutline, KeyOutline, PersonOutline, LockClosedOutline, LinkOutline
} from '@vicons/ionicons5';

const props = defineProps({
    order: Object
});

const { notification } = createDiscreteApi(['notification']);

const emptyMonitoring = () => ({ page_name: '', username: '', password: '', url: '' });

const monitoring = ref([emptyMonitoring()]);
const savedMonitoring = ref([emptyMonitoring()]);
const isSavingMonitoring = ref(false);

const normalizeMonitoringRows = (stored) => {
    const list = Array.isArray(stored) ? stored : [];

    const rows = list
        .filter((item) => item && typeof item === 'object')
        .map((item) => ({
            page_name: item.page_name ?? '',
            username: item.username ?? '',
            password: item.password ?? '',
            url: item.url ?? '',
        }));

    return rows.length ? rows : [emptyMonitoring()];
};

const syncMonitoring = () => {
    const rows = normalizeMonitoringRows(props.order.monitoring_credentials);
    monitoring.value = rows.map((row) => ({ ...row }));
    savedMonitoring.value = rows.map((row) => ({ ...row }));
};

watch(() => props.order.monitoring_credentials, syncMonitoring, { immediate: true, deep: true });

const hasDirtyMonitoring = computed(() => {
    if (monitoring.value.length !== savedMonitoring.value.length) return true;

    return monitoring.value.some((row, index) => {
        const saved = savedMonitoring.value[index] || emptyMonitoring();

        return ['page_name', 'username', 'password', 'url'].some(
            (key) => String(row[key] || '').trim() !== String(saved[key] || '').trim()
        );
    });
});

const monitoringRowsComplete = computed(() =>
    monitoring.value.every((row) =>
        ['page_name', 'username', 'password'].every((key) => String(row[key] || '').trim() !== '')
    )
);

const addMonitoringRow = () => {
    monitoring.value.push(emptyMonitoring());
};

const removeMonitoringRow = (index) => {
    if (monitoring.value.length <= 1) {
        // Con un solo sitio, "Quitar sitio" limpia sus datos para capturar otro.
        monitoring.value.splice(index, 1, emptyMonitoring());
        return;
    }
    monitoring.value.splice(index, 1);
};

const saveMonitoring = async () => {
    if (isSavingMonitoring.value) return;

    if (!monitoringRowsComplete.value) {
        notification.warning({
            title: 'Datos incompletos',
            content: 'El nombre de la página, el usuario y la contraseña son obligatorios en cada sitio.',
            duration: 3500,
        });
        return;
    }

    isSavingMonitoring.value = true;
    try {
        const payload = monitoring.value.map((row) => ({
            page_name: String(row.page_name || '').trim(),
            username: String(row.username || '').trim(),
            password: row.password,
            url: String(row.url || '').trim() || null,
        }));

        const { data } = await axios.patch(
            route('api.service-orders.update-monitoring-credentials', props.order.id),
            { credentials: payload }
        );

        const rows = normalizeMonitoringRows(data?.monitoring_credentials ?? payload);
        monitoring.value = rows.map((row) => ({ ...row }));
        savedMonitoring.value = rows.map((row) => ({ ...row }));

        notification.success({
            title: 'Sitios de monitoreo guardados',
            content: 'Los accesos de monitoreo quedaron registrados para este servicio.',
            duration: 3000,
        });
    } catch (error) {
        notification.error({
            title: 'Error',
            content: error?.response?.data?.message || 'No se pudieron guardar los sitios de monitoreo.',
            duration: 3500,
        });
    } finally {
        isSavingMonitoring.value = false;
    }
};
</script>

<template>
    <div class="p-2 md:p-4 w-full">
        <div class="flex items-start gap-3 mb-4">
            <div class="rounded-xl bg-emerald-50 text-emerald-600 p-2 shrink-0">
                <n-icon size="22"><KeyOutline /></n-icon>
            </div>
            <div>
                <h4 class="font-bold text-gray-800">Sitios de Monitoreo</h4>
                <p class="text-xs text-gray-500 mt-0.5">
                    Captura los accesos que se compartirán con el cliente para consultar la generación en sus
                    plataformas de monitoreo (por ejemplo Growatt). Puedes agregar varios sitios.
                </p>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <div class="space-y-4">
                <div
                    v-for="(row, index) in monitoring"
                    :key="index"
                    class="rounded-lg border border-gray-200 bg-gray-50/50 p-3"
                >
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold text-emerald-700 uppercase tracking-wide">
                            Sitio {{ index + 1 }}
                        </span>
                        <n-button
                            size="tiny"
                            quaternary
                            type="error"
                            @click="removeMonitoringRow(index)"
                        >
                            Quitar sitio
                        </n-button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">
                                Nombre de la página <span class="text-red-500">*</span>
                            </label>
                            <n-input
                                v-model:value="row.page_name"
                                size="small"
                                placeholder="Ej. Growatt"
                            >
                                <template #prefix><n-icon :component="KeyOutline" /></template>
                            </n-input>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">
                                Usuario <span class="text-red-500">*</span>
                            </label>
                            <n-input
                                v-model:value="row.username"
                                size="small"
                                placeholder="Usuario de acceso"
                            >
                                <template #prefix><n-icon :component="PersonOutline" /></template>
                            </n-input>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">
                                Contraseña <span class="text-red-500">*</span>
                            </label>
                            <n-input
                                v-model:value="row.password"
                                size="small"
                                type="password"
                                show-password-on="click"
                                placeholder="Contraseña"
                            >
                                <template #prefix><n-icon :component="LockClosedOutline" /></template>
                            </n-input>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">
                                Link de la página <span class="text-gray-400 font-normal">(opcional)</span>
                            </label>
                            <n-input
                                v-model:value="row.url"
                                size="small"
                                placeholder="https://..."
                            >
                                <template #prefix><n-icon :component="LinkOutline" /></template>
                            </n-input>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-4">
                <div class="flex items-center gap-3 flex-wrap">
                    <n-button size="small" dashed type="primary" @click="addMonitoringRow">
                        + Agregar sitio de monitoreo
                    </n-button>
                    <span class="text-[11px] text-gray-400">
                        Los campos con <span class="text-red-500">*</span> son obligatorios.
                    </span>
                </div>
                <n-button
                    type="primary"
                    size="small"
                    :loading="isSavingMonitoring"
                    :disabled="!hasDirtyMonitoring"
                    @click="saveMonitoring"
                >
                    <template #icon><n-icon><SaveOutline /></n-icon></template>
                    Guardar sitios de monitoreo
                </n-button>
            </div>
        </div>
    </div>
</template>
