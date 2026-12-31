<script setup>
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { NButton, NCheckbox, NDropdown, NIcon, NInput, NTag, createDiscreteApi } from 'naive-ui';
import { CheckmarkCircleOutline, PrintOutline, ShareSocialOutline } from '@vicons/ionicons5';
import SignaturePad from '@/Components/MyComponents/SignaturePad.vue';

const props = defineProps({
    order: Object,
    breakdown: { type: Object, default: null },
    can_sign_client: { type: Boolean, default: false },
    can_sign_internal: { type: Boolean, default: false },
    is_public: { type: Boolean, default: false },
    company_name: { type: String, default: "Sun's Power MX" },
    share_url: { type: String, default: null },
    pdf_url: { type: String, default: null },
    sign_url: { type: String, default: null },
    internal_sign_url: { type: String, default: null },
    internal_signer: { type: Object, default: null },
});

const { notification } = createDiscreteApi(['notification']);

const signaturePad = ref(null);
const signatureKey = ref(0);
const internalSignaturePad = ref(null);
const internalSignatureKey = ref(0);

const clientForm = useForm({
    client_signer_name: props.order?.client?.contact_name || props.order?.client?.name || '',
    client_notes: '',
    no_observations: false,
    signature: '',
});

const internalForm = useForm({
    signature: '',
});

const clientSignature = computed(() => props.breakdown?.client_signature || null);
const isLocked = computed(() => Boolean(clientSignature.value));

const spmxSigner = computed(() => {
    const internal = props.breakdown?.internal_signature;
    if (internal) {
        return {
            name: internal.user_name,
            position: internal.position,
            signature_url: internal.signature_url,
            signed_at: internal.signed_at,
        };
    }

    return null;
});

const clientNameForDocument = computed(() =>
    clientSignature.value?.signer_name || clientForm.client_signer_name || props.order?.client?.name || '____________________'
);

const clientCompany = computed(() =>
    props.order?.client?.tax_id ? props.order.client.name : 'no aplica'
);

const orderNumber = computed(() => props.order?.service_number || `#${props.order?.id || ''}`);

const installationAddress = computed(() =>
    props.order?.installation_address || 'domicilio registrado en la orden de servicio'
);

const locationDateTime = computed(() => {
    const place = props.order?.installation_location || props.order?.installation_address || '';
    const when = clientSignature.value?.signed_at || props.order?.generated_at || new Date().toLocaleString('es-MX');
    return [place, when].filter(Boolean).join(' · ');
});

const observationsText = computed(() => {
    if (!clientSignature.value) return '';
    if (clientSignature.value.no_observations) return 'Sin observaciones';
    return clientSignature.value.notes || 'Sin observaciones';
});

const formatQuantity = (value) => {
    const number = Number(value || 0);
    return Number.isInteger(number) ? number.toString() : number.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
};

const companyName = computed(() => props.company_name || "Sun's Power MX");

const printOptions = [
    { label: 'Imprimir', key: 'print' },
    { label: 'Guardar copia (PDF)', key: 'pdf' },
];

const shareOptions = [
    { label: 'Copiar enlace', key: 'copy' },
    { label: 'Compartir por WhatsApp', key: 'whatsapp' },
];

const printDocument = () => window.print();

const downloadPdf = () => {
    const url = props.pdf_url || route('service-orders.breakdown.client-pdf', props.order.id);
    window.open(url, '_blank', 'noopener,noreferrer');
};

const handlePrintSelect = (key) => {
    if (key === 'pdf') {
        downloadPdf();
        return;
    }

    printDocument();
};

const copyToClipboard = async (text) => {
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
            return true;
        }
    } catch (error) {
        // Continúa con el método alternativo.
    }

    try {
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        const copied = document.execCommand('copy');
        document.body.removeChild(textarea);
        return copied;
    } catch (error) {
        return false;
    }
};

