<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import {
    NButton,
    NIcon,
    NInput,
    NInputNumber,
    NSwitch,
    NTag,
    NModal,
    NPopconfirm,
    NEmpty,
    createDiscreteApi,
} from 'naive-ui';
import {
    AddOutline,
    LocationOutline,
    CreateOutline,
    TrashOutline,
    MapOutline,
    SaveOutline,
} from '@vicons/ionicons5';

const props = defineProps({
    locations: { type: Array, default: () => [] },
});

const { notification } = createDiscreteApi(['notification']);

const showModal = ref(false);
const editingId = ref(null);
const locating = ref(false);

const form = useForm({
    name: '',
    address: '',
    latitude: null,
    longitude: null,
    is_active: true,
});

const modalTitle = computed(() => (editingId.value ? 'Editar ubicación' : 'Nueva ubicación'));

const openCreate = () => {
    editingId.value = null;
    form.clearErrors();
    form.name = '';
    form.address = '';
    form.latitude = null;
    form.longitude = null;
    form.is_active = true;
    showModal.value = true;
};

const openEdit = (location) => {
    editingId.value = location.id;
    form.clearErrors();
    form.name = location.name || '';
    form.address = location.address || '';
    form.latitude = location.latitude;
    form.longitude = location.longitude;
    form.is_active = location.is_active !== false;
    showModal.value = true;
};

const useCurrentLocation = () => {
    if (!('geolocation' in navigator)) {
        notification.warning({
            title: 'Sin geolocalización',
            content: 'Este dispositivo no soporta geolocalización.',
            duration: 3000,
        });
        return;
    }

    locating.value = true;

    navigator.geolocation.getCurrentPosition(
        (position) => {
            form.latitude = Number(position.coords.latitude.toFixed(7));
            form.longitude = Number(position.coords.longitude.toFixed(7));
            locating.value = false;
        },
        () => {
            locating.value = false;
            notification.error({
                title: 'Ubicación no disponible',
                content: 'No se pudo obtener la ubicación actual del dispositivo.',
                duration: 4000,
            });
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
};

const submit = () => {
    if (
        form.latitude === null ||
        form.longitude === null ||
        Number.isNaN(Number(form.latitude)) ||
        Number.isNaN(Number(form.longitude))
    ) {
        notification.warning({
            title: 'Coordenadas requeridas',
            content: 'Captura la latitud y longitud de la ubicación.',
            duration: 3000,
        });
        return;
    }

    const wasEditing = Boolean(editingId.value);

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false;
            editingId.value = null;
            form.reset();
            notification.success({
                title: wasEditing ? 'Ubicación actualizada' : 'Ubicación creada',
                content: 'Los cambios se aplicaron correctamente.',
                duration: 3000,
            });
        },
        onError: (errors) => {
            const firstError = Object.values(errors)[0];
            notification.error({
                title: 'No se pudo guardar',
                content: firstError || 'Revisa los datos de la ubicación e intenta nuevamente.',
                duration: 4500,
            });
        },
    };

    if (wasEditing) {
        form.put(route('attendance-locations.update', editingId.value), options);
    } else {
        form.post(route('attendance-locations.store'), options);
    }
};

const destroy = (location) => {
    router.delete(route('attendance-locations.destroy', location.id), {
        preserveScroll: true,
        onSuccess: () => {
            notification.success({
                title: 'Ubicación eliminada',
                content: 'La ubicación ya no estará disponible al registrar asistencias.',
                duration: 3000,
            });
        },
    });
};
</script>

