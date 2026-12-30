<script setup>
import { ref, computed, watch, h, nextTick } from 'vue';
import { usePermissions } from '@/Composables/usePermissions';
import { useSecureFile } from '@/Composables/useSecureFile';
import { router, Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    NSelect, NTag, NIcon, NButton, NSpin, NDataTable,
    NEmpty, NTooltip, NCard, NAlert, NModal, NBadge, createDiscreteApi,
    NSpace, NForm, NFormItem, NInputNumber, NDatePicker, NInput,
    NUpload, NUploadDragger, NPopselect, NSwitch
} from 'naive-ui';
import {
    WalletOutline, AlertCircleOutline, CheckmarkCircleOutline,
    MailOutline, LogoWhatsapp, CashOutline, EyeOutline,
    SendOutline, CalendarOutline,
    CreateOutline, SaveOutline, CloseOutline,
    PencilOutline, TrashOutline, CloudUploadOutline, ChevronDownOutline,
    AddOutline, DownloadOutline
} from '@vicons/ionicons5';
import PermissionTooltip from '@/Components/MyComponents/PermissionTooltip.vue';
import PaymentReceptionConfirmModal from '@/Components/MyComponents/PaymentReceptionConfirmModal.vue';

const props = defineProps({
    client: Object,
    stats: Object,
});

const emit = defineEmits(['open-payment', 'register-payment', 'refresh']);

const { hasPermission } = usePermissions();
const { openFileWithRetry } = useSecureFile();
const { notification, dialog } = createDiscreteApi(['notification', 'dialog']);
const page = usePage();

// Solo usuarios con permiso payments.edit pueden editar los abonos
const canEditPayments = computed(() => hasPermission('payments.edit'));

// --- Estado ---
const selectedOrderId = ref(null);
const detailCardRef = ref(null);
const loadingProjection = ref(false);
const projectionData = ref(null);
const projectionError = ref(null);
const sendingReminder = ref(false);
const showReminderModal = ref(false);
const reminderTargetInstallment = ref(null);
const planExpanded = ref(false);

// --- Estado de edición inline de cuotas ---
const editingInstallmentId = ref(null);
const editingInstallmentData = ref({});
const isSavingInstallment = ref(false);

// --- Opciones del selector de órdenes ---
const orderOptions = computed(() => {
    if (!props.client.service_orders || props.client.service_orders.length === 0) return [];
    return props.client.service_orders.map(order => ({
        label: `OS #${order.id} - ${order.status} - ${formatCurrency(order.total_amount)}`,
        value: order.id,
    }));
});

// --- Orden seleccionada ---
const selectedOrder = computed(() => {
    if (!selectedOrderId.value || !props.client.service_orders) return null;
    return props.client.service_orders.find(o => o.id === selectedOrderId.value) || null;
});

// --- Pagos (y recepciones pendientes) de la orden seleccionada ---
const orderPayments = computed(() => {
    if (!selectedOrderId.value) return [];

    const payments = (props.client.payments || [])
        .filter(p => String(p.service_order_id) === String(selectedOrderId.value));

    const pendingReceptions = (props.client.pending_payment_receptions || [])
        .filter((reception) => String(reception.service_order_id ?? reception.service_order?.id) === String(selectedOrderId.value))
        .map((reception) => ({
            id: `reception:${reception.id}`,
            is_pending_reception: true,
            reception_id: reception.id,
            service_order_id: reception.service_order_id ?? reception.service_order?.id,
            payment_date: reception.payment_date,
            method: reception.method,
            notes: reception.notes,
            amount: reception.amount,
            interest_amount: 0,
            receipt_url: reception.photo_url || null,
            payment_reception: reception,
        }));

    return [...pendingReceptions, ...payments].sort((a, b) => {
        const dateA = String(a.payment_date || '').split('T')[0];
        const dateB = String(b.payment_date || '').split('T')[0];
        return dateB.localeCompare(dateA);
    });
});

// --- Cargar cuotas desde la BD al seleccionar orden ---
watch(selectedOrderId, async (newId) => {
    if (!newId) {
        projectionData.value = null;
        return;
    }
    loadingProjection.value = true;
    projectionError.value = null;
    projectionData.value = null;

    try {
        const response = await axios.get(route('api.service-orders.installments', newId));
        projectionData.value = response.data;
    } catch (error) {
        projectionError.value = 'No se pudo cargar la proyección de pagos.';
    } finally {
        loadingProjection.value = false;
    }
});

// --- Auto-seleccionar primera orden ---
watch(() => props.client.service_orders, (orders) => {
    if (orders && orders.length > 0 && !selectedOrderId.value) {
        selectedOrderId.value = orders[0].id;
    }
}, { immediate: true });