const handleShareSelect = async (key) => {
    if (!props.share_url) {
        notification.warning({
            title: 'Enlace no disponible',
            content: 'Este formato todavía no tiene un enlace público para compartir.',
            duration: 3000,
        });
        return;
    }

    if (key === 'copy') {
        const copied = await copyToClipboard(props.share_url);
        if (copied) {
            notification.success({
                title: 'Enlace copiado',
                content: 'El enlace público del formato se copió al portapapeles.',
                duration: 2500,
            });
        } else {
            notification.error({
                title: 'No se pudo copiar',
                content: 'Copia el enlace manualmente desde la barra de direcciones.',
                duration: 3000,
            });
        }
        return;
    }

    if (key === 'whatsapp') {
        const message = `Hola, te comparto el formato de conformidad de la orden de servicio ${orderNumber.value}: ${props.share_url}`;
        window.open(`https://wa.me/?text=${encodeURIComponent(message)}`, '_blank', 'noopener,noreferrer');
    }
};

const submitClientSignature = () => {
    const signature = signaturePad.value?.toDataURL?.();
    if (!signature) {
        notification.warning({
            title: 'Firma requerida',
            content: 'El cliente debe firmar de conformidad para continuar.',
            duration: 3000,
        });
        return;
    }

    clientForm.signature = signature;
    if (clientForm.no_observations) {
        clientForm.client_notes = '';
    }

    clientForm.post(props.sign_url || route('service-orders.breakdown.client-sign', props.order.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({
                title: 'Conformidad registrada',
                content: 'La firma del cliente quedó registrada y el documento quedó bloqueado.',
                duration: 3500,
            });
            clientForm.signature = '';
            signatureKey.value += 1;
        },
        onError: (errors) => {
            const message = Object.values(errors).flat().filter(Boolean)[0] || 'No se pudo registrar la firma del cliente.';
            notification.error({ title: 'Error', content: message, duration: 4000 });
        },
    });
};

const submitInternalSignature = () => {
    const signature = internalSignaturePad.value?.toDataURL?.();
    if (!signature) {
        notification.warning({
            title: 'Firma requerida',
            content: 'El usuario interno debe firmar el formato para continuar.',
            duration: 3000,
        });
        return;
    }

    internalForm.signature = signature;

    internalForm.post(props.internal_sign_url || route('service-orders.breakdown.internal-sign', props.order.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({
                title: 'Firma interna registrada',
                content: 'La firma interna del formato quedó registrada correctamente.',
                duration: 3500,
            });
            internalForm.signature = '';
            internalSignatureKey.value += 1;
        },
        onError: (errors) => {
            const message = Object.values(errors).flat().filter(Boolean)[0] || 'No se pudo registrar la firma interna.';
            notification.error({ title: 'Error', content: message, duration: 4000 });
        },
    });
};
</script>

