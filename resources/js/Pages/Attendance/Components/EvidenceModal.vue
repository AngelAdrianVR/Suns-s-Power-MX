<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { NModal, NButton, NIcon, NSpin, NTag, NSelect, NRadioGroup, NRadioButton, createDiscreteApi } from 'naive-ui';
import {
    CameraOutline,
    LocationOutline,
    CreateOutline,
    RefreshOutline,
    CheckmarkCircleOutline,
} from '@vicons/ionicons5';
import { ATTENDANCE_ACTION_LABELS, ATTENDANCE_ACTION_ROUTES } from '@/utils/attendance';

const props = defineProps({
    show: { type: Boolean, default: false },
    action: { type: String, default: 'check-in' },
    schedule: {
        type: Object,
        default: () => ({ start: '09:00', end: '18:00' }),
    },
    settings: {
        type: Object,
        default: () => ({
            breaks_enabled: true,
            require_photo: true,
            require_signature: true,
            require_location: true,
        }),
    },
    targetUserId: { type: Number, default: null },
    targetName: { type: String, default: null },
    canSelectLocation: { type: Boolean, default: false },
    locations: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:show', 'success']);

const { notification } = createDiscreteApi(['notification']);

const visible = computed({
    get: () => props.show,
    set: (value) => emit('update:show', value),
});

const requirePhoto = computed(() => props.settings?.require_photo !== false);
const requireSignature = computed(() => props.settings?.require_signature !== false);
const requireLocation = computed(() => props.settings?.require_location !== false);

const hasAnyEvidence = computed(() => requirePhoto.value || requireLocation.value || requireSignature.value);

const hasManualLocations = computed(() => props.canSelectLocation && props.locations.length > 0);
const showLocationSection = computed(() => requireLocation.value || hasManualLocations.value);
const locationMode = ref('device');
const selectedLocationId = ref(null);
const selectedLocation = computed(
    () => props.locations.find((location) => location.id === selectedLocationId.value) || null
);
const locationOptions = computed(() =>
    props.locations.map((location) => ({
        value: location.id,
        label: location.address ? `${location.name} — ${location.address}` : location.name,
    }))
);

// Numeración secuencial solo para las evidencias habilitadas.
const evidenceSteps = computed(() => {
    let step = 0;

    return {
        photo: requirePhoto.value ? ++step : null,
        location: showLocationSection.value ? ++step : null,
        signature: requireSignature.value ? ++step : null,
    };
});

const actionLabel = computed(() => ATTENDANCE_ACTION_LABELS[props.action] || 'Registrar asistencia');

const form = useForm({
    photo: null,
    signature: null,
    latitude: null,
    longitude: null,
    accuracy: null,
    location_id: null,
    user_id: null,
});

// --- Fotografía ---
const videoEl = ref(null);
const fileInput = ref(null);
const stream = ref(null);
const photo = ref(null);
const photoError = ref(null);
const cameraError = ref(null);
const cameraReady = ref(false);
const cameraLoading = ref(false);

const stopCamera = () => {
    if (stream.value) {
        stream.value.getTracks().forEach((track) => track.stop());
        stream.value = null;
    }
    if (videoEl.value) {
        videoEl.value.srcObject = null;
    }
    cameraReady.value = false;
    cameraLoading.value = false;
};

const startCamera = async () => {
    cameraError.value = null;
    cameraReady.value = false;
    cameraLoading.value = true;

    await nextTick();

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        cameraLoading.value = false;
        cameraError.value = 'La cámara en vivo no está disponible en este navegador. Usa el botón de cámara del dispositivo.';
        return;
    }

    try {
        const mediaStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
            audio: false,
        });

        if (!props.show) {
            mediaStream.getTracks().forEach((track) => track.stop());
            return;
        }

        stream.value = mediaStream;
        const video = videoEl.value;
        if (!video) {
            stopCamera();
            return;
        }

        video.srcObject = mediaStream;
        await video.play().catch(() => {});
        cameraReady.value = true;
    } catch (error) {
        cameraError.value = 'No se pudo acceder a la cámara. Verifica los permisos o usa el botón de cámara del dispositivo.';
    } finally {
        cameraLoading.value = false;
    }
};