// --- Seleccionar una orden desde fuera (tarjeta de saldo del cliente) ---
const selectOrder = (orderId) => {
    const id = Number(orderId);
    if (!id) return;
    if (!(props.client.service_orders || []).some(order => order.id === id)) return;

    selectedOrderId.value = id;

    nextTick(() => {
        detailCardRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
};

defineExpose({ selectOrder });

// --- Refrescar proyección ---
const refreshProjection = async () => {
    if (!selectedOrderId.value) return;
    try {
        const response = await axios.get(route('api.service-orders.installments', selectedOrderId.value));
        projectionData.value = response.data;
    } catch (error) {
        // silent
    }
};

// --- Utilidades ---
const formatCurrency = (amount) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(amount || 0);
const formatDate = (dateString) => {
    if (!dateString) return '-';
    // Limpiar la fecha: tomar solo la parte YYYY-MM-DD, ignorar horas
    const clean = String(dateString).trim().split(' ')[0].split('T')[0];
    const d = new Date(clean + 'T12:00:00');
    if (isNaN(d.getTime())) return String(dateString);
    return d.toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
};

const paymentPlanLabel = (method) => {
    const map = {
        'Contado': 'Contado', '3 MSI': '3 Meses', '6 MSI': '6 Meses',
        '9 MSI': '9 Meses', '12 MSI': '12 Meses', 'Personalizado': 'Personalizado'
    };
    return map[method] || method || '-';
};

const statusColorMap = {
    'Cotización': 'default', 'Aceptado': 'info', 'En Proceso': 'warning',
    'Completado': 'success', 'Facturado': 'success', 'Cancelado': 'error'
};

// --- CAMBIO DE ESTATUS DE LA ORDEN (igual que en el show de orden de servicio) ---
const orderStatusOptions = [
    { label: 'Cotización', value: 'Cotización' }, { label: 'Aceptado', value: 'Aceptado' },
    { label: 'En Proceso', value: 'En Proceso' }, { label: 'Completado', value: 'Completado' },
    { label: 'Facturado', value: 'Facturado' }, { label: 'Cancelado', value: 'Cancelado' }
];

const handleOrderStatusUpdate = (newStatus) => {
    if (!hasPermission('service_orders.change_status')) return;
    if (newStatus === selectedOrder.value?.status) return;

    router.patch(route('service-orders.update-status', selectedOrder.value.id), { status: newStatus }, {
        preserveScroll: true,
        onSuccess: () => {
            if (page.props.flash?.error) {
                notification.error({ title: 'Error', content: page.props.flash.error, duration: 5000 });
            } else {
                notification.success({ title: 'Estatus Actualizado', content: `Orden cambió a ${newStatus}`, duration: 3000 });
            }
            emit('refresh');
        },
        onError: () => {
            notification.error({ title: 'Error', content: 'No se pudo actualizar el estatus.', duration: 4000 });
        }
    });
};

// --- Recordatorio (info obtenida del cliente directamente) ---
const canSendReminder = computed(() => {
    const primaryContact = props.client?.contacts?.find(c => c.is_primary) || props.client?.contacts?.[0];
    return {
        email: !!(primaryContact?.email),
        whatsapp: !!(primaryContact?.phone),
    };
});

// Solo la PRÓXIMA cuota pendiente/atrasada (la primera que no esté pagada)
const nextPendingId = computed(() => {
    if (!projectionData.value?.installments?.length) return null;
    // Una cuota está pagada si tiene payment (objeto) O status paid/on_time
    const found = projectionData.value.installments.find(
        inst => !inst.payment && inst.status !== 'paid' && inst.status !== 'on_time'
    );
    return found?.id ?? null;
});

const isNextPending = (inst) => inst?.id === nextPendingId.value;

const installmentBadgeClass = (inst) => {
    if (inst.payment || inst.status === 'paid' || inst.status === 'on_time') return 'bg-emerald-50 text-emerald-600';
    const map = {
        defaulted: 'bg-red-50 text-red-600',
        late: 'bg-amber-50 text-amber-700',
        upcoming: 'bg-blue-100 text-blue-600',
        pending: 'bg-gray-100 text-gray-500',
    };
    return map[inst.status] || 'bg-gray-100 text-gray-500';
};

const installmentDotClass = (inst) => {
    if (isNextPending(inst)) return 'border-blue-600';
    if (inst.status === 'defaulted') return 'border-red-500';
    if (inst.status === 'late') return 'border-amber-500';
    if (inst.payment || inst.status === 'paid' || inst.status === 'on_time') return 'border-emerald-500';
    return 'border-gray-300';
};

const hasLateInstallments = computed(() => {
    if (!projectionData.value?.installments?.length) return false;
    // Solo considerar no pagadas (sin payment object) y con estatus late/defaulted
    return projectionData.value.installments.some(
        inst => !inst.payment && (inst.status === 'late' || inst.status === 'defaulted')
    );
});

// --- SOLO PERMITIR MODIFICAR PLAN SI NO HAY PAGOS REGISTRADOS ---
const canModifyPaymentPlan = computed(() => {
    if (!selectedOrder.value) return false;
    return !selectedOrder.value.total_paid || selectedOrder.value.total_paid <= 0;
});

// Obtener la cuota "nextPending" completa para cálculos
const nextPendingInstallment = computed(() => {
    if (!nextPendingId.value || !projectionData.value?.installments?.length) return null;
    return projectionData.value.installments.find(inst => inst.id === nextPendingId.value) || null;
});

// Solo se permite recordatorio para la primera cuota pendiente/atrasada
const canRemindNext = computed(() => {
    if (!nextPendingInstallment.value) return false;
    return ['pending', 'late', 'defaulted'].includes(nextPendingInstallment.value.status);
});

const openReminderModal = (installment = null) => {
    // Solo permitir recordatorio para la primera cuota pendiente
    const target = installment || nextPendingInstallment.value;
    if (!target) return;
    reminderTargetInstallment.value = target;
    showReminderModal.value = true;
};

// Pagar una cuota proyectada: usa el flujo de recepción y confirmación con firmas
const openPaymentForInstallment = (inst) => {
    // Si hay interés, usar el total con interés; si no, el monto base
    const amount = inst.total_with_interest || inst.amount;
    emit('register-payment', {
        orderId: selectedOrderId.value,
        installmentId: inst.id,
        amount,
        lockAmount: true,
        installmentLabel: inst.label,
        title: `Pagar ${inst.label}`,
    });
};

// --- CONFIRMACIÓN DE PAGOS REALIZADOS ---
const showPaymentConfirmationModal = ref(false);
const confirmationReception = ref(null);
const confirmationPayment = ref(null);

const openPaymentConfirmation = (payment) => {
    confirmationPayment.value = payment;
    confirmationReception.value = payment?.payment_reception || null;
    showPaymentConfirmationModal.value = true;
};

const onPaymentConfirmationUpdated = () => {
    emit('refresh');
};

// Registrar abono (plan personalizado) o liquidar el servicio: mismo flujo de recepción/confirmación
const openGeneralPayment = () => {
    const isPersonalizado = selectedOrder.value?.payment_method === 'Personalizado';

    if (isPersonalizado) {
        emit('register-payment', {
            orderId: selectedOrderId.value,
            amount: orderRemaining.value,
            lockAmount: false,
            title: 'Registrar Abono',
        });
        return;
    }

    emit('register-payment', {
        orderId: selectedOrderId.value,
        amount: orderRemaining.value,
        lockAmount: true,
        liquidate: true,
        title: 'Liquidar Servicio',
    });
};

// --- ACTUALIZAR PLAN DE PAGO ---
const showPaymentMethodModal = ref(false);
const paymentMethodForm = ref({
    payment_method: null,
    down_payment: 0,
    // Plan MSI: día de pago (1-31) y mes de la primera cuota (YYYY-MM)
    payment_day: null,
    first_payment_month: null,
    proof: null,
});
const savingPaymentMethod = ref(false);

const handleProofChange = (options) => {
    paymentMethodForm.value.proof = options.fileList.length > 0 ? options.fileList[0].file : null;
};
const paymentMethodOptions = [
    { label: 'Contado', value: 'Contado' },
    { label: '3 MSI', value: '3 MSI' },
    { label: '6 MSI', value: '6 MSI' },
    { label: '9 MSI', value: '9 MSI' },
    { label: '12 MSI', value: '12 MSI' },
    { label: 'Personalizado', value: 'Personalizado' },
];

const msiPlans = ['3 MSI', '6 MSI', '9 MSI', '12 MSI'];

// ¿El plan elegido es MSI? (solo entonces se piden día de pago y primer mes)
const isMsiPlan = computed(() => msiPlans.includes(paymentMethodForm.value.payment_method));

const paymentDayOptions = Array.from({ length: 31 }, (_, i) => ({ label: `Día ${i + 1}`, value: i + 1 }));

const openPaymentMethodModal = () => {
    // Día/mes vigentes del plan (los calcula el backend a partir de la orden)
    const plan = selectedOrder.value?.payment_plan || {};

    paymentMethodForm.value = {
        payment_method: selectedOrder.value?.payment_method || null,
        // Precargar el anticipo existente para no perderlo al re-guardar el plan
        down_payment: selectedOrder.value?.down_payment ? Number(selectedOrder.value.down_payment) : 0,
        payment_day: plan.payment_day ?? null,
        first_payment_month: plan.first_payment_month ?? null,
        proof: null,
    };
    showPaymentMethodModal.value = true;
};

const savePaymentMethod = async () => {
    if (!paymentMethodForm.value.payment_method) {
        notification.warning({ title: 'Atención', content: 'Selecciona un plan de pago.', duration: 3000 });
        return;
    }
    if (isMsiPlan.value && (!paymentMethodForm.value.payment_day || !paymentMethodForm.value.first_payment_month)) {
        notification.warning({ title: 'Atención', content: 'Indica el día de pago y a partir de qué mes se proyectan las mensualidades.', duration: 4000 });
        return;
    }
    savingPaymentMethod.value = true;
    try {
        // FormData para poder adjuntar el comprobante (multipart)
        const formData = new FormData();
        formData.append('_method', 'PATCH');
        formData.append('payment_method', paymentMethodForm.value.payment_method);
        formData.append('down_payment', paymentMethodForm.value.down_payment || 0);
        if (paymentMethodForm.value.payment_day) {
            formData.append('payment_day', paymentMethodForm.value.payment_day);
        }
        if (paymentMethodForm.value.first_payment_month) {
            formData.append('first_payment_month', paymentMethodForm.value.first_payment_month);
        }
        if (paymentMethodForm.value.proof) {
            formData.append('proof', paymentMethodForm.value.proof);
        }
        await axios.post(route('api.service-orders.update-payment-method', selectedOrderId.value), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        showPaymentMethodModal.value = false;
        notification.success({ title: 'Actualizado', content: 'Plan de pago guardado correctamente.', duration: 3000 });
        emit('refresh');
        await refreshProjection();
    } catch (error) {
        const errors = error.response?.data?.errors;
        const msg = error.response?.data?.error
            || errors?.payment_day?.[0]
            || errors?.first_payment_month?.[0]
            || 'No se pudo actualizar el plan de pago.';
        notification.error({ title: 'Error', content: msg, duration: 4000 });
    } finally {
        savingPaymentMethod.value = false;
    }
};

const sendReminder = async (channel) => {
    sendingReminder.value = true;
    try {
        const payload = {
            channel,
            installment: reminderTargetInstallment.value?.installment ?? null,
        };
        const response = await axios.post(
            route('api.service-orders.send-reminder', selectedOrderId.value),
            payload
        );

        // Si es WhatsApp, abrir la URL
        if (channel === 'whatsapp' && response.data.results?.whatsapp?.url) {
            window.open(response.data.results.whatsapp.url, '_blank');
        }

        if (response.data.success) {
            notification.success({ title: 'Enviado', content: response.data.message, duration: 3000 });
        } else {
            notification.warning({ title: 'Atención', content: response.data.message, duration: 4000 });
        }
        showReminderModal.value = false;
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudo enviar el recordatorio.', duration: 3000 });
    } finally {
        sendingReminder.value = false;
    }
};

// --- Editar un abono registrado: fecha, monto y comprobante (solo rol Admin) ---
const showEditPaymentModal = ref(false);
const editingPayment = ref(null);
const editPaymentDateValue = ref(null);
const editPaymentAmount = ref(null);
const editPaymentNotes = ref(null);
const editPaymentProof = ref(null);
const savingPayment = ref(false);

// Comprobante actual del abono en edición (si ya tiene uno)
const editingPaymentReceiptUrl = computed(() => {
    const row = editingPayment.value;
    if (!row) return null;
    return row.receipt_url || row.media?.[0]?.original_url || null;
});

const openEditPayment = (row) => {
    const dateStr = String(row.payment_date || '').trim().split(' ')[0].split('T')[0];
    const ts = new Date(dateStr + 'T12:00:00').getTime();
    editPaymentDateValue.value = isNaN(ts) ? Date.now() : ts;
    editPaymentAmount.value = parseFloat(row.amount || 0);
    editPaymentNotes.value = row.notes || '';
    editPaymentProof.value = null;
    editingPayment.value = row;
    showEditPaymentModal.value = true;
};

const closeEditPayment = () => {
    if (savingPayment.value) return;
    showEditPaymentModal.value = false;
    resetEditPaymentForm();
};

const resetEditPaymentForm = () => {
    editingPayment.value = null;
    editPaymentDateValue.value = null;
    editPaymentAmount.value = null;
    editPaymentNotes.value = null;
    editPaymentProof.value = null;
};

const handleEditPaymentProofChange = (options) => {
    editPaymentProof.value = options.fileList.length > 0 ? options.fileList[0].file : null;
};

const savePayment = async () => {
    if (!editingPayment.value?.id) return;
    if (!editPaymentAmount.value || editPaymentAmount.value <= 0) {
        notification.warning({ title: 'Atención', content: 'Ingresa un monto válido.', duration: 3000 });
        return;
    }
    savingPayment.value = true;
    try {
        const val = editPaymentDateValue.value;
        const payment_date = typeof val === 'number' ? new Date(val).toISOString().split('T')[0] : val;

        // FormData para poder adjuntar el comprobante (multipart) y enviarlo como PATCH
        const formData = new FormData();
        formData.append('_method', 'PATCH');
        formData.append('payment_date', payment_date);
        formData.append('amount', editPaymentAmount.value);
        formData.append('notes', editPaymentNotes.value ?? '');
        if (editPaymentProof.value) {
            formData.append('proof', editPaymentProof.value);
        }

        await axios.post(route('payments.update', editingPayment.value.id), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        notification.success({ title: 'Actualizado', content: 'Abono actualizado correctamente.', duration: 3000 });
        showEditPaymentModal.value = false;
        resetEditPaymentForm();
        await refreshProjection();
        emit('refresh');
    } catch (error) {
        const errors = error.response?.data?.errors;
        const msg = error.response?.data?.message
            || errors?.proof?.[0]
            || errors?.notes?.[0]
            || errors?.amount?.[0]
            || 'No se pudo actualizar el abono.';
        notification.error({ title: 'Error', content: msg, duration: 4000 });
    } finally {
        savingPayment.value = false;
    }
};

// --- Columnas de pagos realizados ---
const paymentColumns = [
    {
        title: 'Fecha', key: 'payment_date', width: 155,
        render: (row) => h('div', { class: 'flex items-center gap-1.5' }, [
            h('span', { class: 'text-xs' }, formatDate(row.payment_date)),
            canEditPayments.value && !row.is_pending_reception
                ? h(PermissionTooltip, { permission: 'payments.edit', placement: 'top', size: 11 })
                : null,
            canEditPayments.value && !row.is_pending_reception
                ? h(NTooltip, null, {
                    trigger: () => h(NButton, {
                        text: true, size: 'tiny', type: 'primary',
                        onClick: () => openEditPayment(row)
                    }, { icon: () => h(NIcon, null, { default: () => h(CreateOutline) }) }),
                    default: () => 'Editar abono: fecha, monto y comprobante (solo Admin)'
                })
                : null,
        ])
    },
    {
        title: 'Método', key: 'method', width: 120,
        render: (row) => h('span', { class: 'text-xs' }, row.method || '-')
    },
    {
        title: 'Notas', key: 'notes', width: 120,
        render: (row) => h('span', { class: 'text-xs' }, row.notes || '-')
    },
    {
        title: 'Monto', key: 'amount', align: 'right', width: 150,
        render: (row) => {
            const interest = parseFloat(row.interest_amount || 0);
            return h('div', { class: 'text-right' }, [
                h('span', { class: 'font-bold text-emerald-600 text-xs' }, formatCurrency(row.amount)),
                interest > 0
                    ? h('div', { class: 'text-[9px] text-amber-500 font-medium' }, `${formatCurrency(interest)} interés`)
                    : null,
            ]);
        }
    },
    {
        title: 'Comp.',
        key: 'receipt',
        width: 80,
        align: 'center',
        render(row) {
            const url = row.receipt_url || (row.media && row.media[0]?.original_url);
            if (url) {
                return h(NTooltip, null, {
                    trigger: () => h(NButton, {
                        circle: true, size: 'small', quaternary: true, type: 'info',
                        onClick: () => openFileWithRetry(url)
                    }, { icon: () => h(NIcon, null, { default: () => h(DownloadOutline) }) }),
                    default: () => 'Ver Comprobante'
                });
            }
            return null;
        }
    },
    {
        title: 'Estatus',
        key: 'confirmation',
        width: 180,
        align: 'center',
        render(row) {
            const reception = row.payment_reception;

            if (!reception) {
                return h('div', { class: 'flex flex-col items-center gap-1' }, [
                    h(NTag, {
                        type: 'success',
                        size: 'tiny',
                        round: true,
                        bordered: false,
                    }, { default: () => 'Confirmado' }),
                    h(NTooltip, null, {
                        trigger: () => h(NButton, {
                            size: 'small',
                            secondary: true,
                            onClick: (event) => {
                                event.stopPropagation();
                                openPaymentConfirmation(row);
                            },
                        }, {
                            icon: () => h(NIcon, null, { default: () => h(EyeOutline) }),
                            default: () => 'Ver',
                        }),
                        default: () => 'Sin información de confirmación',
                    }),
                ]);
            }

            const isConfirmed = reception.status === 'confirmado';
            const statusLabel = reception.confirmation_status_label
                || (isConfirmed ? 'Confirmado' : 'Pendiente por confirmar');

            return h('div', { class: 'flex flex-col items-center gap-1' }, [
                h(NTag, {
                    type: isConfirmed ? 'success' : 'warning',
                    size: 'tiny',
                    round: true,
                    bordered: false,
                }, { default: () => statusLabel }),
                !isConfirmed && reception.status_label
                    ? h('span', { class: 'text-[10px] text-gray-400' }, reception.status_label)
                    : null,
                h(NButton, {
                    size: 'tiny',
                    secondary: true,
                    type: isConfirmed ? 'default' : 'primary',
                    onClick: (event) => {
                        event.stopPropagation();
                        openPaymentConfirmation(row);
                    },
                }, {
                    icon: () => h(NIcon, null, { default: () => h(EyeOutline) }),
                    default: () => (isConfirmed ? 'Ver' : 'Ver flujo'),
                }),
            ]);
        }
    },
    {
        title: '',
        key: 'actions',
        width: 100,
        align: 'center',
        render(row) {
            const isPendingReception = Boolean(row.is_pending_reception);
            const reception = row.payment_reception;
            const canCancel = Boolean(isPendingReception && reception?.can?.cancel);
            const awaitsConfirmation = isPendingReception
                && ['recibido', 'en_gerencia'].includes(reception?.status);

            if (canCancel) {
                return h('div', { class: 'flex items-center justify-center gap-0.5' }, [
                    h(NTooltip, null, {
                        trigger: () => h(NButton, {
                            circle: true, size: 'small', quaternary: true, type: 'error',
                            onClick: (e) => {
                                e.stopPropagation();
                                openDeletePayment(row);
                            }
                        }, { icon: () => h(NIcon, null, { default: () => h(CloseOutline) }) }),
                        default: () => 'Cancelar abono pendiente por confirmar (No afecta el saldo del cliente)'
                    }),
                ]);
            }

            // Mientras nadie más lo haya confirmado, solo su creador puede cancelarlo.
            if (awaitsConfirmation) return null;

            const canDelete = hasPermission('payments.delete') || hasPermission('payments.edit');
            if (!canDelete) return null;
            return h('div', { class: 'flex items-center justify-center gap-0.5' }, [
                h(PermissionTooltip, { permission: 'payments.delete', placement: 'left', size: 11 }),
                h(NTooltip, null, {
                    trigger: () => h(NButton, {
                        circle: true, size: 'small', quaternary: true, type: 'error',
                        onClick: (e) => {
                            e.stopPropagation();
                            openDeletePayment(row);
                        }
                    }, { icon: () => h(NIcon, null, { default: () => h(TrashOutline) }) }),
                    default: () => isPendingReception
                        ? 'Eliminar abono pendiente por confirmar (no afecta el saldo)'
                        : 'Eliminar abono (quita el registro y su comprobante)'
                }),
            ]);
        }
    },
];

// --- Calcular totales ---
// El interés moratorio se registra aparte (interest_amount) y NO descuenta el saldo.
// Las recepciones pendientes de confirmación no cuentan para los totales todavía.
const orderTotalPaid = computed(() => {
    return orderPayments.value
        .filter((p) => !p.is_pending_reception)
        .reduce((sum, p) => sum + parseFloat(p.amount || 0) - parseFloat(p.interest_amount || 0), 0);
});

const pendingReceptionCount = computed(() => {
    return orderPayments.value.filter((p) => p.is_pending_reception).length;
});

const orderInterestCollected = computed(() => {
    return orderPayments.value
        .filter((p) => !p.is_pending_reception)
        .reduce((sum, p) => sum + parseFloat(p.interest_amount || 0), 0);
});

const orderRemaining = computed(() => {
    if (!selectedOrder.value) return 0;
    return Math.max(0, parseFloat(selectedOrder.value.total_amount || 0) - orderTotalPaid.value);
});

// --- Validación de montos proyectados (solo cuotas pendientes) vs saldo ---
const totalProjectedPending = computed(() => {
    if (!projectionData.value?.installments?.length) return 0;
    return projectionData.value.installments
        .filter(inst => !inst.payment && inst.status !== 'paid' && inst.status !== 'on_time')
        .reduce((sum, inst) => sum + parseFloat(inst.amount || 0), 0);
});

const totalInterest = computed(() => {
    if (!projectionData.value?.installments?.length) return 0;
    return projectionData.value.installments
        .filter(inst => !inst.payment && inst.status !== 'paid' && inst.status !== 'on_time')
        .reduce((sum, inst) => sum + parseFloat(inst.interest || 0), 0);
});

const totalProjectedWithInterest = computed(() => {
    return totalProjectedPending.value + totalInterest.value;
});

// --- INLINE EDIT: PRECIO DE MANTENIMIENTO POR MÓDULO ---
const isEditingPrice = ref(false);
const editingPrice = ref(null);
const isSavingPrice = ref(false);

const startEditPrice = () => {
    editingPrice.value = selectedOrder.value?.price_per_module || null;
    isEditingPrice.value = true;
};

const cancelEditPrice = () => {
    isEditingPrice.value = false;
    editingPrice.value = selectedOrder.value?.price_per_module || null;
};

const savePrice = async () => {
    isSavingPrice.value = true;
    try {
        await axios.patch(
            route('api.service-orders.update-maintenance-price', selectedOrderId.value),
            { price_per_module: editingPrice.value }
        );
        isEditingPrice.value = false;
        notification.success({ title: 'Actualizado', content: 'Precio de mantenimiento guardado.', duration: 3000 });
        emit('refresh');
    } catch (error) {
        notification.error({ title: 'Error', content: 'No se pudo guardar el precio.', duration: 3000 });
    } finally {
        isSavingPrice.value = false;
    }
};

// --- INLINE EDIT: CUOTAS (fecha, monto, descripción) ---
const startEditInstallment = (inst) => {
    if (inst.payment || inst.status === 'paid' || inst.status === 'on_time') {
        notification.warning({ title: 'Atención', content: 'No se puede editar una cuota ya pagada.', duration: 3000 });
        return;
    }
    editingInstallmentId.value = inst.id;
    // NDatePicker usa timestamp (ms); convertir string a timestamp
    const ts = new Date(inst.projected_date + 'T12:00:00').getTime();
    editingInstallmentData.value = {
        projected_date: isNaN(ts) ? Date.now() : ts,
        amount: inst.amount,
        label: inst.label,
    };
};

const cancelEditInstallment = () => {
    editingInstallmentId.value = null;
    editingInstallmentData.value = {};
};

const saveInstallment = async () => {
    if (!editingInstallmentId.value) return;
    isSavingInstallment.value = true;
    try {
        // Convertir timestamp de NDatePicker a string YYYY-MM-DD
        const dateVal = editingInstallmentData.value.projected_date;
        const projectedDate = typeof dateVal === 'number'
            ? new Date(dateVal).toISOString().split('T')[0]
            : dateVal;
        await axios.patch(route('api.installments.update', editingInstallmentId.value), {
            projected_date: projectedDate,
            amount: editingInstallmentData.value.amount,
            label: editingInstallmentData.value.label,
        });
        notification.success({ title: 'Actualizado', content: 'Cuota actualizada correctamente.', duration: 3000 });
        editingInstallmentId.value = null;
        await refreshProjection();
    } catch (error) {
        const msg = error.response?.data?.error || 'No se pudo actualizar la cuota.';
        notification.error({ title: 'Error', content: msg, duration: 4000 });
    } finally {
        isSavingInstallment.value = false;
    }
};

// --- ELIMINAR PROYECCIÓN DE PAGO (solo Personalizado y sin pago) ---
const handleDeleteInstallment = (inst) => {
    dialog.warning({
        title: 'Eliminar Proyección',
        content: `¿Estás seguro de eliminar "${inst.label}" (${formatCurrency(inst.amount)}) del ${formatDate(inst.projected_date)}? Esta acción no se puede deshacer.`,
        positiveText: 'Eliminar',
        negativeText: 'Cancelar',
        onPositiveClick: async () => {
            try {
                await axios.delete(route('api.installments.destroy', inst.id));
                notification.success({ title: 'Eliminado', content: 'Proyección eliminada correctamente.', duration: 3000 });
                await refreshProjection();
                emit('refresh');
            } catch (error) {
                const msg = error.response?.data?.error || 'No se pudo eliminar la proyección.';
                notification.error({ title: 'Error', content: msg, duration: 4000 });
            }
        }
    });
};

// --- TOGGLE DE INTERÉS MORATORIO (solo Personalizado y sin pago) ---
const togglingInterestId = ref(null);

const toggleApplyInterest = async (inst, value) => {
    togglingInterestId.value = inst.id;
    try {
        await axios.patch(route('api.installments.update', inst.id), { apply_interest: value });
        notification.success({ title: 'Actualizado', content: value ? 'Se cargará interés moratorio en esta cuota.' : 'Interés moratorio desactivado para esta cuota.', duration: 3000 });
        await refreshProjection();
    } catch (error) {
        const msg = error.response?.data?.error || 'No se pudo actualizar la opción de interés.';
        notification.error({ title: 'Error', content: msg, duration: 4000 });
    } finally {
        togglingInterestId.value = null;
    }
};

// --- ELIMINAR UN ABONO REGISTRADO (con modal de confirmación) ---
// Solo usuarios con permiso "payments.delete". Elimina el abono + su comprobante
// y devuelve las cuotas vinculadas a estado pendiente (para volver a cargar el pago).
const paymentToDelete = ref(null);
const showDeleteModal = ref(false);
const deletingPayment = ref(false);

const isCancelPendingAction = computed(() => Boolean(
    paymentToDelete.value?.is_pending_reception
    && paymentToDelete.value?.payment_reception?.can?.cancel
));

const deletePaymentLabel = (payment) => {
    const amount = payment?.amount || payment?.paid_amount || 0;
    const date = payment?.payment_date || payment?.date || null;
    return { amount: formatCurrency(amount), date: date ? formatDate(date) : '-' };
};

const openDeletePayment = (payment) => {
    if (!payment || !payment.id) return;
    paymentToDelete.value = payment;
    showDeleteModal.value = true;
};

const confirmDeletePayment = () => {
    if (!paymentToDelete.value) return;

    const row = paymentToDelete.value;
    const isPendingReception = Boolean(row.is_pending_reception);
    const isCancelAction = isCancelPendingAction.value;
    const deleteUrl = isCancelAction
        ? route('payment-receptions.cancel', row.reception_id)
        : (isPendingReception
            ? route('payment-receptions.destroy', row.reception_id)
            : route('payments.destroy', row.id));

    deletingPayment.value = true;
    router.delete(deleteUrl, {
        preserveScroll: true,
        onSuccess: () => {
            notification.success({
                title: isCancelAction ? 'Abono cancelado' : 'Eliminado',
                content: isCancelAction
                    ? 'El abono pendiente por confirmar fue cancelado junto con sus firmas y foto. No afectó el saldo del cliente.'
                    : (isPendingReception
                        ? 'La recepción y sus firmas fueron eliminadas. Podrás registrar el pago nuevamente.'
                        : 'El abono, su comprobante y su confirmación fueron eliminados. La cuota vinculada volvió a quedar pendiente y podrás registrar el pago nuevamente.'),
                duration: 4000,
            });
            showDeleteModal.value = false;
            paymentToDelete.value = null;
            refreshProjection();
            emit('refresh');
        },
        onError: (errors) => {
            const msg = errors?.cancel
                || errors?.delete
                || 'No se pudo eliminar el pago. Verifica que tengas permiso payments.delete.';
            notification.error({ title: 'Error', content: msg, duration: 4000 });
        },
        onFinish: () => {
            deletingPayment.value = false;
        }
    });
};

const closeDeleteModal = () => {
    if (deletingPayment.value) return;
    showDeleteModal.value = false;
    paymentToDelete.value = null;
};

// --- MODAL: AGREGAR PROYECCIÓN DE PAGO (Personalizado) ---
const showAddProjectionModal = ref(false);
const projectionForm = ref({
    projected_date: new Date().toISOString().split('T')[0],
    amount: null,
    label: '',
    apply_interest: true,
});
const savingProjection = ref(false);

const openAddProjectionModal = () => {
    projectionForm.value = {
        projected_date: new Date().toISOString().split('T')[0],
        amount: null,
        label: '',
        apply_interest: true,
    };
    showAddProjectionModal.value = true;
};

const saveProjection = async () => {
    if (!projectionForm.value.amount || projectionForm.value.amount <= 0) {
        notification.warning({ title: 'Atención', content: 'Ingresa un monto válido.', duration: 3000 });
        return;
    }
    if (!projectionForm.value.projected_date) {
        notification.warning({ title: 'Atención', content: 'Selecciona una fecha.', duration: 3000 });
        return;
    }

    savingProjection.value = true;
    try {
        const payload = {
            projected_date: projectionForm.value.projected_date,
            amount: projectionForm.value.amount,
            label: projectionForm.value.label || null,
            apply_interest: projectionForm.value.apply_interest,
        };
        await axios.post(route('api.service-orders.store-installment', selectedOrderId.value), payload);
        notification.success({ title: 'Agregado', content: 'Proyección de pago registrada.', duration: 3000 });
        showAddProjectionModal.value = false;
        await refreshProjection();
    } catch (error) {
        const msg = error.response?.data?.error || 'No se pudo agregar la proyección.';
        notification.error({ title: 'Error', content: msg, duration: 4000 });
    } finally {
        savingProjection.value = false;
    }
};
</script>

<template>
    <div ref="detailCardRef" class="space-y-5">
        <!-- TARJETA: DETALLE DE SERVICIO -->
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-6">
        <!-- ENCABEZADO: SELECTOR DE ORDEN + BOTÓN NUEVA ORDEN -->
        <div class="mb-4">
            <h3 class="text-base font-bold text-gray-900 mb-2">Detalle de Servicio</h3>
            <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                <n-select
                    v-model:value="selectedOrderId"
                    :options="orderOptions"
                    placeholder="Selecciona una orden de servicio..."
                    filterable
                    :loading="loadingProjection"
                    :disabled="!orderOptions.length"
                    class="w-full sm:max-w-md"
                />
                <div class="sm:ml-auto flex items-center gap-1.5 flex-wrap">
                    <!-- <n-button
                        type="primary" secondary size="small"
                        :disabled="!selectedOrder"
                        @click="emit('register-payment', selectedOrderId)"
                    >
                        <template #icon><n-icon><CashOutline /></n-icon></template>
                        Registrar pago
                    </n-button> -->
                    <PermissionTooltip permission="service_orders.create" placement="bottom" :size="12" />
                    <n-button
                        v-if="hasPermission('service_orders.create')"
                        type="primary" size="small"
                        @click="router.visit(route('service-orders.create', { client_id: client.id }))"
                        class="w-full sm:w-auto"
                    >
                        <template #icon><n-icon><AddOutline /></n-icon></template>
                        Nueva Orden
                    </n-button>
                </div>
            </div>
        </div>

        <!-- SIN ÓRDENES -->
        <n-empty v-if="!orderOptions.length" description="Este cliente aún no tiene órdenes de servicio." class="py-8" />

        <template v-else>
            <!-- CARGA -->
            <div v-if="loadingProjection" class="py-12 flex justify-center">
                <n-spin size="medium" />
            </div>

            <template v-else-if="selectedOrder">
                <!-- TARJETA RESUMEN DE LA ORDEN -->
                <div class="rounded-xl border p-4"
                    :class="orderRemaining <= 1 ? 'bg-emerald-50/80 border-emerald-300' : 'bg-gray-50/60 border-gray-200'">
                    <!-- BANNER DE PAGADO -->
                    <div v-if="orderRemaining <= 1"
                        class="flex items-center gap-2 bg-emerald-100 text-emerald-800 px-4 py-2 rounded-lg mb-3">
                        <n-icon size="22" class="text-emerald-600"><CheckmarkCircleOutline /></n-icon>
                        <span class="font-bold text-sm">Servicio completamente pagado</span>
                        <n-tag type="success" size="tiny" round :bordered="false">Al corriente</n-tag>
                    </div>

                    <!-- AVISO: ORDEN EN COTIZACIÓN NO CUENTA PARA EL BALANCE -->
                    <n-alert v-if="selectedOrder.status === 'Cotización'" type="warning" :bordered="false" class="mb-3">
                        <template #icon><n-icon><AlertCircleOutline /></n-icon></template>
                        Esta orden está en estatus <strong>Cotización</strong> y no se toma en cuenta para el balance del cliente.
                    </n-alert>

                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <div class="text-[11px] text-gray-500 mb-1.5">Estado</div>
                            <div class="flex items-center gap-1">
                                <n-popselect
                                    v-if="hasPermission('service_orders.change_status')"
                                    :options="orderStatusOptions"
                                    :value="selectedOrder.status"
                                    @update:value="handleOrderStatusUpdate"
                                    trigger="click"
                                >
                                    <n-tag :type="statusColorMap[selectedOrder.status] || 'default'" size="small" round :bordered="false" class="cursor-pointer hover:opacity-80">
                                        {{ selectedOrder.status }} <n-icon class="ml-1"><ChevronDownOutline /></n-icon>
                                    </n-tag>
                                </n-popselect>
                                <n-tag v-else :type="statusColorMap[selectedOrder.status] || 'default'" size="small" round :bordered="false">
                                    {{ selectedOrder.status }}
                                </n-tag>
                                <PermissionTooltip permission="service_orders.change_status" placement="top" :size="11" />
                            </div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500 mb-1.5">Plan de Pago</div>
                            <div v-if="selectedOrder.payment_method" class="flex items-center gap-1 flex-wrap">
                                <n-tag type="info" size="small" round :bordered="false">
                                    {{ paymentPlanLabel(selectedOrder.payment_method) }}
                                </n-tag>
                                <n-button
                                    v-if="canModifyPaymentPlan"
                                    size="tiny" text type="warning"
                                    @click="openPaymentMethodModal"
                                >
                                    Editar
                                </n-button>
                            </div>
                            <n-button
                                v-else-if="canModifyPaymentPlan"
                                size="tiny" text type="warning"
                                @click="openPaymentMethodModal"
                            >
                                Agregar plan de pago
                            </n-button>
                            <span v-else class="text-xs text-gray-400 italic">Sin plan</span>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500 mb-1.5">Total</div>
                            <div class="text-lg sm:text-xl font-bold text-gray-900 leading-tight">{{ formatCurrency(selectedOrder.total_amount) }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500 mb-1.5">Saldo Pendiente</div>
                            <div class="flex items-center gap-1.5">
                                <span class="text-lg sm:text-xl font-bold leading-tight" :class="orderRemaining > 1 ? 'text-red-600' : 'text-emerald-600'">
                                    {{ formatCurrency(orderRemaining) }}
                                </span>
                                <n-icon v-if="orderRemaining <= 1" size="18" class="text-emerald-500">
                                    <CheckmarkCircleOutline />
                                </n-icon>
                            </div>
                        </div>
                    </div>

                    <!-- Datos adicionales -->
                    <div v-if="selectedOrder.price_per_module || selectedOrder.system_type || selectedOrder.service_number"
                        class="mt-4 pt-4 border-t border-gray-200 grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div v-if="selectedOrder.service_number">
                            <div class="text-[11px] text-gray-500 mb-1">Nº Servicio</div>
                            <div class="text-sm font-medium text-gray-800">{{ selectedOrder.service_number }}</div>
                        </div>
                        <div v-if="selectedOrder.system_type">
                            <div class="text-[11px] text-gray-500 mb-1">Tipo de Sistema</div>
                            <div class="text-sm font-medium text-gray-800">{{ selectedOrder.system_type }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500 mb-1">Precio Mantenimiento / Módulo</div>
                            <div v-if="!isEditingPrice" class="flex items-center gap-1">
                                <span class="text-sm font-medium text-gray-800">{{ selectedOrder.price_per_module ? formatCurrency(selectedOrder.price_per_module) : '—' }}</span>
                                <n-button size="tiny" text type="primary" @click="startEditPrice">
                                    <template #icon><n-icon><CreateOutline /></n-icon></template>
                                </n-button>
                            </div>
                            <div v-else class="flex items-center gap-1">
                                <n-input-number
                                    v-model:value="editingPrice"
                                    :min="0"
                                    :precision="2"
                                    size="tiny"
                                    placeholder="0.00"
                                    class="w-24"
                                >
                                    <template #prefix>$</template>
                                </n-input-number>
                                <n-button size="tiny" type="primary" @click="savePrice" :loading="isSavingPrice">
                                    <template #icon><n-icon><SaveOutline /></n-icon></template>
                                </n-button>
                                <n-button size="tiny" @click="cancelEditPrice">X</n-button>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 pt-4 border-t border-gray-200 flex gap-2 flex-wrap">
                        <n-button size="small" @click="router.visit(route('service-orders.show', selectedOrder.id))">
                            <template #icon><n-icon><EyeOutline /></n-icon></template>
                            Ver Orden Completa
                        </n-button>
                        <div class="flex items-center gap-1">
                            <PermissionTooltip permission="collection.create" placement="top" :size="11" />
                            <n-button v-if="hasPermission('collection.create') && orderRemaining > 1"
                                size="small" type="success" secondary
                                @click="openGeneralPayment()">
                                <template #icon><n-icon><CashOutline /></n-icon></template>
                                {{ selectedOrder.payment_method === 'Personalizado' ? 'Registrar Abono' : 'Liquidar Servicio' }}
                            </n-button>
                        </div>
                    </div>
                </div>

                <!-- PLAN DE PAGOS (PROYECCIÓN) - COLAPSABLE -->
                <div class="mt-4 bg-white rounded-xl border border-gray-200 overflow-hidden">
                    <!-- Encabezado -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-4 sm:px-5 py-3.5 cursor-pointer select-none"
                        @click="planExpanded = !planExpanded">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <n-icon size="18" class="text-gray-600 mt-0.5"><CalendarOutline /></n-icon>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="text-sm sm:text-[15px] font-bold text-gray-900">Plan de Pagos</span>
                                    <n-icon size="15" class="text-gray-500 transition-transform" :class="planExpanded ? 'rotate-180' : ''">
                                        <ChevronDownOutline />
                                    </n-icon>
                                    <n-badge v-if="hasLateInstallments" dot type="error" />
                                </div>
                                <div v-if="!planExpanded && projectionData?.installments?.length" class="text-[11px] text-gray-500 mt-0.5">
                                    {{ projectionData.installments.length }} cuotas — Clic para desplegar el plan completo
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap" @click.stop>
                            <span v-if="planExpanded && projectionData?.installments?.length"
                                class="inline-flex items-center rounded-full px-3 py-1 text-[11px] font-semibold"
                                :class="totalInterest > 0 ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-700'">
                                Total cuotas pendientes: {{ formatCurrency(totalProjectedWithInterest) }}
                            </span>
                            <span v-if="planExpanded && totalInterest > 0" class="text-[10px] text-red-500 bg-red-50 px-2 py-0.5 rounded-full font-medium">
                                +{{ formatCurrency(totalInterest) }} interés
                            </span>
                            <span v-if="planExpanded && Math.abs(totalProjectedPending - orderRemaining) >= 1" class="text-[10px] text-amber-600 bg-amber-50 px-2 py-0.5 rounded-full font-medium">
                                Saldo: {{ formatCurrency(orderRemaining) }}
                            </span>
                            <n-tag v-if="orderRemaining <= 1" type="success" size="tiny" round :bordered="false">
                                <template #icon><n-icon size="12"><CheckmarkCircleOutline /></n-icon></template>
                                Todo pagado
                            </n-tag>
                            <n-button
                                v-if="canRemindNext && (canSendReminder.email || canSendReminder.whatsapp)"
                                size="tiny" type="warning" secondary round
                                @click="openReminderModal()"
                            >
                                <template #icon><n-icon><SendOutline /></n-icon></template>
                                Recordar pago
                            </n-button>
                        </div>
                    </div>

                    <!-- Contenido desplegable -->
                    <div v-if="planExpanded" class="px-4 sm:px-5 pb-4 sm:pb-5 pt-4 border-t border-gray-100">
                        <!-- Proyección Personalizado: proyecciones manuales -->
                        <div v-if="selectedOrder.payment_method === 'Personalizado'" class="mb-4">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 bg-blue-50/70 border border-blue-100 rounded-xl px-3 py-2.5">
                                <span class="text-xs text-gray-600">
                                    Plan de pago <strong>personalizado</strong>. Puedes registrar proyecciones de pago manualmente.
                                </span>
                                <div class="flex items-center gap-1">
                                    <PermissionTooltip permission="collection.create" placement="top" :size="11" />
                                    <n-button
                                        v-if="hasPermission('collection.create') && orderRemaining > 1"
                                        size="tiny" secondary type="primary" round
                                        @click="openAddProjectionModal"
                                    >
                                        <template #icon><n-icon><AddOutline /></n-icon></template>
                                        Agregar proyección de pago
                                    </n-button>
                                </div>
                            </div>
                        </div>

                        <!-- Lista de cuotas -->
                        <div v-if="projectionData?.installments?.length" class="space-y-3">
                            <div v-for="inst in projectionData.installments" :key="inst.installment" class="relative flex gap-2 sm:gap-3">
                                <!-- Línea de tiempo -->
                                <div class="relative flex flex-col items-center pt-5 flex-shrink-0 w-4">
                                    <span class="w-3.5 h-3.5 rounded-full border-2 bg-white z-10 relative"
                                        :class="[installmentDotClass(inst), isNextPending(inst) ? 'ring-4 ring-blue-100' : '']"></span>
                                    <span v-if="inst.installment !== projectionData.installments.length"
                                        class="absolute top-9 -bottom-3 w-px bg-gray-200"></span>
                                </div>

                                <!-- Tarjeta de la cuota -->
                                <div class="flex-1 min-w-0 rounded-xl border p-3 sm:px-4 sm:py-3.5"
                                    :class="isNextPending(inst) ? 'border-blue-200 bg-blue-50/60' : 'border-gray-200 bg-white'">
                                    <!-- MODO EDICIÓN (requiere payments.edit) -->
                                    <template v-if="editingInstallmentId === inst.id && hasPermission('payments.edit')">
                                        <div class="space-y-2 text-sm">
                                            <div class="flex items-center gap-2">
                                                <span class="text-gray-500 w-24">Fecha:</span>
                                                <n-date-picker
                                                    v-model:value="editingInstallmentData.projected_date"
                                                    type="date"
                                                    size="small"
                                                    class="w-36"
                                                />
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-gray-500 w-24">Monto:</span>
                                                <n-input-number
                                                    v-model:value="editingInstallmentData.amount"
                                                    :min="0"
                                                    :precision="2"
                                                    size="tiny"
                                                    class="w-32"
                                                >
                                                    <template #prefix>$</template>
                                                </n-input-number>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-gray-500 w-24">Descripción:</span>
                                                <n-input
                                                    v-model:value="editingInstallmentData.label"
                                                    size="tiny"
                                                    class="flex-1"
                                                    placeholder="Ej: Segunda quincena de julio"
                                                    :maxlength="255"
                                                />
                                            </div>
                                            <div class="flex items-center gap-1 mt-2">
                                                <n-button size="tiny" type="primary" @click="saveInstallment" :loading="isSavingInstallment">
                                                    <template #icon><n-icon><SaveOutline /></n-icon></template> Guardar
                                                </n-button>
                                                <n-button size="tiny" @click="cancelEditInstallment">
                                                    <template #icon><n-icon><CloseOutline /></n-icon></template> Cancelar
                                                </n-button>
                                            </div>
                                        </div>
                                    </template>

                                    <!-- MODO VISUALIZACIÓN -->
                                    <template v-else>
                                        <div class="flex flex-col lg:flex-row lg:items-center gap-3 lg:gap-5">
                                            <!-- Info de la cuota -->
                                            <div class="flex-1 min-w-0">
                                                <div class="flex items-center gap-2 flex-wrap">
                                                    <span class="text-sm font-bold text-gray-900">{{ inst.label }}</span>
                                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                                        :class="installmentBadgeClass(inst)">
                                                        {{ inst.payment || inst.status === 'paid' || inst.status === 'on_time' ? 'Pagado' : inst.status_label }}
                                                    </span>
                                                    <PermissionTooltip permission="payments.edit" placement="top" :size="10" />
                                                    <n-button
                                                        v-if="!inst.payment && inst.status !== 'paid' && inst.status !== 'on_time' && hasPermission('payments.edit')"
                                                        size="tiny" text type="primary"
                                                        @click="startEditInstallment(inst)"
                                                    >
                                                        <template #icon><n-icon size="14"><PencilOutline /></n-icon></template>
                                                    </n-button>
                                                    <n-button
                                                        v-if="selectedOrder.payment_method === 'Personalizado' && !inst.payment && inst.status !== 'paid' && inst.status !== 'on_time' && hasPermission('payments.edit')"
                                                        size="tiny" text type="error"
                                                        @click="handleDeleteInstallment(inst)"
                                                    >
                                                        <template #icon><n-icon size="14"><TrashOutline /></n-icon></template>
                                                    </n-button>
                                                </div>

                                                <!-- Subtítulo de estatus / pago -->
                                                <template v-if="inst.payment">
                                                    <div class="text-xs text-emerald-600 mt-1">
                                                        Pagado: {{ formatCurrency(inst.payment.amount) }} — {{ formatDate(inst.payment.date) }}
                                                    </div>
                                                    <div v-if="inst.payment.interest > 0" class="text-[11px] text-amber-600 mt-0.5">
                                                        Incluye {{ formatCurrency(inst.payment.interest) }} de interés (no descuenta saldo)
                                                    </div>
                                                    <div class="text-[11px] mt-0.5" :class="inst.status === 'on_time' ? 'text-emerald-500' : inst.status === 'late' ? 'text-amber-500' : 'text-red-500'">
                                                        {{ inst.payment.days_diff }} día(s) {{ inst.payment.days_diff >= 0 ? 'después' : 'antes' }} de la fecha proyectada
                                                    </div>
                                                </template>
                                                <template v-else>
                                                    <div class="text-xs mt-1" :class="inst.status === 'defaulted' ? 'text-red-500 font-bold' : inst.status === 'late' ? 'text-amber-600' : 'text-gray-500'">
                                                        <template v-if="isNextPending(inst)">
                                                            Sin pago registrado
                                                            <span v-if="inst.days_since_projected > 0">— {{ inst.days_since_projected }} día(s) de retraso</span>
                                                        </template>
                                                        <template v-else-if="inst.status === 'upcoming'">
                                                            Próxima cuota — aún no vence
                                                        </template>
                                                        <template v-else>
                                                            Pendiente
                                                        </template>
                                                    </div>
                                                </template>
                                            </div>

                                            <!-- Datos y acciones -->
                                            <div class="flex items-center justify-between sm:justify-start gap-4 sm:gap-6 flex-wrap lg:flex-nowrap flex-shrink-0">
                                                <div>
                                                    <div class="text-[11px] text-gray-500 mb-0.5">Fecha proyectada</div>
                                                    <div class="text-sm font-bold text-gray-900 whitespace-nowrap">{{ formatDate(inst.projected_date) }}</div>
                                                </div>
                                                <div>
                                                    <div class="text-[11px] text-gray-500 mb-0.5">Monto</div>
                                                    <div class="text-sm font-bold text-gray-900 whitespace-nowrap">{{ formatCurrency(inst.amount) }}</div>
                                                    <div v-if="inst.interest > 0" class="text-[10px] text-red-500 font-semibold mt-0.5 whitespace-nowrap"
                                                        :title="(inst.interest_days || inst.days_late || 0) + ' día(s) · 10% mensual compuesto diario'">
                                                        + {{ formatCurrency(inst.interest) }} interés
                                                    </div>
                                                    <div v-if="inst.interest > 0" class="text-[10px] text-red-600 font-bold mt-0.5 whitespace-nowrap">
                                                        Total: {{ formatCurrency(inst.total_with_interest) }}
                                                    </div>
                                                </div>

                                                <!-- Toggle de interés moratorio (cuotas sin pago) -->
                                                <div v-if="!inst.payment && inst.status !== 'paid' && inst.status !== 'on_time'" class="flex flex-col">
                                                    <div class="text-[11px] text-gray-500 mb-1 flex items-center gap-1">
                                                        Cargar interés moratorio
                                                        <PermissionTooltip permission="payments.edit" placement="top" :size="10" />
                                                    </div>
                                                    <n-switch
                                                        v-if="hasPermission('payments.edit')"
                                                        :value="inst.apply_interest !== false"
                                                        size="small"
                                                        :loading="togglingInterestId === inst.id"
                                                        @update:value="toggleApplyInterest(inst, $event)"
                                                    />
                                                    <span v-else class="text-xs text-gray-500">{{ inst.apply_interest !== false ? 'Sí' : 'No' }}</span>
                                                </div>

                                                <!-- Acciones -->
                                                <div class="flex items-center gap-1.5">
                                                    <template v-if="!inst.payment && isNextPending(inst)">
                                                        <PermissionTooltip permission="collection.create" placement="top" :size="10" />
                                                        <n-button
                                                            v-if="hasPermission('collection.create')"
                                                            type="primary" size="small"
                                                            @click="openPaymentForInstallment(inst)"
                                                        >
                                                            <template #icon><n-icon><WalletOutline /></n-icon></template>
                                                            Pagar con comprobante
                                                        </n-button>
                                                        <n-button
                                                            v-if="inst.status === 'late' || inst.status === 'defaulted'"
                                                            size="small" quaternary type="warning"
                                                            @click="openReminderModal(inst)"
                                                        >
                                                            <template #icon><n-icon><SendOutline /></n-icon></template>
                                                            Recordar
                                                        </n-button>
                                                    </template>
                                                    <template v-else-if="inst.payment && (hasPermission('payments.delete') || hasPermission('payments.edit'))">
                                                        <PermissionTooltip permission="payments.delete" placement="top" :size="10" />
                                                        <n-button size="small" quaternary type="error" @click="openDeletePayment(inst.payment)">
                                                            <template #icon><n-icon><TrashOutline /></n-icon></template>
                                                            Eliminar pago
                                                        </n-button>
                                                    </template>
                                                    <span v-else-if="!inst.payment && inst.apply_interest === false && (inst.status === 'late' || inst.status === 'defaulted')" class="text-[10px] text-gray-400">
                                                        Interés desactivado
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Pagos no emparejados -->
                        <n-alert v-if="projectionData?.unmatched_payments?.length" type="warning" :bordered="false" class="mt-4">
                            <template #header>Pagos adicionales no programados</template>
                            <div v-for="up in projectionData.unmatched_payments" :key="up.id" class="text-xs mt-1">
                                {{ formatCurrency(up.amount) }} — {{ formatDate(up.date) }} ({{ up.method }})
                            </div>
                        </n-alert>
                    </div>
                </div>
            </template>
        </template>
        </div>

        <template v-if="orderOptions.length && !loadingProjection && selectedOrder">
            <!-- PAGOS REALIZADOS (TABLA) -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-5">
                <div class="flex items-center justify-between gap-2 mb-3 flex-wrap">
                    <h4 class="text-sm sm:text-base font-bold text-gray-900">Pagos Realizados</h4>
                    <div class="flex items-center gap-2 flex-wrap">
                        <span v-if="orderInterestCollected > 0"
                            class="inline-flex items-center rounded-full bg-amber-50 px-3 py-1 text-[11px] font-semibold text-amber-700">
                            Intereses cobrados: {{ formatCurrency(orderInterestCollected) }}
                        </span>
                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-semibold text-emerald-700">
                            Total pagado: {{ formatCurrency(orderTotalPaid) }}
                        </span>
                    </div>
                </div>

                <n-alert v-if="pendingReceptionCount > 0" type="warning" :bordered="false" class="mb-3">
                    <template #icon><n-icon><AlertCircleOutline /></n-icon></template>
                    Hay {{ pendingReceptionCount }} abono(s) con estatus <strong>Pendiente por confirmar</strong>.
                    No se reflejan en el saldo del cliente hasta que se confirme el flujo de pagos (Gerencia / Dirección General).
                </n-alert>

                <div class="-mx-2 sm:mx-0 overflow-x-auto">
                    <div class="min-w-[620px] sm:min-w-full">
                        <n-data-table
                            v-if="orderPayments.length"
                            :columns="paymentColumns"
                            :data="orderPayments"
                            :bordered="false"
                            size="small"
                            :pagination="{ pageSize: 10 }"
                        />
                        <n-empty v-else description="Sin pagos registrados para esta orden" class="py-4" />
                    </div>
                </div>
            </div>
        </template>

        <!-- MODAL DE RECORDATORIO (solo próxima cuota pendiente) -->
        <n-modal v-model:show="showReminderModal" :mask-closable="true">
            <n-card
                style="width: 450px; border-radius: 0.75rem;"
                title="Enviar Recordatorio de Pago"
                :bordered="false"
                size="small"
            >
                <n-alert type="warning" :bordered="false" class="mb-4">
                    <template v-if="reminderTargetInstallment">
                        Recordatorio para: <strong>{{ reminderTargetInstallment.label }}</strong><br/>
                        Fecha esperada: {{ formatDate(reminderTargetInstallment.projected_date) }}<br/>
                        Monto: {{ formatCurrency(reminderTargetInstallment.amount) }}
                        <template v-if="reminderTargetInstallment.interest > 0">
                            <br/><span class="text-red-600 font-bold">+ Interés: {{ formatCurrency(reminderTargetInstallment.interest) }} ({{ reminderTargetInstallment.interest_days || reminderTargetInstallment.days_late || 0 }} día(s), 10% mensual compuesto diario)</span>
                            <br/><span class="text-red-700 font-black">Total a pagar: {{ formatCurrency(reminderTargetInstallment.total_with_interest) }}</span>
                        </template>
                    </template>
                </n-alert>

                <p class="text-sm text-gray-600 mb-4">
                    Selecciona el canal de comunicación:
                </p>

                <n-space vertical :size="12">
                    <n-button
                        block
                        :type="canSendReminder.email ? 'info' : 'default'"
                        :disabled="!canSendReminder.email || sendingReminder"
                        :loading="sendingReminder"
                        @click="sendReminder('email')"
                    >
                        <template #icon><n-icon><MailOutline /></n-icon></template>
                        Enviar por Email
                        <span v-if="!canSendReminder.email" class="text-xs ml-2">(sin email registrado)</span>
                    </n-button>

                    <n-button
                        block
                        :type="canSendReminder.whatsapp ? 'success' : 'default'"
                        :disabled="!canSendReminder.whatsapp || sendingReminder"
                        :loading="sendingReminder"
                        @click="sendReminder('whatsapp')"
                    >
                        <template #icon><n-icon><LogoWhatsapp /></n-icon></template>
                        Enviar por WhatsApp
                        <span v-if="!canSendReminder.whatsapp" class="text-xs ml-2">(sin teléfono registrado)</span>
                    </n-button>

                    <!-- <n-button
                        block
                        type="primary"
                        :disabled="sendingReminder || (!canSendReminder.email && !canSendReminder.whatsapp)"
                        :loading="sendingReminder"
                        @click="sendReminder('both')"
                        v-if="canSendReminder.email && canSendReminder.whatsapp"
                    >
                        <template #icon><n-icon><SendOutline /></n-icon></template>
                        Enviar por Ambos Canales
                    </n-button> -->
                </n-space>
            </n-card>
        </n-modal>

        <!-- MODAL AGREGAR/EDITAR PLAN DE PAGO -->
        <n-modal v-model:show="showPaymentMethodModal" :mask-closable="false">
            <n-card
                style="width: 460px"
                title="Plan de Pago"
                :bordered="false"
                size="small"
            >
                <n-form :model="paymentMethodForm">
                    <n-form-item label="Método de pago" required>
                        <n-select
                            v-model:value="paymentMethodForm.payment_method"
                            :options="paymentMethodOptions"
                            placeholder="Seleccionar..."
                        />
                    </n-form-item>
                    <n-form-item label="Anticipo (opcional)">
                        <n-input-number v-model:value="paymentMethodForm.down_payment" :min="0" :precision="2">
                            <template #prefix>$</template>
                        </n-input-number>
                    </n-form-item>

                    <!-- Plan MSI: día de pago y mes de la primera mensualidad -->
                    <template v-if="isMsiPlan">
                        <n-alert type="info" :bordered="false" class="mb-3">
                            <span class="text-xs">
                                La proyección se generará con el día de pago elegido, empezando en el mes indicado.
                                Si un mes no tiene ese día (ej. 31 en febrero), la mensualidad vence el último día del mes.
                            </span>
                        </n-alert>
                        <n-form-item label="Día de pago">
                            <n-select
                                v-model:value="paymentMethodForm.payment_day"
                                :options="paymentDayOptions"
                                placeholder="Día del mes"
                            />
                        </n-form-item>
                        <n-form-item label="A partir de qué mes">
                            <n-date-picker
                                v-model:formatted-value="paymentMethodForm.first_payment_month"
                                type="month"
                                value-format="yyyy-MM"
                                placeholder="Mes de la primera mensualidad"
                                class="w-full"
                            />
                        </n-form-item>
                    </template>
                    <n-form-item label="Comprobante de anticipo (opcional)">
                        <n-upload
                            :max="1"
                            :default-upload="false"
                            accept=".pdf,.jpg,.jpeg,.png"
                            class="w-full"
                            @change="handleProofChange"
                        >
                            <n-upload-dragger class="bg-gray-50/50 hover:bg-indigo-50/30 transition-colors border border-dashed border-gray-300">
                                <div class="flex items-center justify-center gap-3 py-1">
                                    <n-icon size="24" :depth="3" class="text-indigo-400">
                                        <CloudUploadOutline />
                                    </n-icon>
                                    <div class="text-left">
                                        <p class="text-xs font-bold text-gray-700">Clic o arrastra el comprobante</p>
                                        <p class="text-[9px] text-gray-400 uppercase">PDF, JPG o PNG</p>
                                    </div>
                                </div>
                            </n-upload-dragger>
                        </n-upload>
                    </n-form-item>
                </n-form>
                <template #footer>
                    <div class="flex justify-end gap-3">
                        <n-button @click="showPaymentMethodModal = false">Cancelar</n-button>
                        <n-button type="primary" @click="savePaymentMethod" :loading="savingPaymentMethod">Guardar</n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- MODAL AGREGAR PROYECCIÓN DE PAGO (Personalizado) -->
        <n-modal v-model:show="showAddProjectionModal" :mask-closable="false">
            <n-card
                style="width: 420px"
                title="Agregar Proyección de Pago"
                :bordered="false"
                size="small"
            >
                <n-alert type="info" :bordered="false" class="mb-4">
                    Saldo pendiente: <strong>{{ formatCurrency(orderRemaining) }}</strong><br/>
                    Puedes registrar proyecciones o montos mayores al saldo si es necesario (el excedente queda como sobregiro).<br/>
                    <span class="text-[10px]">Puedes registrar fechas pasadas para pagos que no se registraron a tiempo.</span>
                </n-alert>
                <n-form>
                    <n-form-item label="Fecha programada" required>
                        <n-input
                            v-model:value="projectionForm.projected_date"
                            type="date"
                            class="w-full"
                        />
                    </n-form-item>
                    <n-form-item label="Monto" required>
                        <n-input-number
                            v-model:value="projectionForm.amount"
                            :min="1"
                            :precision="2"
                            class="w-full"
                            placeholder="0.00"
                        >
                            <template #prefix>$</template>
                        </n-input-number>
                    </n-form-item>
                    <n-form-item label="Descripción (opcional)">
                        <n-input
                            v-model:value="projectionForm.label"
                            placeholder="Ej: Segunda quincena de julio"
                            :maxlength="255"
                        />
                    </n-form-item>

                    <!-- Opción: cargar o no interés moratorio -->
                    <n-form-item label="Interés moratorio">
                        <div class="w-full">
                            <div class="flex items-center justify-between gap-3 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                                <div class="flex items-start gap-2">
                                    <n-icon size="18" class="text-amber-500 mt-0.5"><AlertCircleOutline /></n-icon>
                                    <div>
                                        <div class="text-sm font-semibold text-gray-700">Cargar interés moratorio</div>
                                        <div class="text-[10px] text-gray-400">Actívalo solo si el cliente realmente pagó tarde.</div>
                                    </div>
                                </div>
                                <n-switch v-model:value="projectionForm.apply_interest" size="small" />
                            </div>
                            <p class="text-[10px] text-gray-400 mt-1.5 leading-snug">
                                El sistema aplica automáticamente <strong>10% mensual</strong> compuesto después de <strong>5 días</strong> de gracia desde la fecha programada.
                                Si el cliente pagó a tiempo y el retraso fue solo por registrarlo después en el sistema,
                                <strong>desactiva esta opción</strong> para no cobrar intereses.
                            </p>
                        </div>
                    </n-form-item>
                </n-form>
                <template #footer>
                    <div class="flex justify-end gap-3">
                        <n-button @click="showAddProjectionModal = false">Cancelar</n-button>
                        <n-button type="primary" @click="saveProjection" :loading="savingProjection">
                            <template #icon><n-icon><CalendarOutline /></n-icon></template>
                            Agregar
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- MODAL: EDITAR ABONO (fecha, monto y comprobante · solo Admin) -->
        <n-modal
            :show="showEditPaymentModal"
            :mask-closable="false"
            :close-on-esc="false"
            @update:show="(val) => { if (!val) closeEditPayment(); }"
        >
            <n-card
                style="width: 420px; border-radius: 0.75rem;"
                title="Editar Abono"
                :bordered="false"
                size="small"
            >
                <template #header-extra>
                    <n-button circle size="small" quaternary :disabled="savingPayment" @click="closeEditPayment">
                        <template #icon><n-icon><CloseOutline /></n-icon></template>
                    </n-button>
                </template>

                <div v-if="editingPayment" class="space-y-3">
                    <div class="bg-gray-50 rounded-lg p-2.5 text-xs text-gray-600 border border-gray-100 flex justify-between">
                        <span>Abono actual:</span>
                        <span class="font-bold text-gray-800">
                            {{ deletePaymentLabel(editingPayment).amount }} · {{ deletePaymentLabel(editingPayment).date }}
                        </span>
                    </div>

                    <n-form-item label="Fecha de pago" required>
                        <n-date-picker v-model:value="editPaymentDateValue" type="date" class="w-full" />
                    </n-form-item>

                    <n-form-item label="Monto" required>
                        <n-input-number
                            v-model:value="editPaymentAmount"
                            :min="1"
                            :precision="2"
                            class="w-full"
                            placeholder="0.00"
                        >
                            <template #prefix>$</template>
                        </n-input-number>
                    </n-form-item>

                    <n-form-item label="Notas">
                        <n-input
                            v-model:value="editPaymentNotes"
                            type="textarea"
                            placeholder="Detalles adicionales del abono..."
                            :maxlength="500"
                            :autosize="{ minRows: 2, maxRows: 4 }"
                        />
                    </n-form-item>

                    <n-form-item label="Comprobante">
                        <div class="w-full">
                            <n-upload
                                :max="1"
                                :default-upload="false"
                                accept=".pdf,.jpg,.jpeg,.png"
                                class="w-full"
                                @change="handleEditPaymentProofChange"
                            >
                                <n-upload-dragger class="bg-gray-50/50 hover:bg-indigo-50/30 transition-colors border border-dashed border-gray-300">
                                    <div class="flex items-center justify-center gap-3 py-1">
                                        <n-icon size="24" :depth="3" class="text-indigo-400">
                                            <CloudUploadOutline />
                                        </n-icon>
                                        <div class="text-left">
                                            <p class="text-xs font-bold text-gray-700">
                                                {{ editingPaymentReceiptUrl ? 'Reemplazar comprobante' : 'Clic o arrastra el comprobante' }}
                                            </p>
                                            <p class="text-[9px] text-gray-400 uppercase">PDF, JPG o PNG</p>
                                        </div>
                                    </div>
                                </n-upload-dragger>
                            </n-upload>

                            <div v-if="editingPaymentReceiptUrl" class="mt-2 flex items-center justify-between gap-2">
                                <span class="text-[10px] text-gray-400 leading-snug">
                                    Este abono ya tiene comprobante: si subes otro, se reemplaza.
                                </span>
                                <n-button text size="tiny" type="primary" @click="openFileWithRetry(editingPaymentReceiptUrl)">
                                    <template #icon><n-icon><EyeOutline /></n-icon></template>
                                    Ver actual
                                </n-button>
                            </div>
                        </div>
                    </n-form-item>

                    <p class="text-[10px] text-gray-400 leading-snug">
                        Solo usuarios con rol <strong>Admin</strong>. Si el abono está vinculado a una cuota,
                        su estatus (a tiempo / extemporáneo / incumplido) se recalculará con la nueva fecha y monto.
                    </p>
                </div>

                <template #footer>
                    <div class="flex justify-end gap-3">
                        <n-button @click="closeEditPayment" :disabled="savingPayment">Cancelar</n-button>
                        <n-button type="primary" :loading="savingPayment" @click="savePayment">
                            <template #icon><n-icon><SaveOutline /></n-icon></template>
                            Guardar cambios
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- MODAL DE CONFIRMACIÓN: ELIMINAR ABONO -->
        <n-modal
            :show="showDeleteModal"
            :mask-closable="false"
            :close-on-esc="false"
            @update:show="(val) => { if (!val) closeDeleteModal(); }"
        >
            <n-card
                style="width: 500px; border-radius: 0.75rem;"
                :title="isCancelPendingAction ? 'Cancelar abono' : (paymentToDelete?.is_pending_reception ? 'Eliminar recepción de pago' : 'Eliminar Abono')"
                :bordered="false"
                size="small"
            >
                <template #header-extra>
                    <n-button circle size="small" quaternary :disabled="deletingPayment" @click="closeDeleteModal">
                        <template #icon><n-icon><CloseOutline /></n-icon></template>
                    </n-button>
                </template>

                <div v-if="paymentToDelete">
                    <n-alert type="error" :bordered="false" class="mb-4">
                        <template #icon><n-icon><AlertCircleOutline /></n-icon></template>
                        <template v-if="isCancelPendingAction">
                            <p class="text-sm">
                                <strong>¡Atención!</strong> Se cancelará el abono pendiente por confirmar de
                                <strong>{{ deletePaymentLabel(paymentToDelete).amount }}</strong>
                                del <strong>{{ deletePaymentLabel(paymentToDelete).date }}</strong>
                                <template v-if="paymentToDelete.notes"> (<em>{{ paymentToDelete.notes }}</em>)</template>.
                            </p>
                            <p class="text-xs mt-2 leading-relaxed">
                                Este abono todavía no se refleja en el saldo del cliente. Se eliminará la
                                recepción junto con sus firmas y foto, y podrás registrar el pago nuevamente.
                                Esta acción <strong>no se puede deshacer</strong>.
                            </p>
                        </template>
                        <template v-else>
                            <p class="text-sm">
                                <strong>¡Atención!</strong> Se eliminará de forma permanente
                                {{ paymentToDelete.is_pending_reception ? 'la recepción del pago' : 'el registro del abono' }} de
                                <strong>{{ deletePaymentLabel(paymentToDelete).amount }}</strong>
                                del <strong>{{ deletePaymentLabel(paymentToDelete).date }}</strong>
                                <template v-if="paymentToDelete.notes"> (<em>{{ paymentToDelete.notes }}</em>)</template>.
                            </p>
                            <p class="text-xs mt-2 leading-relaxed">
                                Esto incluye <strong>su comprobante / evidencia adjunta</strong>.
                                Si el pago proviene del flujo de confirmación (recepción con firmas), también se
                                eliminará esa recepción y sus firmas para que puedas registrar un pago correcto.
                                Las cuotas que fueron marcadas como pagadas por este abono volverán a
                                estado <strong>pendiente</strong> y el saldo de la orden se actualizará.
                                Esta acción <strong>no se puede deshacer</strong>.
                            </p>
                        </template>
                    </n-alert>

                    <div class="bg-gray-50 rounded-lg p-3 text-xs text-gray-600 space-y-1.5 border border-gray-100">
                        <div class="flex justify-between">
                            <span>{{ paymentToDelete.is_pending_reception ? 'Monto recibido:' : 'Monto del abono:' }}</span>
                            <span class="font-bold text-gray-800">{{ deletePaymentLabel(paymentToDelete).amount }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span>Fecha de pago:</span>
                            <span>{{ deletePaymentLabel(paymentToDelete).date }}</span>
                        </div>
                        <div v-if="paymentToDelete.method" class="flex justify-between">
                            <span>Método:</span>
                            <span>{{ paymentToDelete.method }}</span>
                        </div>
                        <div v-if="paymentToDelete.receipt_url || (paymentToDelete.media && paymentToDelete.media.length)" class="flex justify-between text-red-600 font-medium">
                            <span>Comprobante / evidencia:</span>
                            <span>Será eliminado</span>
                        </div>
                    </div>
                </div>

                <template #footer>
                    <div class="flex justify-end gap-3">
                        <n-button @click="closeDeleteModal" :disabled="deletingPayment">Cancelar</n-button>
                        <n-button type="error" @click="confirmDeletePayment" :loading="deletingPayment">
                            <template #icon>
                                <n-icon>
                                    <CloseOutline v-if="isCancelPendingAction" />
                                    <TrashOutline v-else />
                                </n-icon>
                            </template>
                            {{ isCancelPendingAction ? 'Sí, cancelar' : 'Sí, eliminar' }}
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>

        <!-- MODAL: CONFIRMACIÓN DEL PAGO (mismo flujo de la sección Confirmación de pagos) -->
        <PaymentReceptionConfirmModal
            v-model:show="showPaymentConfirmationModal"
            :reception="confirmationReception"
            :payment="confirmationPayment"
            :client="client"
            :service-order="selectedOrder"
            @updated="onPaymentConfirmationUpdated"
        />
    </div>
</template>

<style scoped>
:deep(.n-timeline-item-content) {
    padding-bottom: 16px;
}
</style>
