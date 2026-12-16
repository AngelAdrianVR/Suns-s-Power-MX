<script setup>
import { computed, ref, onMounted, nextTick, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { createDiscreteApi } from 'naive-ui';
import ArcoField from './Components/ArcoField.vue';

const props = defineProps({
    order: Object,
    fields: Object,
    linked: Boolean,
    generated_at: String,
});

const { notification } = createDiscreteApi(['notification']);

const isLinking = ref(false);
const linked = ref(props.linked);

// Todos los textos y campos del documento viven aquí; los textos fijos se
// editan solo con el modo edición activo y se guardan con los campos dinámicos.
const fields = ref({ ...(props.fields || {}) });
const removedFields = ref([]);
const snapshotRef = ref(JSON.stringify(props.fields || {}));
const snapshotRemoved = ref([]);
const isEditing = ref(false);

const hasDirty = computed(() =>
    JSON.stringify(fields.value) !== snapshotRef.value
    || JSON.stringify([...removedFields.value].sort()) !== JSON.stringify([...snapshotRemoved.value].sort())
);

const updateSnapshot = () => {
    snapshotRef.value = JSON.stringify(fields.value);
    snapshotRemoved.value = [...removedFields.value];
};

const visible = (key) => !removedFields.value.includes(key);

const removeField = (key) => {
    if (!visible(key)) return;
    removedFields.value = [...removedFields.value, key];
};

const restoreFields = () => {
    removedFields.value = [];
};

const commitText = (key, event) => {
    const text = (event.target.innerText || '').replace(/\u00a0/g, ' ');
    fields.value[key] = text;
};

const onPaste = (event) => {
    if (!isEditing.value) return;
    event.preventDefault();
    const text = event.clipboardData?.getData('text/plain') || '';
    document.execCommand('insertText', false, text);
};

// --- Auto-ajuste de ancho de los campos editables ---
// Cada input crece con su contenido (ancho mínimo por campo) para no recortar texto.
const autoResize = (el) => {
    if (!el) return;
    el.style.width = '';
    const min = parseFloat(getComputedStyle(el).minWidth) || 40;
    el.style.width = `${Math.max(el.scrollWidth + 4, min)}px`;
};

const resizeFields = () => {
    document.querySelectorAll('.field-input').forEach(autoResize);
};

const onFieldInput = (event) => {
    if (event.target && event.target.classList.contains('field-input')) {
        autoResize(event.target);
    }
};

watch(removedFields, () => nextTick(resizeFields), { deep: true });

onMounted(() => {
    resizeFields();
});

const linkToOrder = async () => {
    if (isLinking.value) return;
    isLinking.value = true;
    try {
        await axios.post(route('service-orders.solicitud-arco-cfe.link', props.order.id), {
            fields: fields.value,
            removed_fields: removedFields.value,
        });
        linked.value = true;
        updateSnapshot();
        notification.success({
            title: 'Solicitud vinculada',
            content: 'El PDF se guardó como documento de la orden (pestaña Evidencias y Documentos).',
            duration: 6000
        });
    } catch (error) {
        notification.error({
            title: 'Error',
            content: 'No se pudo vincular la solicitud a la orden de servicio.',
            duration: 5000
        });
    } finally {
        isLinking.value = false;
    }
};

const print = () => window.print();
</script>

<template>
    <Head :title="`Solicitud Arco CFE · Orden #${order.id}`" />
    <div class="doc-page">
        <div v-if="isEditing" class="edit-hint print:hidden">
            <span>Modo edición: haz clic en cualquier texto para modificarlo y usa la × para eliminar campos dinámicos.</span>
            <button v-if="removedFields.length" type="button" class="restore-btn" @click="restoreFields">
                Restaurar campos eliminados ({{ removedFields.length }})
            </button>
        </div>

        <div class="doc-sheet" @input="onFieldInput" @paste="onPaste">

            <div class="letter-head">
                <ArcoField
                    v-if="visible('fecha')"
                    v-model="fields.fecha"
                    :editing="isEditing"
                    :min-width="120"
                    placeholder="dd/mm/aaaa"
                    class="text-right"
                    @remove="removeField('fecha')"
                />
            </div>

            <div class="addressee">
                <span
                    class="text-edit"
                    :class="{ editing: isEditing }"
                    :contenteditable="isEditing ? 'true' : 'false'"
                    spellcheck="false"
                    @blur="commitText('t_addressee', $event)"
                    @keydown.enter.prevent
                >{{ fields.t_addressee }}</span>
            </div>

            <p class="paragraph">
                <span
                    class="text-edit"
                    :class="{ editing: isEditing }"
                    :contenteditable="isEditing ? 'true' : 'false'"
                    spellcheck="false"
                    @blur="commitText('t_solicito', $event)"
                    @keydown.enter.prevent
                >{{ fields.t_solicito }}</span>{{ ' ' }}<ArcoField
                    v-if="visible('servicio')"
                    v-model="fields.servicio"
                    :editing="isEditing"
                    :min-width="150"
                    placeholder="n° de servicio"
                    @remove="removeField('servicio')"
                />{{ ' ' }}<span
                    class="text-edit"
                    :class="{ editing: isEditing }"
                    :contenteditable="isEditing ? 'true' : 'false'"
                    spellcheck="false"
                    @blur="commitText('t_a_nombre_de', $event)"
                    @keydown.enter.prevent
                >{{ fields.t_a_nombre_de }}</span>{{ ' ' }}<ArcoField
                    v-if="visible('cliente')"
                    v-model="fields.cliente"
                    :editing="isEditing"
                    :min-width="220"
                    placeholder="nombre del cliente"
                    @remove="removeField('cliente')"
                />{{ ' ' }}<span
                    class="text-edit"
                    :class="{ editing: isEditing }"
                    :contenteditable="isEditing ? 'true' : 'false'"
                    spellcheck="false"
                    @blur="commitText('t_ubicado_en', $event)"
                    @keydown.enter.prevent
                >{{ fields.t_ubicado_en }}</span>{{ ' ' }}<ArcoField
                    v-if="visible('domicilio')"
                    v-model="fields.domicilio"
                    :editing="isEditing"
                    :min-width="450"
                    placeholder="domicilio"
                    @remove="removeField('domicilio')"
                /><span v-if="visible('domicilio')">.</span>{{ ' ' }}<a
                    v-if="fields.maps_url"
                    :href="fields.maps_url"
                    target="_blank"
                    class="maps-link"
                    @click="isEditing && $event.preventDefault()"
                ><span
                    class="text-edit"
                    :class="{ editing: isEditing }"
                    :contenteditable="isEditing ? 'true' : 'false'"
                    spellcheck="false"
                    @blur="commitText('t_ver', $event)"
                    @keydown.enter.prevent
                >{{ fields.t_ver }}</span></a><strong v-else class="font-bold"><span
                    class="text-edit"
                    :class="{ editing: isEditing }"
                    :contenteditable="isEditing ? 'true' : 'false'"
                    spellcheck="false"
                    @blur="commitText('t_ver', $event)"
                    @keydown.enter.prevent
                >{{ fields.t_ver }}</span></strong>{{ ' ' }}<span
                    class="text-edit"
                    :class="{ editing: isEditing }"
                    :contenteditable="isEditing ? 'true' : 'false'"
                    spellcheck="false"
                    @blur="commitText('t_sea_rectificado', $event)"
                    @keydown.enter.prevent
                >{{ fields.t_sea_rectificado }}</span>
            </p>

            <ul class="letter-list">
                <li>
                    <span
                        class="text-edit"
                        :class="{ editing: isEditing }"
                        :contenteditable="isEditing ? 'true' : 'false'"
                        spellcheck="false"
                        @blur="commitText('t_datos_fiscales', $event)"
                        @keydown.enter.prevent
                    >{{ fields.t_datos_fiscales }}</span>{{ ' ' }}<ArcoField
                        v-if="visible('rfc')"
                        v-model="fields.rfc"
                        :editing="isEditing"
                        :min-width="150"
                        placeholder="RFC"
                        @remove="removeField('rfc')"
                    /><span v-if="visible('rfc')">.</span>{{ ' ' }}<span
                        class="text-edit"
                        :class="{ editing: isEditing }"
                        :contenteditable="isEditing ? 'true' : 'false'"
                        spellcheck="false"
                        @blur="commitText('t_regimen', $event)"
                        @keydown.enter.prevent
                    >{{ fields.t_regimen }}</span>{{ ' ' }}<ArcoField
                        v-if="visible('regimen')"
                        v-model="fields.regimen"
                        :editing="isEditing"
                        :min-width="430"
                        placeholder="régimen fiscal"
                        @remove="removeField('regimen')"
                    /><span v-if="visible('regimen')">,</span>{{ ' ' }}<span
                        class="text-edit"
                        :class="{ editing: isEditing }"
                        :contenteditable="isEditing ? 'true' : 'false'"
                        spellcheck="false"
                        @blur="commitText('t_uso_cfdi', $event)"
                        @keydown.enter.prevent
                    >{{ fields.t_uso_cfdi }}</span>{{ ' ' }}<ArcoField
                        v-if="visible('uso_cfdi')"
                        v-model="fields.uso_cfdi"
                        :editing="isEditing"
                        :min-width="190"
                        placeholder="uso de CFDI"
                        @remove="removeField('uso_cfdi')"
                    /><span v-if="visible('uso_cfdi')">.</span>
                </li>
                <li>
                    <span
                        class="text-edit"
                        :class="{ editing: isEditing }"
                        :contenteditable="isEditing ? 'true' : 'false'"
                        spellcheck="false"
                        @blur="commitText('t_medios_contacto', $event)"
                        @keydown.enter.prevent
                    >{{ fields.t_medios_contacto }}</span>{{ ' ' }}<ArcoField
                        v-if="visible('telefono')"
                        v-model="fields.telefono"
                        :editing="isEditing"
                        :min-width="140"
                        placeholder="teléfono"
                        @remove="removeField('telefono')"
                    />{{ ' ' }}<span
                        class="text-edit"
                        :class="{ editing: isEditing }"
                        :contenteditable="isEditing ? 'true' : 'false'"
                        spellcheck="false"
                        @blur="commitText('t_y_correo', $event)"
                        @keydown.enter.prevent
                    >{{ fields.t_y_correo }}</span>{{ ' ' }}<ArcoField
                        v-if="visible('correo')"
                        v-model="fields.correo"
                        :editing="isEditing"
                        :min-width="280"
                        placeholder="correo electrónico"
                        @remove="removeField('correo')"
                    /><span v-if="visible('correo')">.</span>
                </li>
                <li>
                    <span
                        class="text-edit"
                        :class="{ editing: isEditing }"
                        :contenteditable="isEditing ? 'true' : 'false'"
                        spellcheck="false"
                        @blur="commitText('t_actualizado_calle', $event)"
                        @keydown.enter.prevent
                    >{{ fields.t_actualizado_calle }}</span>{{ ' ' }}<ArcoField
                        v-if="visible('calle')"
                        v-model="fields.calle"
                        :editing="isEditing"
                        :min-width="200"
                        placeholder="calle"
                        @remove="removeField('calle')"
                    />{{ ' ' }}<span
                        class="text-edit"
                        :class="{ editing: isEditing }"
                        :contenteditable="isEditing ? 'true' : 'false'"
                        spellcheck="false"
                        @blur="commitText('t_entre_calles', $event)"
                        @keydown.enter.prevent
                    >{{ fields.t_entre_calles }}</span>{{ ' ' }}<ArcoField
                        v-if="visible('entre_calles')"
                        v-model="fields.entre_calles"
                        :editing="isEditing"
                        :min-width="240"
                        placeholder="entre calles"
                        @remove="removeField('entre_calles')"
                    /><span v-if="visible('entre_calles')">.</span>
                </li>
                <li>
                    <span
                        class="text-edit"
                        :class="{ editing: isEditing }"
                        :contenteditable="isEditing ? 'true' : 'false'"
                        spellcheck="false"
                        @blur="commitText('t_rectificado_titular', $event)"
                        @keydown.enter.prevent
                    >{{ fields.t_rectificado_titular }}</span>{{ ' ' }}<ArcoField
                        v-if="visible('titular')"
                        v-model="fields.titular"
                        :editing="isEditing"
                        :min-width="270"
                        placeholder="nombre del titular"
                        @remove="removeField('titular')"
                    /><span v-if="visible('titular')">.</span>
                </li>
            </ul>

            <div class="signature">
                <div class="signature-line"></div>
                <ArcoField
                    v-if="visible('firma_nombre')"
                    v-model="fields.firma_nombre"
                    :editing="isEditing"
                    :min-width="300"
                    placeholder="Nombre de quien firma"
                    class="signer-name-input"
                    @remove="removeField('firma_nombre')"
                />
            </div>
        </div>

        <!-- BOTONES FLOTANTES (NO IMPRIMIBLES) -->
        <div class="fixed bottom-8 right-8 print:hidden flex flex-col gap-3 items-end z-50">
            <button
                type="button"
                @click="isEditing = !isEditing"
                class="px-5 py-3 rounded-full shadow-lg transition-colors flex items-center gap-2 font-bold text-sm"
                :class="isEditing ? 'bg-emerald-600 text-white hover:bg-emerald-500' : 'bg-white text-gray-800 border border-gray-300 hover:bg-gray-50'"
            >
                {{ isEditing ? 'Terminar edición' : 'Editar texto' }}
            </button>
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

<style>
.doc-page {
    background: #f3f4f6;
    min-height: 100vh;
    padding: 1rem 0;
}

.edit-hint {
    position: fixed;
    top: 1rem;
    left: 50%;
    transform: translateX(-50%);
    z-index: 60;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    max-width: 90vw;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    color: #1d4ed8;
    border-radius: 9999px;
    padding: 0.5rem 1rem;
    font-size: 12px;
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
}

.restore-btn {
    background: #ffffff;
    border: 1px solid #93c5fd;
    color: #1d4ed8;
    border-radius: 9999px;
    padding: 0.2rem 0.6rem;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}

.restore-btn:hover {
    background: #dbeafe;
}

.doc-sheet {
    width: 216mm;
    min-height: 279mm;
    box-sizing: border-box;
    background: #fff;
    border: 1px solid #e5e7eb;
    margin: 0 auto;
    padding: 22mm 20mm;
    position: relative;
    color: #111827;
    font-size: 17px;
    line-height: 1.7;
}

.letter-head {
    text-align: right;
    margin-bottom: 10px;
    color: #374151;
}

.addressee {
    font-size: 17px;
    font-weight: bold;
    color: #111827;
    margin-bottom: 16px;
}

.paragraph {
    margin-bottom: 14px;
    text-align: justify;
}

.letter-list {
    margin: 0 0 14px;
    padding-left: 0;
    list-style: none;
}

.letter-list li {
    margin-bottom: 10px;
    text-align: justify;
}

/* Texto fijo: editable solo cuando el modo edición está activo */
.text-edit {
    outline: none;
    border-radius: 2px;
}

.text-edit.editing {
    cursor: text;
}

.text-edit.editing:hover,
.text-edit.editing:focus {
    background: #eff6ff;
    outline: 1px dashed #60a5fa;
}

/* Campos dinámicos: siempre con recuadro y placeholder en pantalla */
.arco-field {
    position: relative;
    display: inline-block;
    vertical-align: baseline;
}

.field-input {
    outline: none;
    background: #f8fafc;
    font-family: inherit;
    font-size: inherit;
    color: #000;
    font-weight: 700;
    padding: 0 4px;
    margin: 0;
    min-width: 40px;
    border: 1px dashed #cbd5e1;
    border-radius: 4px;
}

.field-input:hover,
.field-input:focus {
    background: #fefce8;
    border-color: #f59e0b;
    box-shadow: 0 0 0 1px #f59e0b;
}

.field-input::placeholder {
    font-weight: 400;
    color: #9ca3af;
}

.letter-head .field-input {
    text-align: right;
}

.field-remove {
    position: absolute;
    top: -0.65rem;
    right: -0.55rem;
    width: 1.15rem;
    height: 1.15rem;
    border-radius: 9999px;
    border: none;
    background: #ef4444;
    color: #fff;
    font-size: 0.8rem;
    line-height: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.2);
    z-index: 5;
    padding: 0;
}

.field-remove:hover {
    background: #dc2626;
}

.maps-link {
    font-weight: 700;
    color: #1e3a8a;
    text-decoration: underline;
}

.signature {
    margin-top: 70px;
}

.signature-line {
    width: 65%;
    border-top: 1px solid #000;
    margin: 0 auto;
}

.signer-name-input {
    display: block;
    margin: 14px auto 0;
    text-align: center;
}

.signer-name-input .field-input {
    text-align: center;
}

@media print {
    @page {
        size: letter;
        margin: 22mm 20mm;
    }

    body { background: #fff !important; }

    .doc-page { padding: 0; background: #fff; }

    .doc-sheet {
        width: auto !important;
        min-height: auto;
        border: none;
        margin: 30px;
        padding: 0;
    }

    .field-input {
        border: none !important;
        background: transparent !important;
        box-shadow: none !important;
        padding: 0 2px !important;
        border-radius: 0 !important;
    }

    .field-input::placeholder {
        color: transparent !important;
    }

    .text-edit,
    .text-edit.editing:hover,
    .text-edit.editing:focus {
        background: transparent !important;
        outline: none !important;
    }

    .field-remove,
    .edit-hint {
        display: none !important;
    }

    .print\:hidden { display: none !important; }
}
</style>
