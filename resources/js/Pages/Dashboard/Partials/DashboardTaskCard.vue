<script setup>
import { computed } from 'vue';
import { NIcon, NTooltip, NAvatar, NButton } from 'naive-ui';
import {
    ArrowUp, ArrowForward, ArrowDown,
    CallOutline, LocationOutline, PersonOutline, TimeOutline,
    ConstructOutline, SparklesOutline, PlayCircleOutline,
    PauseCircleOutline, CheckmarkCircle, ChatbubbleOutline, CalendarOutline,
    CameraOutline,
} from '@vicons/ionicons5';
import { format, parseISO } from 'date-fns';
import { es } from 'date-fns/locale';

const props = defineProps({
    task: {
        type: Object,
        required: true
    },
    index: {
        type: Number,
        default: null
    },
    // Fecha del día que se está visualizando ('YYYY-MM-DD').
    // Sirve para distinguir las tareas que inician ese día de las que ya venían en curso.
    referenceDate: {
        type: String,
        default: null
    },
    canAdvance: {
        type: Boolean,
        default: true
    },
    advancing: {
        type: Boolean,
        default: false
    }
});

defineEmits(['click', 'advance']);

// Siguiente estado del flujo de trabajo
const nextStatus = computed(() => {
    const flow = {
        'Pendiente': 'En Proceso',
        'Detenido': 'En Proceso',
        'En Proceso': 'Completado'
    };
    return flow[props.task.status] || null;
});

const nextStatusInfo = computed(() => {
    if (nextStatus.value === 'Completado') {
        return { type: 'success', icon: CheckmarkCircle };
    }
    return { type: 'info', icon: PlayCircleOutline };
});

const priorityInfo = computed(() => {
    const map = {
        'Alta': { color: 'text-red-600', bg: 'bg-red-50', border: 'border-red-200', icon: ArrowUp },
        'Media': { color: 'text-amber-600', bg: 'bg-amber-50', border: 'border-amber-200', icon: ArrowForward },
        'Baja': { color: 'text-blue-600', bg: 'bg-blue-50', border: 'border-blue-200', icon: ArrowDown }
    };
    return map[props.task.priority] || { color: 'text-gray-500', bg: 'bg-gray-50', border: 'border-gray-200', icon: ArrowForward };
});

const statusInfo = computed(() => {
    const map = {
        'Pendiente': { label: 'Pendiente', bar: 'bg-gray-300', text: 'text-gray-600', bg: 'bg-gray-100', icon: TimeOutline },
        'En Proceso': { label: 'En proceso', bar: 'bg-blue-400', text: 'text-blue-700', bg: 'bg-blue-50', icon: PlayCircleOutline },
        'Completado': { label: 'Completada', bar: 'bg-emerald-400', text: 'text-emerald-700', bg: 'bg-emerald-50', icon: CheckmarkCircle },
        'Detenido': { label: 'Detenida', bar: 'bg-red-400', text: 'text-red-700', bg: 'bg-red-50', icon: PauseCircleOutline }
    };
    return map[props.task.status] || { label: props.task.status, bar: 'bg-gray-300', text: 'text-gray-600', bg: 'bg-gray-100', icon: TimeOutline };
});

const serviceTypeInfo = computed(() => {
    if (props.task.service_type === 'Mantenimiento') {
        return { label: 'Mantenimiento', classes: 'bg-emerald-50 text-emerald-700 border-emerald-200', icon: ConstructOutline };
    }
    if (props.task.service_type === 'Nueva orden') {
        return { label: 'Nueva orden', classes: 'bg-indigo-50 text-indigo-700 border-indigo-200', icon: SparklesOutline };
    }
    return null;
});

const startDateKey = computed(() => (props.task.start_date ? props.task.start_date.substring(0, 10) : null));

const startsOnReferenceDay = computed(() => !props.referenceDate || startDateKey.value === props.referenceDate);

const timeLabel = computed(() => {
    if (!props.task.start_date) return null;
    const date = parseISO(props.task.start_date);
    const hours = date.getHours();
    const minutes = String(date.getMinutes()).padStart(2, '0');
    const suffix = hours >= 12 ? 'pm' : 'am';
    const hours12 = hours % 12 === 0 ? 12 : hours % 12;
    return `${hours12}:${minutes} ${suffix}`;
});

const startDateLabel = computed(() => {
    if (!props.task.start_date) return null;
    return format(parseISO(props.task.start_date), "d 'de' MMM", { locale: es });
});

const clientName = computed(() => props.task.client?.name || null);
const clientPhone = computed(() => props.task.client?.phone || null);
const mapsUrl = computed(() => props.task.client?.maps_url || null);
const address = computed(() => props.task.client?.address || null);

const assignees = computed(() => props.task.assignees || []);
const assigneeNames = computed(() => assignees.value.map(user => user.name).join(', '));

const commentsCount = computed(() => props.task.comments?.length || 0);

const evidenceProgress = computed(() => {
    const evidences = props.task.required_evidences || [];

    return {
        total: evidences.length,
        uploaded: evidences.filter(evidence => evidence.media?.length).length,
    };
});
const avatarSrc = (user) => {
    if (user.profile_photo_url) return user.profile_photo_url;
    if (user.profile_photo_path) return '/storage/' + user.profile_photo_path;
    return `https://ui-avatars.com/api/?name=${encodeURIComponent(user.name)}&background=random`;
};
</script>

