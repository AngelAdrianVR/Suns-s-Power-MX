<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { NSelect, createDiscreteApi } from 'naive-ui';
import Anexo2Sheet from '@/Components/Anexo2Sheet.vue';

const props = defineProps({
    order: Object,
    fields: Object,
    users: Array,
    linked: Boolean,
    generated_at: String,
});

const { notification } = createDiscreteApi(['notification']);

const isLinking = ref(false);
const linked = ref(props.linked);

// Datos de contacto fijos de la empresa (sección II): siempre son estos valores
const CONTACT_EMAIL = 'sunspower.mx@gmail.com';
const CONTACT_PHONE = '55 2867 8538';

// Estado local editable (todo el documento se puede modificar)
const initialFields = props.fields || {};
const fields = ref({
    ...initialFields,
    con_correo: initialFields.con_correo || CONTACT_EMAIL,
    con_telefono: initialFields.con_telefono || CONTACT_PHONE,
});
const snapshotRef = ref(JSON.stringify(fields.value));

const hasDirty = computed(() => JSON.stringify(fields.value) !== snapshotRef.value);

const updateSnapshot = () => {
    snapshotRef.value = JSON.stringify(fields.value);
};

// Convierte cualquier valor de texto a mayúsculas (todo el documento va así)
const upper = (value) => (value ? String(value).toUpperCase() : '');

// --- Selección de usuario (llena nombre y puesto del contacto) ---
const selectedUserId = ref(null);

const userOptions = computed(() =>
    (props.users || []).map((u) => ({ label: u.name, value: u.id }))
);

const userById = (id) => (props.users || []).find((u) => u.id === id);

const selectUser = (userId) => {
    selectedUserId.value = userId || null;
    if (!userId) return;

    const user = userById(userId);
    if (!user) return;

    if (user.name) fields.value.con_nombre = upper(user.name);
    if (user.role) fields.value.con_puesto = upper(user.role);
};

// --- Domicilio del contacto (oficinas Veracruz / CDMX) ---
const CONTACT_ADDRESSES = {
    veracruz: {
        calle: 'Av Benito Juárez',
        num_ext: '105',
        num_int: '',
        cp: '93330',
        colonia: 'Tajin',
        municipio: 'Poza Rica de Hidalgo',
        estado: 'Veracruz',
    },
    cdmx: {
        calle: 'Lago Chiem',
        num_ext: '45',
        num_int: '',
        cp: '11440',
        colonia: 'San Juanico',
        municipio: 'Miguel Hidalgo',
        estado: 'Ciudad de México',
    },
};

const contactLocation = ref(null);

const locationOptions = [
    { label: 'Veracruz', value: 'veracruz' },
    { label: 'Ciudad de México (CDMX)', value: 'cdmx' },
];

const selectContactLocation = (value) => {
    contactLocation.value = value || null;
    if (!value) return;

    const address = CONTACT_ADDRESSES[value];
    if (!address) return;

    fields.value.con_calle = upper(address.calle);
    fields.value.con_num_ext = upper(address.num_ext);
    fields.value.con_num_int = upper(address.num_int);
    fields.value.con_cp = upper(address.cp);
    fields.value.con_colonia = upper(address.colonia);
    fields.value.con_municipio = upper(address.municipio);
    fields.value.con_estado = upper(address.estado);
};

const linkToOrder = async () => {
    if (isLinking.value) return;
    isLinking.value = true;
    try {
        await axios.post(route('service-orders.anexo2.link', props.order.id), {
            fields: fields.value,
            user_id: selectedUserId.value,
        });
        linked.value = true;
        updateSnapshot();
        notification.success({
            title: 'Anexo 2 vinculado',
            content: 'El PDF se guardó como documento de la orden (pestaña Evidencias y Documentos).',
            duration: 6000
        });
    } catch (error) {
        notification.error({
            title: 'Error',
            content: error?.response?.data?.error || 'No se pudo vincular el Anexo 2 a la orden de servicio.',
            duration: 8000
        });
    } finally {
        isLinking.value = false;
    }
};