<template>
    <div class="px-5 py-4 border-t border-gray-100 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <p class="text-sm font-semibold text-gray-800">Ubicaciones de asistencias</p>
                <p class="text-xs text-gray-500">
                    Ubicaciones registradas que pueden seleccionarse manualmente al checar la asistencia.
                </p>
            </div>
            <n-button size="small" type="primary" @click="openCreate">
                <template #icon><n-icon :component="AddOutline" /></template>
                Nueva ubicación
            </n-button>
        </div>

        <div class="rounded-xl border border-blue-100 bg-blue-50/50 px-3 py-2.5 text-[11px] text-blue-800 flex items-start gap-2">
            <n-icon :component="LocationOutline" class="mt-0.5 flex-shrink-0" />
            <p>
                Las ubicaciones activas se muestran al momento de checar la asistencia únicamente a los usuarios con el permiso
                <strong>Seleccionar ubicación manual al registrar asistencias</strong>. El resto de los usuarios solo puede usar la
                ubicación actual que obtiene su dispositivo.
            </p>
        </div>

        <n-empty
            v-if="props.locations.length === 0"
            description="Aún no hay ubicaciones registradas"
            class="py-4"
        />

        <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div
                v-for="location in props.locations"
                :key="location.id"
                class="rounded-xl border border-gray-100 bg-gray-50/40 p-3 flex flex-col gap-2"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-800 truncate">{{ location.name }}</p>
                        <p class="text-xs text-gray-500 truncate">{{ location.address || 'Sin dirección' }}</p>
                    </div>
                    <n-tag
                        size="tiny"
                        round
                        :bordered="false"
                        :type="location.is_active ? 'success' : 'default'"
                    >
                        {{ location.is_active ? 'Activa' : 'Inactiva' }}
                    </n-tag>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-gray-600">
                    <span class="font-mono">{{ location.latitude }}, {{ location.longitude }}</span>
                    <a
                        :href="location.maps_url"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center gap-1 text-blue-600 hover:underline"
                    >
                        <n-icon :component="MapOutline" /> Mapa
                    </a>
                </div>

                <div class="flex items-center justify-end gap-1.5">
                    <n-button size="tiny" secondary @click="openEdit(location)">
                        <template #icon><n-icon :component="CreateOutline" /></template>
                        Editar
                    </n-button>
                    <n-popconfirm
                        positive-text="Sí, eliminar"
                        negative-text="Cancelar"
                        @positive-click="destroy(location)"
                    >
                        <template #trigger>
                            <n-button size="tiny" secondary type="error">
                                <template #icon><n-icon :component="TrashOutline" /></template>
                                Eliminar
                            </n-button>
                        </template>
                        ¿Eliminar la ubicación "{{ location.name }}"? Los registros previos conservarán sus coordenadas.
                    </n-popconfirm>
                </div>
            </div>
        </div>

        <n-modal
            v-model:show="showModal"
            preset="card"
            :bordered="false"
            style="width: 520px; max-width: 95vw;"
            :title="modalTitle"
        >
            <div class="space-y-4">
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                        Nombre
                    </label>
                    <n-input v-model:value="form.name" placeholder="Ej. Oficina Matriz" />
                    <p v-if="form.errors.name" class="text-xs text-red-500 mt-1">{{ form.errors.name }}</p>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                        Dirección (opcional)
                    </label>
                    <n-input v-model:value="form.address" placeholder="Ej. Av. Principal 123, Guadalajara, Jal." />
                    <p v-if="form.errors.address" class="text-xs text-red-500 mt-1">{{ form.errors.address }}</p>
                </div>

                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-semibold text-gray-700">Coordenadas</p>
                    <n-button size="tiny" secondary :loading="locating" @click="useCurrentLocation">
                        <template #icon><n-icon :component="LocationOutline" /></template>
                        Usar ubicación actual
                    </n-button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                            Latitud
                        </label>
                        <n-input-number
                            v-model:value="form.latitude"
                            :min="-90"
                            :max="90"
                            :precision="7"
                            :show-button="false"
                            placeholder="20.6596980"
                            class="w-full"
                        />
                        <p v-if="form.errors.latitude" class="text-xs text-red-500 mt-1">{{ form.errors.latitude }}</p>
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-1">
                            Longitud
                        </label>
                        <n-input-number
                            v-model:value="form.longitude"
                            :min="-180"
                            :max="180"
                            :precision="7"
                            :show-button="false"
                            placeholder="-103.3496090"
                            class="w-full"
                        />
                        <p v-if="form.errors.longitude" class="text-xs text-red-500 mt-1">{{ form.errors.longitude }}</p>
                    </div>
                </div>

                <div class="flex items-center justify-between rounded-xl border border-gray-100 bg-gray-50 px-3 py-2.5">
                    <div>
                        <p class="text-xs font-semibold text-gray-700">Ubicación activa</p>
                        <p class="text-[11px] text-gray-400">Solo las ubicaciones activas se muestran al checar asistencia.</p>
                    </div>
                    <n-switch v-model:value="form.is_active" />
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2">
                    <n-button secondary :disabled="form.processing" @click="showModal = false">
                        Cancelar
                    </n-button>
                    <n-button type="primary" :loading="form.processing" @click="submit">
                        <template #icon><n-icon :component="SaveOutline" /></template>
                        Guardar ubicación
                    </n-button>
                </div>
            </template>
        </n-modal>
    </div>
</template>