<template>
    <div
        class="group relative flex cursor-pointer gap-3 rounded-xl border border-gray-100 bg-white p-3 shadow-sm transition-all hover:border-indigo-100 hover:shadow-md sm:p-4"
        @click="$emit('click')"
    >
        <!-- Barra de estatus -->
        <div class="w-1 shrink-0 rounded-full" :class="statusInfo.bar"></div>

        <div class="min-w-0 flex-1">
            <!-- Título, horario y prioridad -->
            <div class="flex items-start justify-between gap-2">
                <div class="flex min-w-0 items-start gap-2">
                    <span
                        v-if="index"
                        class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-gray-100 text-[10px] font-bold text-gray-500"
                    >
                        {{ index }}
                    </span>

                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                v-if="timeLabel && startsOnReferenceDay"
                                class="inline-flex items-center rounded-md bg-indigo-50 px-1.5 py-0.5 text-[11px] font-bold text-indigo-700"
                            >
                                <n-icon size="12" class="mr-1"><TimeOutline /></n-icon>{{ timeLabel }}
                            </span>
                            <span
                                v-else-if="timeLabel"
                                class="inline-flex items-center rounded-md bg-gray-100 px-1.5 py-0.5 text-[10px] font-semibold text-gray-500"
                            >
                                <n-icon size="12" class="mr-1"><CalendarOutline /></n-icon>Desde {{ startDateLabel }}
                            </span>

                            <h4 class="break-words text-sm font-semibold leading-snug text-gray-800">
                                {{ task.title }}
                            </h4>
                        </div>

                        <p v-if="task.description" class="mt-0.5 line-clamp-2 text-xs text-gray-500">
                            {{ task.description }}
                        </p>
                    </div>
                </div>

                <span
                    class="inline-flex shrink-0 items-center rounded border px-1.5 py-0.5 text-[10px] font-bold"
                    :class="[priorityInfo.color, priorityInfo.bg, priorityInfo.border]"
                >
                    <n-icon size="12" class="mr-0.5"><component :is="priorityInfo.icon" /></n-icon>
                    {{ task.priority }}
                </span>
            </div>

            <!-- Datos del cliente -->
            <div class="mt-2 rounded-lg border border-gray-100 bg-gray-50/60 px-2.5 py-2">
                <div class="mb-1 flex items-center gap-1 text-[9px] font-bold uppercase tracking-wider text-gray-400">
                    <n-icon size="11"><PersonOutline /></n-icon> Datos del cliente
                </div>

                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                    <span v-if="clientName" class="inline-flex min-w-0 items-center font-semibold text-gray-700">
                        <span class="truncate">{{ clientName }}</span>
                    </span>

                    <a
                        v-if="clientPhone"
                        :href="`tel:${clientPhone}`"
                        class="inline-flex items-center font-medium text-indigo-600 hover:underline"
                        @click.stop
                    >
                        <n-icon size="14" class="mr-1"><CallOutline /></n-icon>{{ clientPhone }}
                    </a>

                    <a
                        v-if="mapsUrl"
                        :href="mapsUrl"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center font-medium text-emerald-600 hover:underline"
                        @click.stop
                    >
                        <n-icon size="14" class="mr-1"><LocationOutline /></n-icon>Ubicación
                    </a>
                </div>

                <p v-if="address" class="mt-0.5 truncate text-[11px] text-gray-400" :title="address">
                    {{ address }}
                </p>

                <span v-if="!clientName && !clientPhone && !address" class="text-[11px] text-gray-400">
                    Sin datos de cliente registrados
                </span>
            </div>

            <!-- Etiquetas y responsable -->
            <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span
                        v-if="serviceTypeInfo"
                        class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide"
                        :class="serviceTypeInfo.classes"
                    >
                        <n-icon size="11" class="mr-1"><component :is="serviceTypeInfo.icon" /></n-icon>
                        {{ serviceTypeInfo.label }}
                    </span>

                    <span
                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold"
                        :class="[statusInfo.bg, statusInfo.text]"
                    >
                        <n-icon size="11" class="mr-1"><component :is="statusInfo.icon" /></n-icon>
                        {{ statusInfo.label }}
                    </span>

                    <span
                        class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-semibold text-gray-500"
                        :title="`${commentsCount} comentario(s)`"
                    >
                        <n-icon size="11" class="mr-1"><ChatbubbleOutline /></n-icon>{{ commentsCount }}
                    </span>

                    <span
                        v-if="evidenceProgress.total"
                        class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-bold"
                        :class="evidenceProgress.uploaded === evidenceProgress.total
                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                            : 'bg-amber-50 text-amber-700 border-amber-200'"
                        :title="`${evidenceProgress.uploaded} de ${evidenceProgress.total} evidencias subidas`"
                    >
                        <n-icon size="11" class="mr-1"><CameraOutline /></n-icon>{{ evidenceProgress.uploaded }}/{{ evidenceProgress.total }}
                    </span>
                </div>
                <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                    <span class="text-[10px] font-semibold uppercase tracking-wide text-gray-400">Responsable</span>

                    <template v-if="assignees.length">
                        <div class="flex -space-x-1.5" :title="assigneeNames">
                            <n-tooltip v-for="user in assignees" :key="user.id" trigger="hover">
                                <template #trigger>
                                    <n-avatar round :size="22" :src="avatarSrc(user)" class="ring-1 ring-black/5" />
                                </template>
                                {{ user.name }}
                            </n-tooltip>
                        </div>
                    </template>

                    <span v-else class="text-[10px] font-bold text-amber-600">Sin asignar</span>
                </div>
            </div>

            <!-- Acción: pasar al siguiente estatus -->
            <div v-if="nextStatus && canAdvance" class="mt-2 flex justify-end">
                <n-button
                    size="tiny"
                    :type="nextStatusInfo.type"
                    :loading="advancing"
                    class="font-bold"
                    @click.stop="$emit('advance')"
                >
                    <template #icon>
                        <n-icon><component :is="nextStatusInfo.icon" /></n-icon>
                    </template>
                    {{ nextStatus }}
                </n-button>
            </div>
        </div>
    </div>
</template>
