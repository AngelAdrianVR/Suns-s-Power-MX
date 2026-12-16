<script setup>
import { Head } from '@inertiajs/vue3';
import { reactive } from 'vue';
import Anexo2Sheet from '@/Components/Anexo2Sheet.vue';

// Plantilla en blanco: no se conecta con ninguna orden de servicio ni con la base de datos
const fields = reactive({
    fecha: '',
    num_solicitud: '',

    // I. Datos del Solicitante
    sol_nombre: '',
    sol_calle: '',
    sol_num_ext: '',
    sol_num_int: '',
    sol_cp: '',
    sol_colonia: '',
    sol_municipio: '',
    sol_estado: '',
    sol_telefono: '',
    sol_correo: '',
    sol_fax: '',

    // II. Datos de Contacto
    con_nombre: '',
    con_puesto: '',
    con_calle: '',
    con_num_ext: '',
    con_num_int: '',
    con_cp: '',
    con_colonia: '',
    con_municipio: '',
    con_estado: '',
    con_telefono: '',
    con_correo: '',
    con_fax: '',

    // III. Datos de la Solicitud
    modalidad: '',

    // IV. Utilización de la energía
    utilizacion: '',

    // V. Datos del Servicio Suministro Actual
    rpu: '',
    nivel_tension: '',

    // VI. Central Eléctrica
    fecha_operacion: '',
    capacidad_bruta: '',
    capacidad_incrementar: '',
    generacion_promedio: '',

    // VII. Manifestación y especificaciones
    manifiesto: '',
    tecnologia: '',
    tecnologia_otro: '',
    num_unidades: '',
    combustible_principal: '',
    combustible_secundario: '',

    // Coordenadas UTM
    utm_x1: '',
    utm_y1: '',
    utm_x2: '',
    utm_y2: '',
    utm_x3: '',
    utm_y3: '',
    utm_x4: '',
    utm_y4: '',
    utm_x5: '',
    utm_y5: '',
    utm_x6: '',
    utm_y6: '',

    // Titular y firma
    titular_nombre: '',
    firma_nombre: '',
    firma_cargo: '',
    firma_fecha: '',
});

const print = () => window.print();
</script>

<template>
    <Head title="Anexo 2" />

    <div class="doc-page">
        <Anexo2Sheet :fields="fields" />

        <div class="fixed bottom-8 right-8 print:hidden z-50">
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