<template>
    <Head :title="`Formato de conformidad · OS ${order.service_number || order.id}`" />

    <div class="min-h-screen bg-gray-100 py-6 print:bg-white print:py-0">
        <div class="mx-auto max-w-4xl px-4 print:max-w-none print:px-0">
            <div class="mb-4 flex flex-wrap items-center justify-end gap-2 print:hidden">
                <n-dropdown v-if="share_url" :options="shareOptions" trigger="click" @select="handleShareSelect">
                    <n-button type="primary" secondary>
                        <template #icon><n-icon><ShareSocialOutline /></n-icon></template>
                        Compartir
                    </n-button>
                </n-dropdown>
                <n-dropdown :options="printOptions" trigger="click" @select="handlePrintSelect">
                    <n-button type="primary" secondary>
                        <template #icon><n-icon><PrintOutline /></n-icon></template>
                        Imprimir
                    </n-button>
                </n-dropdown>
            </div>

            <div class="rounded-2xl bg-white p-8 shadow-sm border border-gray-100 print:rounded-none print:border-0 print:p-6 print:shadow-none">
                <!-- Encabezado con logo y nombre de la empresa -->
                <div class="flex flex-col gap-4 border-b border-gray-200 pb-5 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div class="flex items-center gap-3">
                            <img
                                src="/images/isologo-suns-power-mx.png"
                                :alt="companyName"
                                class="h-16 w-auto object-contain"
                            />
                            <span class="text-2xl font-black tracking-tight text-gray-900">{{ companyName }}</span>
                        </div>
                        <h1 class="mt-3 text-xl font-black text-gray-900">Formato de materiales eléctricos utilizados</h1>
                        <p class="mt-1 text-sm text-gray-500">Conformidad del cliente con el trabajo realizado y despiece</p>
                    </div>
                    <div class="text-sm text-gray-600 sm:text-right">
                        <p class="font-bold text-gray-900">Servicio {{ orderNumber }}</p>
                        <p v-if="order.completion_date">Fecha de servicio: {{ order.completion_date }}</p>
                        <p v-else>Fecha de emisión: {{ order.created_at }}</p>
                    </div>
                </div>

                <!-- Datos del cliente -->
                <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="rounded-xl border border-gray-100 bg-gray-50 p-4 text-sm">
                        <p class="mb-1 text-[11px] font-bold uppercase tracking-wide text-gray-400">Cliente</p>
                        <p class="font-bold text-gray-800">{{ order.client?.name || 'Sin cliente' }}</p>
                        <p v-if="order.client?.contact_name" class="text-gray-500">Contacto: {{ order.client.contact_name }}</p>
                        <p v-if="order.client?.phone" class="text-gray-500">Tel. {{ order.client.phone }}</p>
                        <p v-if="order.client?.tax_id" class="text-gray-500">RFC: {{ order.client.tax_id }}</p>
                    </div>
                    <div class="rounded-xl border border-gray-100 bg-gray-50 p-4 text-sm">
                        <p class="mb-1 text-[11px] font-bold uppercase tracking-wide text-gray-400">Instalación</p>
                        <p class="text-gray-700">{{ order.installation_address || 'Sin dirección registrada' }}</p>
                        <p v-if="order.technician" class="mt-1 text-gray-500">Técnico: {{ order.technician }}</p>
                        <p v-if="order.system_type" class="text-gray-500">Sistema: {{ order.system_type }}</p>
                    </div>
                </div>

                <!-- Materiales -->
                <div class="mt-6">
                    <h2 class="text-lg font-bold text-gray-900">Materiales y productos utilizados</h2>

                    <div v-if="breakdown && breakdown.items?.length" class="mt-3">
                        <div class="overflow-hidden rounded-xl border border-gray-200">
                            <table class="min-w-full divide-y divide-gray-100 text-xs">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-gray-400">Concepto</th>
                                        <th class="px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wide text-gray-400">SKU</th>
                                        <th class="px-3 py-1.5 text-right text-[10px] font-semibold uppercase tracking-wide text-gray-400">Cantidad</th>
                                        <th class="px-3 py-1.5 text-right text-[10px] font-semibold uppercase tracking-wide text-gray-400">Unidad</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="item in breakdown.items" :key="item.id ?? item.product_id">
                                        <td class="px-3 py-1.5 font-medium text-gray-800">
                                            <span class="inline-flex flex-wrap items-center gap-1.5">
                                                <span>{{ item.name }}</span>
                                                <n-tag v-if="item.product_deleted && !is_public" type="error" size="tiny" :bordered="false" round>
                                                    Producto eliminado
                                                </n-tag>
                                            </span>
                                        </td>
                                        <td class="px-3 py-1.5 font-mono text-[11px] text-gray-400">{{ item.sku }}</td>
                                        <td class="px-3 py-1.5 text-right font-bold text-gray-800">{{ formatQuantity(item.quantity) }}</td>
                                        <td class="px-3 py-1.5 text-right text-gray-600">{{ item.unit_label }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-2 flex flex-wrap items-center gap-2 rounded-lg bg-emerald-50 px-3 py-2 text-xs">
                            <span class="text-[10px] font-bold uppercase tracking-wide text-emerald-700">Totales:</span>
                            <n-tag v-for="total in breakdown.totals_by_unit" :key="total.unit" type="success" size="small" :bordered="false">
                                {{ formatQuantity(total.quantity) }} {{ total.unit === 'metro' ? 'metros' : 'piezas' }}
                            </n-tag>
                        </div>
                    </div>

                    <div v-else class="mt-3 rounded-xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-400">
                        No hay materiales registrados en el despiece de esta instalación.
                    </div>
                </div>

                <!-- Firma de conformidad -->
                <div class="mt-8 border-t border-gray-200 pt-6">
                    <h2 class="text-lg font-black uppercase tracking-wide text-gray-900">Firma de conformidad</h2>

                    <p class="mt-4 text-sm leading-relaxed text-gray-700">
                        Yo, <strong>{{ clientNameForDocument }}</strong>, por mi propio derecho o en representación de
                        <strong>{{ clientCompany }}</strong>, respecto de la orden de servicio
                        <strong>{{ orderNumber }}</strong>, realizada en <strong>{{ installationAddress }}</strong>, manifiesto que:
                    </p>

                    <ol class="mt-4 list-decimal space-y-2 pl-6 text-sm leading-relaxed text-gray-700">
                        <li>
                            <strong>Lugar:</strong> los equipos se instalaron en el domicilio indicado y en las ubicaciones que autoricé,
                            las cuales se muestran en las evidencias fotográficas publicadas en el portal de clientes.
                        </li>
                        <li>
                            <strong>Forma de instalación:</strong> revisé el trabajo terminado y estoy de acuerdo con la manera en que se realizó,
                            incluidos la colocación de los equipos, el montaje y las trayectorias visibles de tubería y cableado.
                        </li>
                        <li>
                            <strong>Productos instalados:</strong> revisé el despiece anexo y reconozco que los equipos, productos, materiales e insumos
                            ahí descritos, en las cantidades señaladas, corresponden a los utilizados en mi instalación.
                        </li>
                        <li>
                            <strong>Aclaraciones:</strong> tuve oportunidad de hacer preguntas y observaciones antes de firmar,
                            y las que tuve quedaron anotadas en este documento.
                        </li>
                    </ol>

                    <p class="mt-4 text-sm leading-relaxed text-gray-700">
                        En consecuencia, otorgo mi conformidad expresa con la instalación, su ubicación y los productos utilizados.
                        El despiece y las evidencias fotográficas publicadas en el portal de clientes forman parte de este documento.
                        Esta conformidad no limita las garantías aplicables ni los derechos que la ley me otorga.
                    </p>

                    <!-- Observaciones -->
                    <div class="mt-5">
                        <template v-if="isLocked">
                            <p class="text-sm text-gray-700">
                                <strong>Observaciones:</strong> {{ observationsText }}
                            </p>
                        </template>
                        <template v-else-if="can_sign_client">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <span class="text-sm font-semibold text-gray-700 whitespace-nowrap">Observaciones:</span>
                                <n-input
                                    v-model:value="clientForm.client_notes"
                                    :disabled="clientForm.no_observations"
                                    placeholder="Anota aquí las observaciones del cliente (opcional)"
                                    size="small"
                                    class="flex-1"
                                />
                                <n-checkbox v-model:checked="clientForm.no_observations">
                                    Sin observaciones
                                </n-checkbox>
                            </div>
                            <p v-if="clientForm.errors.client_notes" class="mt-1 text-xs text-red-500">
                                {{ clientForm.errors.client_notes }}
                            </p>
                        </template>
                        <template v-else>
                            <p class="text-sm text-gray-700"><strong>Observaciones:</strong> ____________________________________________</p>
                        </template>
                    </div>

                    <p class="mt-4 text-sm text-gray-700">
                        <strong>Lugar, fecha y hora:</strong> {{ locationDateTime }}
                        <span class="text-xs text-gray-400">(automáticas)</span>
                    </p>

                    <!-- Firmas -->
                    <div class="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <div class="rounded-xl border border-gray-200 p-4 text-center">
                            <p class="text-sm font-bold uppercase tracking-wide text-gray-700">Cliente</p>
                            <div class="mt-3 text-sm text-gray-700">
                                <p><span class="font-semibold">Nombre:</span> {{ clientSignature?.signer_name || clientForm.client_signer_name || order.client?.name || '—' }}</p>
                                <p class="mt-1"><span class="font-semibold">Firma:</span></p>
                                <template v-if="clientSignature?.signature_url">
                                    <img
                                        :src="clientSignature.signature_url"
                                        alt="Firma del cliente"
                                        class="mx-auto mt-1 h-20 object-contain"
                                    />
                                    <p v-if="clientSignature?.signed_at" class="mt-1 text-[11px] text-gray-400">{{ clientSignature.signed_at }}</p>
                                </template>
                                <div v-else class="mt-6 border-t border-gray-400 pt-1 text-[11px] text-gray-400">Firma del cliente</div>
                            </div>
                        </div>

                        <div class="rounded-xl border border-gray-200 p-4 text-center">
                            <p class="text-sm font-bold uppercase tracking-wide text-gray-700">Por SPMX</p>
                            <div class="mt-3 text-sm text-gray-700">
                                <p>
                                    <span class="font-semibold">Nombre y puesto:</span>
                                    {{ spmxSigner?.name || '—' }}<template v-if="spmxSigner?.position"> · {{ spmxSigner.position }}</template>
                                </p>
                                <p class="mt-1"><span class="font-semibold">Firma:</span></p>
                                <template v-if="spmxSigner?.signature_url">
                                    <img
                                        :src="spmxSigner.signature_url"
                                        alt="Firma SPMX"
                                        class="mx-auto mt-1 h-20 object-contain"
                                    />
                                    <p v-if="spmxSigner?.signed_at" class="mt-1 text-[11px] text-gray-400">{{ spmxSigner.signed_at }}</p>
                                </template>
                                <div v-else class="mt-6 border-t border-gray-400 pt-1 text-[11px] text-gray-400">Firma y puesto</div>
                            </div>
                        </div>
                    </div>

                    <!-- Firma del cliente (vista pública con token) -->
                    <div v-if="can_sign_client" class="mt-6 rounded-xl border border-blue-100 bg-blue-50/50 p-4 print:hidden">
                        <p class="mb-2 text-sm font-bold text-blue-900">Firma de conformidad del cliente</p>
                        <p class="mb-3 text-xs text-blue-700">
                            El cliente firma de conformidad con el trabajo realizado, los materiales listados y el despiece presentado.
                            Al firmar, el documento quedará bloqueado.
                        </p>

                        <div class="max-w-md">
                            <label class="mb-1 block text-xs font-semibold text-gray-600">Nombre de quien firma</label>
                            <n-input
                                v-model:value="clientForm.client_signer_name"
                                placeholder="Nombre completo del cliente"
                            />
                            <p v-if="clientForm.errors.client_signer_name" class="mt-1 text-xs text-red-500">
                                {{ clientForm.errors.client_signer_name }}
                            </p>
                        </div>

                        <div class="mt-3 max-w-xl">
                            <SignaturePad
                                :key="signatureKey"
                                ref="signaturePad"
                                :active="can_sign_client"
                                label="Firma del cliente"
                                required
                            />
                            <p v-if="clientForm.errors.signature" class="mt-1 text-xs text-red-500">
                                {{ clientForm.errors.signature }}
                            </p>
                        </div>

                        <div class="mt-3 flex justify-end">
                            <n-button type="success" :loading="clientForm.processing" @click="submitClientSignature">
                                <template #icon><n-icon><CheckmarkCircleOutline /></n-icon></template>
                                Firmar de conformidad
                            </n-button>
                        </div>
                    </div>

                    <!-- Firma interna ERP (vista autenticada sin token) -->
                    <div v-if="!is_public && can_sign_internal" class="mt-6 rounded-xl border border-indigo-100 bg-indigo-50/50 p-4 print:hidden">
                        <p class="mb-2 text-sm font-bold text-indigo-900">Firma interna ERP</p>
                        <p class="mb-3 text-xs text-indigo-700">
                            El usuario interno firma el formato en representación de SPMX.
                        </p>

                        <div class="max-w-md rounded-lg border border-indigo-100 bg-white p-3 text-sm">
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Usuario interno</p>
                            <p class="font-bold text-gray-800">{{ internal_signer?.name || 'Usuario' }}</p>
                            <p v-if="internal_signer?.position" class="text-xs text-gray-500">{{ internal_signer.position }}</p>
                        </div>

                        <div class="mt-3 max-w-xl">
                            <SignaturePad
                                :key="internalSignatureKey"
                                ref="internalSignaturePad"
                                :active="can_sign_internal"
                                label="Firma del usuario interno"
                                required
                            />
                            <p v-if="internalForm.errors.signature" class="mt-1 text-xs text-red-500">
                                {{ internalForm.errors.signature }}
                            </p>
                        </div>

                        <div class="mt-3 flex justify-end">
                            <n-button type="success" :loading="internalForm.processing" @click="submitInternalSignature">
                                <template #icon><n-icon><CheckmarkCircleOutline /></n-icon></template>
                                Firmar como usuario interno
                            </n-button>
                        </div>
                    </div>

                    <div v-if="!is_public && breakdown && !breakdown.is_confirmed" class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 print:hidden">
                        El despiece debe estar aprobado y firmado por el Director General antes de recabar la firma del cliente.
                    </div>

                    <div v-if="!is_public && isLocked" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800 print:hidden">
                        El cliente ya firmó de conformidad. El documento quedó bloqueado; puedes compartirlo o guardar una copia en PDF.
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
@media print {
    :deep(.n-button) {
        display: none !important;
    }
}
</style>
