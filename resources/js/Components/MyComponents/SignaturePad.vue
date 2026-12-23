<script setup>
import { ref, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';
import { NButton, NIcon } from 'naive-ui';
import { CreateOutline, CheckmarkCircleOutline } from '@vicons/ionicons5';

const props = defineProps({
    active: { type: Boolean, default: true },
    label: { type: String, default: 'Firma digital' },
    required: { type: Boolean, default: false },
    height: { type: Number, default: 160 },
    hint: { type: String, default: 'Firma con el dedo (móvil) o con el cursor (web).' },
});

const emit = defineEmits(['change']);

const canvasRef = ref(null);
const hasSignature = ref(false);

let signatureCtx = null;
let sigResizeObserver = null;
let drawing = false;

const setupSignatureCanvas = ({ preserve = false } = {}) => {
    const canvas = canvasRef.value;
    if (!canvas) return;

    const ratio = window.devicePixelRatio || 1;
    const width = canvas.clientWidth || 520;
    const height = canvas.clientHeight || props.height;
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
    if (sigResizeObserver || typeof ResizeObserver === 'undefined' || !canvasRef.value) return;

    sigResizeObserver = new ResizeObserver(() => {
        setupSignatureCanvas({ preserve: true });
    });
    sigResizeObserver.observe(canvasRef.value);
};

const stopSignatureObserver = () => {
    if (!sigResizeObserver) return;
    sigResizeObserver.disconnect();
    sigResizeObserver = null;
};

const clearSignature = () => {
    const canvas = canvasRef.value;
    if (!canvas || !signatureCtx) {
        hasSignature.value = false;
        return;
    }

    signatureCtx.save();
    signatureCtx.setTransform(1, 0, 0, 1, 0, 0);
    signatureCtx.clearRect(0, 0, canvas.width, canvas.height);
    signatureCtx.restore();
    hasSignature.value = false;
};

const initSignatureCanvas = (attempt = 0) => {
    const canvas = canvasRef.value;
    if (!canvas || !props.active) return;

    if ((canvas.clientWidth || 0) === 0 && attempt < 12) {
        setTimeout(() => initSignatureCanvas(attempt + 1), 60);
        return;
    }

    setupSignatureCanvas();
    observeSignatureCanvas();
};

const pointerPoint = (event) => {
    const canvas = canvasRef.value;
    const rect = canvas.getBoundingClientRect();
    const scaleX = canvas.clientWidth ? rect.width / canvas.clientWidth : 1;
    const scaleY = canvas.clientHeight ? rect.height / canvas.clientHeight : 1;

    return {
        x: (event.clientX - rect.left) / (scaleX || 1),
        y: (event.clientY - rect.top) / (scaleY || 1),
    };
};

const startDraw = (event) => {
    if (!signatureCtx || !props.active) return;
    event.preventDefault();
    drawing = true;

    try {
        canvasRef.value.setPointerCapture(event.pointerId);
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
        canvasRef.value.releasePointerCapture(event.pointerId);
    } catch (error) {
        // Ignorar si el puntero ya fue liberado.
    }
};

const toDataURL = () => {
    if (!hasSignature.value || !canvasRef.value) return null;
    return canvasRef.value.toDataURL('image/png');
};

watch(hasSignature, (value) => emit('change', value));

watch(() => props.active, (visible) => {
    if (visible) {
        nextTick(() => initSignatureCanvas());
    } else {
        drawing = false;
    }
});

onMounted(() => {
    if (props.active) {
        nextTick(() => initSignatureCanvas());
    }
});

onBeforeUnmount(() => {
    stopSignatureObserver();
    drawing = false;
});

defineExpose({ clear: clearSignature, toDataURL });
</script>

<template>
    <div class="rounded-xl border border-gray-200 p-3">
        <div class="flex items-center justify-between mb-2">
            <div class="flex items-center gap-2">
                <span class="text-sm font-semibold text-gray-800">{{ label }}</span>
                <span v-if="required" class="text-[10px] font-bold uppercase tracking-wide text-red-500">Obligatoria</span>
                <span v-else class="text-[10px] font-bold uppercase tracking-wide text-gray-400">Opcional</span>
            </div>
            <n-icon v-if="hasSignature" :component="CheckmarkCircleOutline" size="20" class="text-emerald-500" />
        </div>

        <div class="relative rounded-lg border-2 border-dashed border-gray-300 bg-white overflow-hidden">
            <canvas
                ref="canvasRef"
                class="w-full block cursor-crosshair touch-none"
                :style="{ height: height + 'px' }"
                @pointerdown="startDraw"
                @pointermove="draw"
                @pointerup="endDraw"
                @pointercancel="endDraw"
                @pointerleave="endDraw"
            ></canvas>
            <span
                v-if="!hasSignature"
                class="pointer-events-none select-none absolute inset-0 flex items-center justify-center text-xs text-gray-300"
            >
                Firma aquí
            </span>
        </div>

        <div class="mt-2 flex items-center justify-between gap-2">
            <p class="text-[11px] text-gray-400 flex items-center gap-1">
                <n-icon :component="CreateOutline" />
                {{ hint }}
            </p>
            <n-button size="tiny" secondary :disabled="!hasSignature" @click="clearSignature">
                Limpiar firma
            </n-button>
        </div>
    </div>
</template>