const print = () => window.print();
</script>

<template>
    <Head :title="`Anexo 2 · Orden #${order.id}`" />
    <div class="doc-page">

        <!-- HERRAMIENTAS DE SELECCIÓN (NO IMPRIMIBLES) -->
        <div class="toolbar print:hidden max-w-4xl mx-auto mb-6 bg-white border border-indigo-100 rounded-2xl p-5 shadow-sm">
            <h3 class="text-sm font-bold text-gray-800 mb-3">
                Datos de contacto
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <p class="text-xs font-bold text-indigo-700 uppercase mb-1.5">Usuario del sistema</p>
                    <n-select
                        :value="selectedUserId"
                        :options="userOptions"
                        placeholder="Elegir usuario"
                        clearable
                        filterable
                        size="small"
                        @update:value="selectUser"
                    />
                    <p class="text-[11px] text-gray-400 mt-2">
                        Llena el nombre y el puesto (rol) del usuario elegido. El correo y el teléfono son los datos de contacto de la empresa.
                    </p>
                </div>
                <div>
                    <p class="text-xs font-bold text-indigo-700 uppercase mb-1.5">Domicilio del contacto</p>
                    <n-select
                        :value="contactLocation"
                        :options="locationOptions"
                        placeholder="Elegir Veracruz o CDMX"
                        clearable
                        size="small"
                        @update:value="selectContactLocation"
                    />
                    <p class="text-[11px] text-gray-400 mt-2">
                        Los datos del solicitante se toman del cliente de la orden. Todo se puede editar en el documento.
                    </p>
                </div>
                <div class="border border-gray-200 rounded-xl p-3 bg-gray-50">
                    <p class="text-xs font-bold text-indigo-700 uppercase mb-1.5">Orden de servicio</p>
                    <p class="text-[12px] text-gray-600">Orden #{{ order.id }}</p>
                    <p class="text-[12px] text-gray-600">N° de servicio: {{ order.service_number || 'Sin número' }}</p>
                    <p class="text-[12px] text-gray-600">Generado: {{ generated_at }}</p>
                </div>
            </div>
        </div>

        <Anexo2Sheet :fields="fields" />

        <!-- BOTONES FLOTANTES (NO IMPRIMIBLES) -->
        <div class="fixed bottom-8 right-8 print:hidden flex flex-col gap-3 items-end z-50">
            <button
                v-if="!linked"
                @click="linkToOrder"
                :disabled="isLinking"
                class="bg-indigo-600 text-white px-5 py-3 rounded-full shadow-lg hover:bg-indigo-500 transition-colors flex items-center gap-2 font-bold text-sm disabled:opacity-50"
            >
                <span v-if="!isLinking">Vincular a la Orden de Servicio</span>
                <span v-else>Generando PDF...</span>
            </button>
            <button
                v-else-if="hasDirty"
                @click="linkToOrder"
                :disabled="isLinking"
                class="bg-indigo-600 text-white px-5 py-3 rounded-full shadow-lg hover:bg-indigo-500 transition-colors flex items-center gap-2 font-bold text-sm disabled:opacity-50"
            >
                <span v-if="!isLinking">Actualizar PDF vinculado</span>
                <span v-else>Generando PDF...</span>
            </button>
            <div v-else class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-2 rounded-full text-xs font-bold shadow-sm flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                </svg>
                Vinculado a la orden
            </div>
            <button
                @click="print"
                class="bg-gray-900 text-white px-5 py-3 rounded-full shadow-lg hover:bg-gray-800 transition-colors flex items-center gap-2 font-bold text-sm"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M5 4v3H4a2 2 0 00-2 2v3a2 2 0 002 2h1v2a2 2 0 002 2h6a2 2 0 002-2v-2h1a2 2 0 002-2V9a2 2 0 00-2-2h-1V4a2 2 0 00-2-2H7a2 2 0 00-2 2zm8 0H7v3h6V4zm0 8H7v4h6v-4z" clip-rule="evenodd" />
                </svg>
                Imprimir / Guardar como PDF
            </button>
        </div>
    </div>
</template>