const capturePhoto = () => {
    const video = videoEl.value;
    if (!video || !video.videoWidth) {
        photoError.value = 'La cámara aún no está lista. Intenta nuevamente.';
        return;
    }

    const maxSize = 720;
    const scale = Math.min(1, maxSize / Math.max(video.videoWidth, video.videoHeight));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(video.videoWidth * scale);
    canvas.height = Math.round(video.videoHeight * scale);
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);

    photo.value = canvas.toDataURL('image/jpeg', 0.85);
    photoError.value = null;
    stopCamera();
};

const retakePhoto = () => {
    photo.value = null;
    form.clearErrors('photo');
    nextTick(() => startCamera());
};

const handleFile = (event) => {
    const file = event.target.files && event.target.files[0];
    if (!file) return;

    if (!file.type.startsWith('image/')) {
        photoError.value = 'Selecciona un archivo de imagen válido.';
        event.target.value = '';
        return;
    }

    const reader = new FileReader();
    reader.onload = () => {
        const image = new Image();
        image.onload = () => {
            const maxSize = 720;
            const scale = Math.min(1, maxSize / Math.max(image.width, image.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(image.width * scale);
            canvas.height = Math.round(image.height * scale);
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            photo.value = canvas.toDataURL('image/jpeg', 0.85);
            photoError.value = null;
        };
        image.onerror = () => {
            photoError.value = 'No se pudo leer la imagen seleccionada.';
        };
        image.src = reader.result;
    };
    reader.readAsDataURL(file);
    event.target.value = '';
};

// --- Georreferencia en tiempo real ---
const coords = ref(null);
const locationLoading = ref(false);
const locationError = ref(null);
const locationTimestamp = ref(null);
let watchId = null;

const stopLocationWatch = () => {
    if (watchId !== null && navigator.geolocation) {
        navigator.geolocation.clearWatch(watchId);
    }
    watchId = null;
};

const geolocationErrorMessage = (error) => {
    if (!error) return 'No se pudo obtener la ubicación.';

    if (error.code === 1) {
        return 'Permiso de ubicación denegado. Habilítalo en tu navegador para registrar la evidencia.';
    }
    if (error.code === 2) {
        return 'Ubicación no disponible. Activa el GPS o la ubicación del dispositivo.';
    }
    if (error.code === 3) {
        return 'Tiempo agotado al obtener la ubicación. Intenta nuevamente.';
    }

    return 'No se pudo obtener la ubicación.';
};

const startLocationWatch = () => {
    if (!('geolocation' in navigator)) {
        locationError.value = 'Este dispositivo no soporta geolocalización.';
        return;
    }

    stopLocationWatch();
    locationLoading.value = true;
    locationError.value = null;

    watchId = navigator.geolocation.watchPosition(
        (position) => {
            coords.value = {
                latitude: Number(position.coords.latitude.toFixed(7)),
                longitude: Number(position.coords.longitude.toFixed(7)),
                accuracy: position.coords.accuracy !== null
                    ? Math.round(position.coords.accuracy * 100) / 100
                    : null,
            };
            locationTimestamp.value = new Date();
            locationLoading.value = false;
            locationError.value = null;
        },
        (error) => {
            locationLoading.value = false;
            locationError.value = geolocationErrorMessage(error);
        },
        { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 }
    );
};

const refreshLocation = () => {
    startLocationWatch();
};

watch(locationMode, (mode) => {
    if (!props.show) return;

    if (mode === 'manual') {
        stopLocationWatch();
        locationLoading.value = false;
        locationError.value = null;
    } else if (showLocationSection.value) {
        startLocationWatch();
    }
});

const locationUpdatedLabel = computed(() => {
    if (!locationTimestamp.value) return '';
    return locationTimestamp.value.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
});

// --- Firma digital ---
const sigCanvas = ref(null);
let signatureCtx = null;
let sigResizeObserver = null;
let drawing = false;
const hasSignature = ref(false);

const setupSignatureCanvas = ({ preserve = false } = {}) => {
    const canvas = sigCanvas.value;
    if (!canvas) return;

    const ratio = window.devicePixelRatio || 1;
    // clientWidth/clientHeight ignoran transformaciones CSS (como la animación
    // de escala del modal), así el backing store coincide con el tamaño final.
    const width = canvas.clientWidth || 520;
    const height = canvas.clientHeight || 180;
    const nextWidth = Math.max(1, Math.round(width * ratio));
    const nextHeight = Math.max(1, Math.round(height * ratio));

    const sameContext = signatureCtx && signatureCtx.canvas === canvas;

    if (preserve && sameContext && canvas.width === nextWidth && canvas.height === nextHeight) {
        return;
    }

    let snapshot = null;
    if (preserve && sameContext && hasSignature.value && canvas.width && canvas.height) {
        snapshot = document.createElement('canvas');
        snapshot.width = canvas.width;
        snapshot.height = canvas.height;
        snapshot.getContext('2d').drawImage(canvas, 0, 0);
    }

    canvas.width = nextWidth;
    canvas.height = nextHeight;

    signatureCtx = canvas.getContext('2d');
    signatureCtx.setTransform(ratio, 0, 0, ratio, 0, 0);
    signatureCtx.lineWidth = 2.4;
    signatureCtx.lineCap = 'round';
    signatureCtx.lineJoin = 'round';
    signatureCtx.strokeStyle = '#111827';

    if (snapshot) {
        signatureCtx.drawImage(snapshot, 0, 0, width, height);
    } else {
        hasSignature.value = false;
    }
};

const observeSignatureCanvas = () => {
    if (sigResizeObserver || typeof ResizeObserver === 'undefined' || !sigCanvas.value) return;

    sigResizeObserver = new ResizeObserver(() => {
        setupSignatureCanvas({ preserve: true });
    });
    sigResizeObserver.observe(sigCanvas.value);
};

const stopSignatureObserver = () => {
    if (!sigResizeObserver) return;
    sigResizeObserver.disconnect();
    sigResizeObserver = null;
};

const initSignatureCanvas = (attempt = 0) => {
    const canvas = sigCanvas.value;
    if (!canvas) return;

    if ((canvas.clientWidth || 0) === 0 && attempt < 10) {
        setTimeout(() => {
            if (props.show) initSignatureCanvas(attempt + 1);
        }, 60);
        return;
    }

    setupSignatureCanvas();
    observeSignatureCanvas();
};

const pointerPoint = (event) => {
    const canvas = sigCanvas.value;
    const rect = canvas.getBoundingClientRect();
    // Compensa cualquier escala visual (animación del modal o zoom) para que el
    // trazo quede justo debajo del cursor o del dedo.
    const scaleX = canvas.clientWidth ? rect.width / canvas.clientWidth : 1;
    const scaleY = canvas.clientHeight ? rect.height / canvas.clientHeight : 1;

    return {
        x: (event.clientX - rect.left) / (scaleX || 1),
        y: (event.clientY - rect.top) / (scaleY || 1),
    };
};

const startDraw = (event) => {
    if (!signatureCtx) return;
    event.preventDefault();
    drawing = true;

    try {
        sigCanvas.value.setPointerCapture(event.pointerId);
    } catch (error) {
        // Algunos navegadores no soportan captura de puntero.
    }

    const point = pointerPoint(event);
    signatureCtx.beginPath();
    signatureCtx.moveTo(point.x, point.y);
    signatureCtx.lineTo(point.x + 0.01, point.y + 0.01);
    signatureCtx.stroke();
    hasSignature.value = true;
};

const draw = (event) => {
    if (!drawing || !signatureCtx) return;
    event.preventDefault();
    const point = pointerPoint(event);
    signatureCtx.lineTo(point.x, point.y);
    signatureCtx.stroke();
    hasSignature.value = true;
};

const endDraw = (event) => {
    if (!drawing) return;
    drawing = false;

    try {
        sigCanvas.value.releasePointerCapture(event.pointerId);
    } catch (error) {
        // Ignorar si el puntero ya fue liberado.
    }
};

const clearSignature = () => {
    const canvas = sigCanvas.value;
    if (!canvas || !signatureCtx) return;

    signatureCtx.save();
    signatureCtx.setTransform(1, 0, 0, 1, 0, 0);
    signatureCtx.clearRect(0, 0, canvas.width, canvas.height);
    signatureCtx.restore();
    hasSignature.value = false;
    form.clearErrors('signature');
};

// --- Ciclo de vida ---
const resetState = () => {
    photo.value = null;
    photoError.value = null;
    cameraError.value = null;
    coords.value = null;
    locationError.value = null;
    locationLoading.value = false;
    locationTimestamp.value = null;
    locationMode.value = 'device';
    selectedLocationId.value = null;
    hasSignature.value = false;
    form.reset();
    form.clearErrors();
};

const cleanup = () => {
    stopCamera();
    stopLocationWatch();
    stopSignatureObserver();
    drawing = false;
};

watch(
    () => props.show,
    (isVisible) => {
        if (isVisible) {
            resetState();
            nextTick(() => {
                if (requireSignature.value) initSignatureCanvas();
                if (requirePhoto.value) startCamera();
                if (showLocationSection.value && locationMode.value === 'device') startLocationWatch();
            });
        } else {
            cleanup();
        }
    }
);

onBeforeUnmount(cleanup);

// --- Envío ---
const canSubmit = computed(() => {
    const photoOk = !requirePhoto.value || Boolean(photo.value);
    const signatureOk = !requireSignature.value || hasSignature.value;
    const manualSelected = locationMode.value === 'manual' ? Boolean(selectedLocation.value) : false;
    const locationOk = !requireLocation.value
        || (locationMode.value === 'manual' ? manualSelected : Boolean(coords.value));

    return photoOk && signatureOk && locationOk && !form.processing;
});

const submit = () => {
    if (requirePhoto.value && !photo.value) {
        photoError.value = 'Captura la fotografía de tu rostro para continuar.';
        return;
    }

    const manualLocation = locationMode.value === 'manual' ? selectedLocation.value : null;

    if (requireLocation.value && locationMode.value === 'manual' && !manualLocation) {
        notification.warning({
            title: 'Ubicación pendiente',
            content: 'Selecciona una ubicación registrada para continuar.',
            duration: 3500,
        });
        return;
    }

    if (requireLocation.value && locationMode.value === 'device' && !coords.value) {
        notification.warning({
            title: 'Ubicación pendiente',
            content: 'Espera a que se obtenga tu geolocalización o actualízala para continuar.',
            duration: 3500,
        });
        return;
    }

    if (requireSignature.value && !hasSignature.value) {
        notification.warning({
            title: 'Firma pendiente',
            content: 'Traza tu firma en el recuadro para continuar.',
            duration: 3500,
        });
        return;
    }

    form.photo = photo.value || null;
    form.signature = hasSignature.value && sigCanvas.value ? sigCanvas.value.toDataURL('image/png') : null;
    form.location_id = manualLocation ? manualLocation.id : null;
    form.latitude = manualLocation ? manualLocation.latitude : (coords.value ? coords.value.latitude : null);
    form.longitude = manualLocation ? manualLocation.longitude : (coords.value ? coords.value.longitude : null);
    form.accuracy = manualLocation ? null : (coords.value ? coords.value.accuracy : null);
    form.user_id = props.targetUserId;

    const routeName = ATTENDANCE_ACTION_ROUTES[props.action] || 'attendance.check-in';

    form.post(route(routeName), {
        preserveScroll: true,
        onSuccess: () => {
            notification.success({
                title: 'Registro guardado',
                content: `${actionLabel.value} quedó registrado correctamente.`,
                duration: 3500,
            });
            emit('success', props.action);
            visible.value = false;
        },
        onError: (errors) => {
            const firstError = Object.values(errors)[0];
            notification.error({
                title: 'No se pudo registrar',
                content: firstError || 'Revisa la evidencia capturada e intenta nuevamente.',
                duration: 5000,
            });
        },
    });
};
</script>

<template>
    <n-modal
        v-model:show="visible"
        preset="card"
        :bordered="false"
        :mask-closable="!form.processing"
        :close-on-esc="!form.processing"
        style="width: 620px; max-width: 94vw;"
        :title="actionLabel"
    >
        <template #header-extra>
            <span class="text-xs font-medium text-gray-400">
                <template v-if="targetName">Registrando para: <strong class="text-gray-600">{{ targetName }}</strong> · </template>
                Jornada {{ schedule.start }} - {{ schedule.end }}
            </span>
        </template>

        <div class="space-y-4 max-h-[70vh] overflow-y-auto pr-1">
            <div
                v-if="form.errors.attendance"
                class="rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm p-3"
            >
                {{ form.errors.attendance }}
            </div>

            <div
                v-if="!hasAnyEvidence"
                class="rounded-xl bg-blue-50 border border-blue-100 text-blue-800 text-sm p-3"
            >
                No hay evidencia obligatoria configurada para este registro. Puedes guardarlo directamente.
            </div>

            <!-- Fotografía del rostro -->
            <div v-if="requirePhoto" class="rounded-2xl border border-gray-200 p-3">
                <div class="flex items-center justify-between mb-2">
                    <div class="flex items-center gap-2">
                        <span class="flex items-center justify-center w-6 h-6 rounded-full bg-blue-100 text-blue-700 text-xs font-bold">{{ evidenceSteps.photo }}</span>
                        <span class="text-sm font-semibold text-gray-800">Fotografía del rostro</span>
                        <n-tag size="tiny" round :bordered="false" type="error">
                            Obligatoria
                        </n-tag>
                    </div>
                    <n-icon v-if="photo" :component="CheckmarkCircleOutline" size="20" class="text-green-500" />
                </div>

                <div v-if="!photo" class="relative rounded-xl overflow-hidden bg-gray-900 aspect-video">
                    <video
                        ref="videoEl"
                        autoplay
                        playsinline
                        muted
                        class="w-full h-full object-cover scale-x-[-1]"
                    ></video>

                    <div
                        v-if="cameraLoading"
                        class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-black/60 text-white text-xs"
                    >
                        <n-spin size="small" />
                        Activando cámara...
                    </div>

                    <div
                        v-if="cameraError"
                        class="absolute inset-0 flex items-center justify-center bg-black/75 p-4 text-center text-xs text-white"
                    >
                        {{ cameraError }}
                    </div>
                </div>

                <div v-else class="relative rounded-xl overflow-hidden bg-black">
                    <img :src="photo" alt="Fotografía capturada" class="w-full h-52 object-cover" />
                    <span class="absolute top-2 right-2 bg-green-500 text-white text-[11px] font-semibold px-2 py-0.5 rounded-full">
                        Capturada
                    </span>
                </div>

                <input
                    ref="fileInput"
                    type="file"
                    accept="image/*"
                    capture="user"
                    class="hidden"
                    @change="handleFile"
                />

                <div v-if="!photo" class="mt-3 flex flex-wrap gap-2">
                    <n-button
                        type="primary"
                        size="small"
                        :disabled="!cameraReady"
                        @click="capturePhoto"
                    >
                        <template #icon><n-icon :component="CameraOutline" /></template>
                        Capturar foto
                    </n-button>
                    <n-button size="small" secondary @click="fileInput && fileInput.click()">
                        Usar cámara del dispositivo
                    </n-button>
                </div>

                <div v-else class="mt-3">
                    <n-button size="small" secondary @click="retakePhoto">
                        <template #icon><n-icon :component="RefreshOutline" /></template>
                        Repetir foto
                    </n-button>
                </div>

                <p v-if="photoError || form.errors.photo" class="text-xs text-red-500 mt-2">
                    {{ photoError || form.errors.photo }}
                </p>
            </div>

            <!-- Ubicación -->
            <div v-if="showLocationSection" class="rounded-2xl border border-gray-200 p-3">
                <div class="flex items-center justify-between mb-2">
                    <div class="flex items-center gap-2">
                        <span class="flex items-center justify-center w-6 h-6 rounded-full bg-blue-100 text-blue-700 text-xs font-bold">{{ evidenceSteps.location }}</span>
                        <span class="text-sm font-semibold text-gray-800">
                            {{ locationMode === 'manual' ? 'Ubicación manual' : 'Ubicación en tiempo real' }}
                        </span>
                        <n-tag
                            size="tiny"
                            round
                            :bordered="false"
                            :type="requireLocation ? 'error' : 'default'"
                        >
                            {{ requireLocation ? 'Obligatoria' : 'Opcional' }}
                        </n-tag>
                    </div>
                    <n-icon
                        v-if="locationMode === 'manual' ? selectedLocation : coords"
                        :component="CheckmarkCircleOutline"
                        size="20"
                        class="text-green-500"
                    />
                </div>

                <div v-if="hasManualLocations" class="mb-3">
                    <n-radio-group v-model:value="locationMode" size="small">
                        <n-radio-button value="device">Ubicación actual</n-radio-button>
                        <n-radio-button value="manual">Seleccionar ubicación manual</n-radio-button>
                    </n-radio-group>
                </div>

                <template v-if="locationMode === 'manual'">
                    <n-select
                        v-model:value="selectedLocationId"
                        :options="locationOptions"
                        placeholder="Selecciona una ubicación registrada"
                        filterable
                        clearable
                    />

                    <div
                        v-if="selectedLocation"
                        class="mt-3 rounded-xl bg-green-50/70 border border-green-200 p-3 text-xs text-gray-700 space-y-1"
                    >
                        <div class="flex items-center gap-1.5">
                            <n-icon :component="LocationOutline" class="text-green-600" />
                            <span class="font-semibold text-gray-800">{{ selectedLocation.name }}</span>
                        </div>
                        <p v-if="selectedLocation.address" class="text-gray-500">{{ selectedLocation.address }}</p>
                        <p class="font-mono text-gray-600">
                            {{ selectedLocation.latitude }}, {{ selectedLocation.longitude }}
                        </p>
                        <a
                            :href="selectedLocation.maps_url"
                            target="_blank"
                            rel="noopener"
                            class="text-blue-600 hover:underline inline-block"
                        >
                            Ver en el mapa
                        </a>
                    </div>

                    <p class="text-[11px] text-gray-400 mt-2">
                        Se registrarán las coordenadas de la ubicación seleccionada.
                    </p>
                </template>

                <template v-else>
                    <div v-if="coords" class="rounded-xl bg-green-50/70 border border-green-200 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="text-xs text-gray-700 space-y-1">
                                <div class="flex items-center gap-1.5">
                                    <n-icon :component="LocationOutline" class="text-green-600" />
                                    <span class="font-semibold text-gray-800">
                                        {{ coords.latitude }}, {{ coords.longitude }}
                                    </span>
                                </div>
                                <div class="text-gray-500">
                                    Precisión: {{ coords.accuracy !== null ? `${Math.round(coords.accuracy)} m` : 'N/D' }}
                                    · Actualizada {{ locationUpdatedLabel }}
                                </div>
                                <a
                                    :href="`https://www.google.com/maps?q=${coords.latitude},${coords.longitude}`"
                                    target="_blank"
                                    rel="noopener"
                                    class="text-blue-600 hover:underline inline-block"
                                >
                                    Ver en el mapa
                                </a>
                            </div>
                            <n-button size="tiny" secondary :loading="locationLoading" @click="refreshLocation">
                                <template #icon><n-icon :component="RefreshOutline" /></template>
                                Actualizar
                            </n-button>
                        </div>
                    </div>

                    <div
                        v-else
                        class="rounded-xl border border-dashed p-3 text-xs"
                        :class="locationError ? 'border-red-200 bg-red-50 text-red-600' : 'border-gray-200 bg-gray-50 text-gray-500'"
                    >
                        <div v-if="locationLoading" class="flex items-center gap-2">
                            <n-spin size="small" />
                            Obteniendo tu ubicación...
                        </div>
                        <div v-else-if="locationError" class="space-y-2">
                            <p>{{ locationError }}</p>
                            <n-button size="tiny" secondary @click="refreshLocation">
                                <template #icon><n-icon :component="RefreshOutline" /></template>
                                Reintentar
                            </n-button>
                        </div>
                    </div>

                    <p class="text-[11px] text-gray-400 mt-2">
                        Se solicita permiso de ubicación al dispositivo y se registra latitud, longitud y precisión GPS.
                    </p>
                </template>

                <p v-if="form.errors.location_id" class="text-xs text-red-500 mt-1">
                    {{ form.errors.location_id }}
                </p>
                <p v-if="form.errors.latitude || form.errors.longitude" class="text-xs text-red-500 mt-1">
                    {{ form.errors.latitude || form.errors.longitude }}
                </p>
            </div>

            <!-- Firma digital -->
            <div v-if="requireSignature" class="rounded-2xl border border-gray-200 p-3">
                <div class="flex items-center justify-between mb-2">
                    <div class="flex items-center gap-2">
                        <span class="flex items-center justify-center w-6 h-6 rounded-full bg-blue-100 text-blue-700 text-xs font-bold">{{ evidenceSteps.signature }}</span>
                        <span class="text-sm font-semibold text-gray-800">Firma digital</span>
                        <n-tag size="tiny" round :bordered="false" type="error">
                            Obligatoria
                        </n-tag>
                    </div>
                    <n-icon
                        v-if="hasSignature"
                        :component="CheckmarkCircleOutline"
                        size="20"
                        class="text-green-500"
                    />
                </div>

                <div class="rounded-xl border-2 border-dashed border-gray-300 bg-white overflow-hidden">
                    <canvas
                        ref="sigCanvas"
                        class="w-full block cursor-crosshair touch-none"
                        style="height: 180px;"
                        @pointerdown="startDraw"
                        @pointermove="draw"
                        @pointerup="endDraw"
                        @pointercancel="endDraw"
                        @pointerleave="endDraw"
                    ></canvas>
                </div>

                <div class="mt-2 flex items-center justify-between gap-2">
                    <p class="text-[11px] text-gray-400 flex items-center gap-1">
                        <n-icon :component="CreateOutline" />
                        Firma con el dedo (móvil) o con el cursor (web).
                    </p>
                    <n-button size="tiny" secondary :disabled="!hasSignature" @click="clearSignature">
                        Limpiar firma
                    </n-button>
                </div>

                <p v-if="form.errors.signature" class="text-xs text-red-500 mt-1">
                    {{ form.errors.signature }}
                </p>
            </div>
        </div>

        <template #footer>
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] text-gray-400">
                    Evidencia privada y verificable
                </span>
                <div class="flex items-center gap-2">
                    <n-button secondary :disabled="form.processing" @click="visible = false">
                        Cancelar
                    </n-button>
                    <n-button
                        :type="action === 'check-in' ? 'success' : action === 'check-out' ? 'primary' : 'warning'"
                        :loading="form.processing"
                        :disabled="!canSubmit"
                        @click="submit"
                    >
                        {{ actionLabel }}
                    </n-button>
                </div>
            </div>
        </template>
    </n-modal>
</template>
