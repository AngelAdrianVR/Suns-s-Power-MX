<script setup>
import { ref, computed, onBeforeUnmount } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermissions } from '@/Composables/usePermissions';
import {
    NButton, NIcon, NInput, NModal, NCard, NDropdown, createDiscreteApi
} from 'naive-ui';
import {
    AddOutline, TrashOutline, SaveOutline, ImageOutline, MegaphoneOutline,
    SparklesOutline, CloseOutline, ChevronBackOutline, ChevronForwardOutline,
    VideocamOutline, ArrowUpOutline, ArrowDownOutline, FlashOutline, BugOutline,
    SearchOutline, EllipsisVerticalOutline, FolderOpenOutline, ImagesOutline
} from '@vicons/ionicons5';

const props = defineProps({
    updates: Array,
});

const page = usePage();
const { hasPermission } = usePermissions();
const { notification, dialog } = createDiscreteApi(['notification', 'dialog']);

const MAX_MEDIA = 10;
const MAX_VISIBLE_VIEWERS = 5;
const MAX_FILE_SIZE = 50 * 1024 * 1024;
const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'webm', 'mov', 'm4v'];

const updatesList = computed(() => props.updates || []);
const currentUserId = computed(() => Number(page.props.auth?.user?.id) || null);

const isDeveloper = computed(() => Number(page.props.auth?.user?.id) === 1);
const canCreate = computed(() => isDeveloper.value && hasPermission('updates.create'));
const canEdit = computed(() => isDeveloper.value && hasPermission('updates.edit'));
const canDelete = computed(() => isDeveloper.value && hasPermission('updates.delete'));

const CATEGORIES = {
    new: {
        label: 'Nueva función',
        badgeClass: 'bg-emerald-50 text-emerald-600',
        icon: SparklesOutline,
        iconClass: 'text-emerald-500',
    },
    improvement: {
        label: 'Mejora',
        badgeClass: 'bg-blue-50 text-blue-600',
        icon: FlashOutline,
        iconClass: 'text-blue-500',
    },
    fix: {
        label: 'Corrección',
        badgeClass: 'bg-amber-50 text-amber-600',
        icon: BugOutline,
        iconClass: 'text-amber-500',
    },
};

const categoryMeta = (category) => CATEGORIES[category] || CATEGORIES.new;

const filterOptions = [
    { value: 'all', label: 'Todas' },
    { value: 'new', label: 'Nuevas', icon: CATEGORIES.new.icon, iconClass: CATEGORIES.new.iconClass },
    { value: 'improvement', label: 'Mejoras', icon: CATEGORIES.improvement.icon, iconClass: CATEGORIES.improvement.iconClass },
    { value: 'fix', label: 'Correcciones', icon: CATEGORIES.fix.icon, iconClass: CATEGORIES.fix.iconClass },
];

const activeCategory = ref('all');
const searchQuery = ref('');

const filteredUpdates = computed(() => {
    const term = searchQuery.value.trim().toLowerCase();

    return updatesList.value.filter((update) => {
        const category = update.category || 'new';
        if (activeCategory.value !== 'all' && category !== activeCategory.value) {
            return false;
        }

        if (!term) return true;

        const haystack = [
            update.title,
            update.summary,
            update.version,
            ...(update.sections || []).flatMap((section) => [section.title, section.description]),
        ].filter(Boolean).join(' ').toLowerCase();

        return haystack.includes(term);
    });
});

const sectionMediaCount = (update) => (update.sections || [])
    .reduce((total, section) => total + (section.media?.length || 0), 0);

const versionLabel = (version) => {
    const value = String(version || '').trim();
    if (!value) return '';
    return value.toLowerCase().startsWith('v') ? value : `v${value}`;
};

const getInitials = (name) => {
    const value = String(name || '').trim();
    if (!value) return '?';
    const parts = value.split(/\s+/);
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
};

const AVATAR_CLASSES = [
    'bg-blue-50 text-blue-600',
    'bg-emerald-50 text-emerald-600',
    'bg-amber-50 text-amber-600',
    'bg-purple-50 text-purple-600',
    'bg-rose-50 text-rose-600',
];

const avatarClass = (id) => AVATAR_CLASSES[Number(id) % AVATAR_CLASSES.length] || AVATAR_CLASSES[0];

const visibleViewers = (update) => (update.viewers || []).slice(0, MAX_VISIBLE_VIEWERS);

// ---------------------------------------------------------------------------
// Visor (modal tipo novedad)
// ---------------------------------------------------------------------------
const showViewer = ref(false);
const viewerUpdate = ref(null);
const viewerSectionIndex = ref(0);
const viewerMediaIndex = ref(0);

const activeSection = computed(() => viewerUpdate.value?.sections?.[viewerSectionIndex.value] ?? null);
const activeMediaList = computed(() => activeSection.value?.media ?? []);
const activeMedia = computed(() => activeMediaList.value[viewerMediaIndex.value] ?? null);
const totalSections = computed(() => viewerUpdate.value?.sections?.length ?? 0);
const isLastSection = computed(() => viewerSectionIndex.value >= totalSections.value - 1);

// Visor ampliado (lightbox) de imágenes
const showLightbox = ref(false);
const lightboxImages = computed(() => activeMediaList.value
    .map((media, index) => ({ media, index }))
    .filter(({ media }) => media.type !== 'video'));
const lightboxPosition = computed(() => lightboxImages.value
    .findIndex(({ media }) => media.id === activeMedia.value?.id));

const openViewer = (update) => {
    viewerUpdate.value = update;
    viewerSectionIndex.value = 0;
    viewerMediaIndex.value = 0;
    showLightbox.value = false;
    showViewer.value = true;
};

const closeViewer = () => {
    showLightbox.value = false;
    showViewer.value = false;
};

const goToSection = (index) => {
    if (index < 0 || index >= totalSections.value) return;
    viewerSectionIndex.value = index;
    viewerMediaIndex.value = 0;
    showLightbox.value = false;
};

const openLightbox = () => {
    if (!activeMedia.value || activeMedia.value.type === 'video') return;
    showLightbox.value = true;
};

const closeLightbox = () => {
    showLightbox.value = false;
};

const stepLightbox = (direction) => {
    const images = lightboxImages.value;
    if (images.length < 2) return;
    const next = (lightboxPosition.value + direction + images.length) % images.length;
    viewerMediaIndex.value = images[next].index;
};

const markAsViewed = (update) => {
    if (!update?.id) return;

    const alreadyViewed = (update.viewers || [])
        .some((viewer) => Number(viewer.id) === currentUserId.value);

    if (alreadyViewed) return;

    router.post(route('updates.mark-viewed', update.id), {}, {
        preserveScroll: true,
        preserveState: true,
    });
};

const nextSection = () => {
    if (isLastSection.value) {
        markAsViewed(viewerUpdate.value);
        closeViewer();
        return;
    }
    goToSection(viewerSectionIndex.value + 1);
};

const prevSection = () => {
    goToSection(viewerSectionIndex.value - 1);
};

const nextMedia = () => {
    if (activeMediaList.value.length < 2) return;
    viewerMediaIndex.value = (viewerMediaIndex.value + 1) % activeMediaList.value.length;
    if (showLightbox.value && activeMedia.value?.type === 'video') showLightbox.value = false;
};

const prevMedia = () => {
    if (activeMediaList.value.length < 2) return;
    viewerMediaIndex.value = (viewerMediaIndex.value - 1 + activeMediaList.value.length) % activeMediaList.value.length;
    if (showLightbox.value && activeMedia.value?.type === 'video') showLightbox.value = false;
};

// ---------------------------------------------------------------------------
// Formulario de creación / edición
// ---------------------------------------------------------------------------
const showFormModal = ref(false);
const editingUpdate = ref(null);
const editorSections = ref([]);
const removedMediaIds = ref([]);
let sectionKeyCounter = 0;

const form = useForm({
    title: '',
    version: '',
    category: 'new',
    summary: '',
    sections: [],
    remove_media_ids: [],
});

const createSectionState = (data = null) => ({
    key: ++sectionKeyCounter,
    id: data?.id ?? null,
    title: data?.title ?? '',
    description: data?.description ?? '',
    existingMedia: (data?.media || []).map((media) => ({
        id: media.id,
        url: media.url,
        name: media.name,
        type: media.type || (String(media.mime_type || '').startsWith('video/') ? 'video' : 'image'),
    })),
    newMedia: [],
});

const mediaCount = (section) => section.existingMedia.length + section.newMedia.length;

const revokeSectionUrls = (section) => {
    (section.newMedia || []).forEach((media) => URL.revokeObjectURL(media.url));
};

const resetEditor = () => {
    editorSections.value.forEach(revokeSectionUrls);
    editorSections.value = [];
    removedMediaIds.value = [];
    editingUpdate.value = null;
    form.reset();
    form.clearErrors();
};

const openCreateModal = () => {
    resetEditor();
    editorSections.value = [createSectionState()];
    showFormModal.value = true;
};

const openEditModal = (update) => {
    resetEditor();
    editingUpdate.value = update;
    form.title = update.title || '';
    form.version = update.version || '';
    form.category = update.category || 'new';
    form.summary = update.summary || '';
    editorSections.value = (update.sections || []).length
        ? update.sections.map((section) => createSectionState(section))
        : [createSectionState()];
    showFormModal.value = true;
};

const closeFormModal = () => {
    if (form.processing) return;
    showFormModal.value = false;
    resetEditor();
};

const addSection = () => {
    editorSections.value.push(createSectionState());
};

const removeSection = (index) => {
    if (editorSections.value.length <= 1) return;
    revokeSectionUrls(editorSections.value[index]);
    editorSections.value.splice(index, 1);
};

const moveSection = (index, direction) => {
    const target = index + direction;
    if (target < 0 || target >= editorSections.value.length) return;
    const [moved] = editorSections.value.splice(index, 1);
    editorSections.value.splice(target, 0, moved);
};

const isAllowedFile = (file) => {
    const extension = (file.name.split('.').pop() || '').toLowerCase();
    return ALLOWED_EXTENSIONS.includes(extension);
};

const onMediaSelected = (section, event) => {
    const files = Array.from(event.target.files || []);
    event.target.value = '';

    if (!files.length) return;

    const available = MAX_MEDIA - mediaCount(section);
    if (available <= 0) {
        notification.warning({
            title: 'Límite alcanzado',
            content: `Puedes adjuntar hasta ${MAX_MEDIA} archivos por sección.`,
            duration: 3000,
        });
        return;
    }

    const valid = [];
    let discarded = 0;

    files.forEach((file) => {
        if (!isAllowedFile(file) || file.size > MAX_FILE_SIZE) {
            discarded++;
            return;
        }
        valid.push(file);
    });

    const accepted = valid.slice(0, available);
    if (accepted.length < valid.length || discarded > 0) {
        notification.info({
            title: 'Algunos archivos no se agregaron',
            content: `Solo se permiten imágenes o videos válidos de hasta 50 MB y un máximo de ${MAX_MEDIA} por sección.`,
            duration: 4000,
        });
    }

    accepted.forEach((file) => {
        section.newMedia.push({
            file,
            url: URL.createObjectURL(file),
            type: file.type.startsWith('video/') ? 'video' : 'image',
        });
    });
};

const removeNewMedia = (section, index) => {
    const media = section.newMedia[index];
    if (media) URL.revokeObjectURL(media.url);
    section.newMedia.splice(index, 1);
};

const removeExistingMedia = (section, index) => {
    const media = section.existingMedia[index];
    if (!media) return;
    if (!removedMediaIds.value.includes(media.id)) {
        removedMediaIds.value.push(media.id);
    }
    section.existingMedia.splice(index, 1);
};

const sectionFieldError = (index, field) => form.errors[`sections.${index}.${field}`] || null;

const sectionMediaError = (index) => {
    const prefix = `sections.${index}.media`;
    if (form.errors[prefix]) return form.errors[prefix];
    const entry = Object.entries(form.errors).find(([key]) => key === prefix || key.startsWith(`${prefix}.`));
    return entry ? entry[1] : null;
};

const submit = () => {
    const wasEditing = !!editingUpdate.value;
    const editedId = editingUpdate.value?.id ?? null;

    form.title = form.title || '';
    form.version = form.version || '';
    form.summary = form.summary || '';
    form.sections = editorSections.value.map((section) => ({
        id: section.id,
        title: section.title,
        description: section.description,
        media: section.newMedia.map((media) => media.file),
    }));
    form.remove_media_ids = [...removedMediaIds.value];

    const options = {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            if (editedId && viewerUpdate.value?.id === editedId) {
                showViewer.value = false;
            }
            showFormModal.value = false;
            resetEditor();
            notification.success({
                title: wasEditing ? 'Actualización editada' : 'Actualización publicada',
                content: wasEditing
                    ? 'Los cambios se guardaron correctamente.'
                    : 'La actualización ya está visible para los usuarios.',
                duration: 3000,
            });
        },
        onError: () => {
            notification.error({
                title: 'Revisa el formulario',
                content: 'Hay campos con errores o archivos no válidos.',
                duration: 3500,
            });
        },
    };

    if (editingUpdate.value) {
        form.post(route('updates.update', editingUpdate.value.id), options);
    } else {
        form.post(route('updates.store'), options);
    }
};

const updateMenuOptions = computed(() => {
    const options = [];
    if (canEdit.value) options.push({ label: 'Editar', key: 'edit' });
    if (canDelete.value) options.push({ label: 'Eliminar', key: 'delete', props: { style: 'color: #dc2626;' } });
    return options;
});

const handleUpdateAction = (key, update) => {
    if (key === 'edit') openEditModal(update);
    if (key === 'delete') confirmDelete(update);
};

const confirmDelete = (update) => {
    dialog.warning({
        title: 'Eliminar actualización',
        content: `¿Seguro que deseas eliminar "${update.title || 'esta actualización'}"? Esta acción no se puede deshacer.`,
        positiveText: 'Sí, eliminar',
        negativeText: 'Cancelar',
        onPositiveClick: () => {
            router.delete(route('updates.destroy', update.id), {
                preserveScroll: true,
                onSuccess: () => notification.success({
                    title: 'Actualización eliminada',
                    content: 'La actualización se eliminó correctamente.',
                    duration: 3000,
                }),
                onError: () => notification.error({
                    title: 'Error',
                    content: 'No se pudo eliminar la actualización.',
                    duration: 3500,
                }),
            });
        },
    });
};

onBeforeUnmount(() => {
    editorSections.value.forEach(revokeSectionUrls);
});
</script>

<template>
    <AppLayout title="Actualizaciones">
        <div class="space-y-6 pb-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-blue-600">Desarrollo</p>
                    <h1 class="text-2xl font-bold text-gray-800">Actualizaciones</h1>
                    <p class="text-sm text-gray-500 mt-1">
                        Novedades, mejoras y cambios recientes del ERP.
                    </p>
                </div>
                <n-button v-if="canCreate" type="primary" @click="openCreateModal">
                    <template #icon><n-icon><AddOutline /></n-icon></template>
                    Nueva actualización
                </n-button>
            </div>

            <div
                v-if="updatesList.length"
                class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="flex flex-wrap items-center gap-2 px-2.5">
                    <button
                        v-for="option in filterOptions"
                        :key="option.value"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-all"
                        :class="activeCategory === option.value
                            ? 'border-blue-600 bg-blue-600 text-white shadow-sm'
                            : 'border-gray-200 bg-white text-gray-600 hover:border-blue-200 hover:text-blue-600'"
                        @click="activeCategory = option.value"
                    >
                        <n-icon
                            v-if="option.icon"
                            size="14"
                            :component="option.icon"
                            :class="activeCategory === option.value ? 'text-white' : option.iconClass"
                        />
                        {{ option.label }}
                    </button>
                </div>

                <n-input
                    v-model:value="searchQuery"
                    placeholder="Buscar actualización..."
                    clearable
                    round
                    size="small"
                    class="sm:w-48 lg:!w-96"
                >
                    <template #prefix>
                        <n-icon size="16" class="text-gray-400"><SearchOutline /></n-icon>
                    </template>
                </n-input>
            </div>

            <div v-if="filteredUpdates.length" class="relative pt-1">
                <div class="absolute left-[15px] sm:left-[19px] top-2 bottom-2 w-px bg-gray-200"></div>

                <div class="space-y-4">
                    <div
                        v-for="update in filteredUpdates"
                        :key="update.id"
                        class="relative pl-11 sm:pl-14"
                    >
                        <span class="absolute left-[7px] sm:left-[11px] top-6 flex h-[18px] w-[18px] items-center justify-center rounded-full border-4 border-white bg-blue-600 shadow"></span>

                        <div class="flex flex-col sm:flex-row gap-3 sm:gap-5">
                            <div class="flex shrink-0 items-center gap-2 sm:w-36 sm:flex-col sm:items-start sm:gap-1 sm:pt-5">
                                <p class="whitespace-nowrap text-[21px] font-bold leading-none text-gray-800">
                                    {{ update.created_at_short || update.created_at_formatted }}
                                </p>
                                <span
                                    v-if="update.version"
                                    class="rounded-full bg-gray-100 px-2.5 py-0.5 text-[11px] font-semibold text-gray-600"
                                >
                                    {{ versionLabel(update.version) }}
                                </span>
                            </div>

                            <div
                                role="button"
                                tabindex="0"
                                class="group flex-1 cursor-pointer rounded-2xl border border-gray-100 bg-white p-5 shadow-sm transition-all hover:border-blue-200 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500/40"
                                @click="openViewer(update)"
                                @keydown.enter="openViewer(update)"
                                @keydown.space.prevent="openViewer(update)"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold"
                                            :class="categoryMeta(update.category).badgeClass"
                                        >
                                            <n-icon size="13" :component="categoryMeta(update.category).icon" />
                                            {{ categoryMeta(update.category).label }}
                                        </span>
                                        <span v-if="update.author" class="inline-flex items-center gap-1.5 text-xs text-gray-500">
                                            <span class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-50 text-[9px] font-bold text-blue-600">
                                                {{ getInitials(update.author) }}
                                            </span>
                                            {{ update.author }}
                                        </span>
                                    </div>

                                    <div v-if="isDeveloper" class="shrink-0" @click.stop>
                                        <n-dropdown
                                            :options="updateMenuOptions"
                                            trigger="click"
                                            placement="bottom-end"
                                            @select="(key) => handleUpdateAction(key, update)"
                                        >
                                            <n-button quaternary circle size="small" title="Más acciones">
                                                <template #icon>
                                                    <n-icon size="18"><EllipsisVerticalOutline /></n-icon>
                                                </template>
                                            </n-button>
                                        </n-dropdown>
                                    </div>
                                </div>

                                <h2 class="mt-2.5 text-base font-bold leading-snug text-gray-900 sm:text-lg">
                                    {{ update.title || 'Actualización del sistema' }}
                                </h2>
                                <p v-if="update.summary" class="mt-1.5 text-sm leading-relaxed text-gray-600">
                                    {{ update.summary }}
                                </p>

                                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-3">
                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                                        <span class="inline-flex items-center gap-1.5">
                                            <n-icon size="14" class="text-gray-400"><FolderOpenOutline /></n-icon>
                                            {{ update.sections?.length || 0 }}
                                            {{ (update.sections?.length || 0) === 1 ? 'sección' : 'secciones' }}
                                        </span>
                                        <span class="inline-flex items-center gap-1.5">
                                            <n-icon size="14" class="text-gray-400"><ImagesOutline /></n-icon>
                                            {{ sectionMediaCount(update) }}
                                            {{ sectionMediaCount(update) === 1 ? 'archivo' : 'archivos' }}
                                        </span>
                                        <div v-if="update.viewers?.length" class="inline-flex items-center gap-2">
                                            <span class="text-xs text-gray-500">Visto por:</span>
                                            <div class="flex items-center -space-x-1.5">
                                                <span
                                                    v-for="viewer in visibleViewers(update)"
                                                    :key="viewer.id"
                                                    class="flex h-6 w-6 items-center justify-center rounded-full border-2 border-white text-[9px] font-bold ring-1 ring-gray-100"
                                                    :class="avatarClass(viewer.id)"
                                                    :title="viewer.name"
                                                >
                                                    {{ getInitials(viewer.name) }}
                                                </span>
                                                <span
                                                    v-if="update.viewers.length > MAX_VISIBLE_VIEWERS"
                                                    class="flex h-6 items-center justify-center rounded-full border-2 border-white bg-gray-100 px-1.5 text-[10px] font-semibold text-gray-600 ring-1 ring-gray-100"
                                                >
                                                    +{{ update.viewers.length - MAX_VISIBLE_VIEWERS }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <span class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 transition-all group-hover:gap-2">
                                        Ver novedad
                                        <n-icon size="14"><ChevronForwardOutline /></n-icon>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div
                v-else-if="updatesList.length"
                class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-gray-200 bg-white p-10 text-center"
            >
                <n-icon size="30" class="text-gray-300"><SearchOutline /></n-icon>
                <h3 class="mt-3 font-semibold text-gray-700">Sin resultados</h3>
                <p class="mt-1 text-sm text-gray-500">
                    No hay actualizaciones que coincidan con tu búsqueda o filtro.
                </p>
            </div>

            <div
                v-else
                class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-gray-200 bg-white p-10 text-center"
            >
                <div class="rounded-2xl bg-blue-50 p-3 text-blue-500">
                    <n-icon size="32"><MegaphoneOutline /></n-icon>
                </div>
                <h3 class="mt-3 font-semibold text-gray-700">Aún no hay actualizaciones</h3>
                <p class="mt-1 text-sm text-gray-500">
                    Cuando se publiquen novedades del ERP aparecerán aquí.
                </p>
                <n-button v-if="canCreate" size="small" type="primary" class="mt-4" @click="openCreateModal">
                    <template #icon><n-icon><AddOutline /></n-icon></template>
                    Publicar la primera
                </n-button>
            </div>
        </div>

        <!-- Visor de la novedad -->
        <n-modal v-model:show="showViewer" :auto-focus="false">
            <div
                v-if="showViewer && viewerUpdate"
                class="mx-auto w-[750px] max-w-[94vw] max-h-[94vh] overflow-y-auto rounded-[28px] border border-gray-100 bg-white text-gray-800 shadow-2xl"
            >
                <div class="p-6 sm:p-8">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
                                <n-icon size="14"><SparklesOutline /></n-icon>
                                Novedad
                            </span>
                            <h2 class="mt-3 text-2xl font-bold leading-tight text-gray-900 sm:text-3xl">
                                {{ viewerUpdate.title || 'Actualización del sistema' }}
                            </h2>
                            <p v-if="viewerUpdate.version" class="mt-1 text-sm text-gray-500 sm:text-base">
                                Versión {{ viewerUpdate.version }}
                            </p>
                            <p v-if="viewerUpdate.summary" class="mt-2 text-sm leading-relaxed text-gray-600">
                                {{ viewerUpdate.summary }}
                            </p>
                            <p class="mt-1 text-xs text-gray-400">
                                {{ viewerUpdate.created_at_formatted }}
                                <span v-if="viewerUpdate.author"> · {{ viewerUpdate.author }}</span>
                            </p>
                        </div>
                        <button
                            type="button"
                            class="flex items-center justify-center rounded-full bg-gray-100 p-2 text-gray-500 transition-colors hover:bg-gray-200"
                            title="Cerrar"
                            @click="closeViewer"
                        >
                            <n-icon size="20"><CloseOutline /></n-icon>
                        </button>
                    </div>

                    <div
                        v-if="activeMediaList.length"
                        class="mt-5 overflow-hidden rounded-2xl border border-gray-200 bg-gray-50"
                    >
                        <div class="relative flex h-[300px] items-center justify-center bg-gray-50 p-3">
                            <template v-if="activeMedia">
                                <video
                                    v-if="activeMedia.type === 'video'"
                                    :key="'video-' + activeMedia.id"
                                    :src="activeMedia.url"
                                    controls
                                    playsinline
                                    class="max-h-full w-auto max-w-full rounded-lg bg-black"
                                ></video>
                                <img
                                    v-else
                                    :key="'image-' + activeMedia.id"
                                    :src="activeMedia.url"
                                    :alt="activeMedia.name"
                                    class="max-h-full w-auto max-w-full cursor-zoom-in rounded-lg object-contain transition-transform hover:scale-[1.02]"
                                    title="Clic para ampliar"
                                    @click="openLightbox"
                                />
                            </template>

                            <template v-if="activeMediaList.length > 1">
                                <button
                                    type="button"
                                    class="absolute left-3 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full border border-gray-200 bg-white/90 text-gray-600 shadow transition-colors hover:bg-white"
                                    title="Anterior"
                                    @click="prevMedia"
                                >
                                    <n-icon size="20"><ChevronBackOutline /></n-icon>
                                </button>
                                <button
                                    type="button"
                                    class="absolute right-3 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full border border-gray-200 bg-white/90 text-gray-600 shadow transition-colors hover:bg-white"
                                    title="Siguiente"
                                    @click="nextMedia"
                                >
                                    <n-icon size="20"><ChevronForwardOutline /></n-icon>
                                </button>
                                <span class="absolute right-4 top-3 rounded-full border border-gray-200 bg-white/90 px-2 py-0.5 text-xs font-medium text-gray-600 shadow-sm">
                                    {{ viewerMediaIndex + 1 }} / {{ activeMediaList.length }}
                                </span>
                            </template>
                        </div>

                        <div
                            v-if="activeMediaList.length > 1"
                            class="flex gap-2 overflow-x-auto border-t border-gray-200 bg-gray-50 p-3"
                        >
                            <button
                                v-for="(media, index) in activeMediaList"
                                :key="media.id"
                                type="button"
                                class="relative h-16 w-20 shrink-0 overflow-hidden rounded-lg border-2 bg-white transition-all"
                                :class="index === viewerMediaIndex ? 'border-blue-500' : 'border-transparent opacity-60 hover:opacity-100'"
                                :title="media.name"
                                @click="viewerMediaIndex = index"
                            >
                                <img
                                    v-if="media.type !== 'video'"
                                    :src="media.url"
                                    :alt="media.name"
                                    class="h-full w-full object-cover"
                                />
                                <div v-else class="flex h-full w-full items-center justify-center bg-gray-900 text-white">
                                    <n-icon size="22"><VideocamOutline /></n-icon>
                                </div>
                            </button>
                        </div>
                    </div>

                    <div v-if="activeSection" class="mt-6">
                        <div class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-600 text-sm font-bold text-white">
                                {{ viewerSectionIndex + 1 }}
                            </span>
                            <div class="min-w-0">
                                <h3 class="text-lg font-bold text-gray-900">{{ activeSection.title }}</h3>
                                <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-gray-600">
                                    {{ activeSection.description }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-8 flex items-center justify-between gap-4 border-t border-gray-100 pt-5">
                        <div class="flex items-center gap-2">
                            <button
                                v-for="(section, index) in viewerUpdate.sections || []"
                                :key="section.id ?? index"
                                type="button"
                                class="h-2.5 rounded-full transition-all"
                                :class="index === viewerSectionIndex ? 'w-6 bg-blue-600' : 'w-2.5 bg-gray-200 hover:bg-gray-300'"
                                :title="section.title"
                                @click="goToSection(index)"
                            ></button>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                v-if="viewerSectionIndex > 0"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 transition-colors hover:bg-gray-50"
                                @click="prevSection"
                            >
                                <n-icon size="18"><ChevronBackOutline /></n-icon>
                                Anterior
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-blue-700"
                                @click="nextSection"
                            >
                                {{ isLastSection ? 'Finalizar' : 'Siguiente' }}
                                <n-icon v-if="!isLastSection" size="18"><ChevronForwardOutline /></n-icon>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </n-modal>

        <!-- Visor ampliado de imagen (misma pantalla) -->
        <n-modal v-model:show="showLightbox" :auto-focus="false">
            <div
                v-if="showLightbox && activeMedia && activeMedia.type !== 'video'"
                class="relative flex h-[92vh] w-[94vw] max-w-6xl items-center justify-center"
            >
                <img
                    :key="'lightbox-' + activeMedia.id"
                    :src="activeMedia.url"
                    :alt="activeMedia.name"
                    class="max-h-full max-w-full rounded-2xl object-contain shadow-2xl"
                />

                <button
                    type="button"
                    class="absolute right-0 top-0 flex items-center justify-center rounded-full bg-white/90 p-2 text-gray-700 shadow-lg transition-colors hover:bg-white"
                    title="Cerrar"
                    @click="closeLightbox"
                >
                    <n-icon size="22"><CloseOutline /></n-icon>
                </button>

                <template v-if="lightboxImages.length > 1">
                    <button
                        type="button"
                        class="absolute left-2 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-gray-700 shadow-lg transition-colors hover:bg-white"
                        title="Anterior"
                        @click="stepLightbox(-1)"
                    >
                        <n-icon size="24"><ChevronBackOutline /></n-icon>
                    </button>
                    <button
                        type="button"
                        class="absolute right-2 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-gray-700 shadow-lg transition-colors hover:bg-white"
                        title="Siguiente"
                        @click="stepLightbox(1)"
                    >
                        <n-icon size="24"><ChevronForwardOutline /></n-icon>
                    </button>
                    <span class="absolute bottom-2 left-1/2 -translate-x-1/2 rounded-full bg-black/60 px-3 py-1 text-xs font-medium text-white">
                        {{ lightboxPosition + 1 }} / {{ lightboxImages.length }}
                    </span>
                </template>
            </div>
        </n-modal>

        <!-- Modal de creación / edición -->
        <n-modal v-model:show="showFormModal" :mask-closable="!form.processing">
            <n-card
                style="width: 860px; max-width: 96vw;"
                :title="editingUpdate ? 'Editar actualización' : 'Nueva actualización'"
                :bordered="false"
                size="huge"
                closable
                @close="closeFormModal"
            >
                <div class="space-y-4 max-h-[68vh] overflow-y-auto pr-1">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-sm font-medium text-gray-700">
                                Título <span class="text-xs font-normal text-gray-400">(opcional)</span>
                            </label>
                            <n-input
                                v-model:value="form.title"
                                placeholder="Ej. Nueva pestaña de Monitoreo en órdenes de servicio"
                                :status="form.errors.title ? 'error' : undefined"
                            />
                            <p v-if="form.errors.title" class="mt-1 text-xs text-red-500">{{ form.errors.title }}</p>
                            <p v-else class="mt-1 text-xs text-gray-400">
                                Si lo dejas vacío se mostrará como «Actualización del sistema».
                            </p>
                        </div>

                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700">
                                Versión <span class="text-xs font-normal text-gray-400">(opcional)</span>
                            </label>
                            <n-input
                                v-model:value="form.version"
                                placeholder="Ej. 1.1"
                                :status="form.errors.version ? 'error' : undefined"
                            />
                            <p v-if="form.errors.version" class="mt-1 text-xs text-red-500">{{ form.errors.version }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700">
                                Categoría <span class="text-red-500">*</span>
                            </label>
                            <select
                                v-model="form.category"
                                class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500"
                            >
                                <option value="new">Nueva función</option>
                                <option value="improvement">Mejora</option>
                                <option value="fix">Corrección</option>
                            </select>
                            <p v-if="form.errors.category" class="mt-1 text-xs text-red-500">{{ form.errors.category }}</p>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-sm font-medium text-gray-700">
                                Resumen <span class="text-xs font-normal text-gray-400">(opcional)</span>
                            </label>
                            <n-input
                                v-model:value="form.summary"
                                type="textarea"
                                placeholder="Resumen breve de los cambios implementados en esta versión..."
                                :autosize="{ minRows: 2, maxRows: 4 }"
                                :status="form.errors.summary ? 'error' : undefined"
                            />
                            <p v-if="form.errors.summary" class="mt-1 text-xs text-red-500">{{ form.errors.summary }}</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-gray-800">Secciones</p>
                            <p class="text-xs text-gray-400">
                                Cada sección se muestra como una diapositiva dentro de la novedad.
                            </p>
                        </div>
                        <n-button size="small" secondary type="primary" @click="addSection">
                            <template #icon><n-icon><AddOutline /></n-icon></template>
                            Agregar sección
                        </n-button>
                    </div>

                    <p v-if="form.errors.sections" class="text-xs text-red-500">{{ form.errors.sections }}</p>

                    <div class="space-y-3">
                        <div
                            v-for="(section, index) in editorSections"
                            :key="section.key"
                            class="rounded-xl border border-gray-200 bg-gray-50/60 p-4"
                        >
                            <div class="mb-3 flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-2 text-sm font-semibold text-gray-700">
                                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">
                                        {{ index + 1 }}
                                    </span>
                                    Sección {{ index + 1 }}
                                </span>
                                <div class="flex items-center gap-1">
                                    <n-button
                                        size="tiny"
                                        quaternary
                                        :disabled="index === 0"
                                        title="Subir sección"
                                        @click="moveSection(index, -1)"
                                    >
                                        <template #icon><n-icon><ArrowUpOutline /></n-icon></template>
                                    </n-button>
                                    <n-button
                                        size="tiny"
                                        quaternary
                                        :disabled="index === editorSections.length - 1"
                                        title="Bajar sección"
                                        @click="moveSection(index, 1)"
                                    >
                                        <template #icon><n-icon><ArrowDownOutline /></n-icon></template>
                                    </n-button>
                                    <n-button
                                        size="tiny"
                                        quaternary
                                        type="error"
                                        :disabled="editorSections.length <= 1"
                                        title="Eliminar sección"
                                        @click="removeSection(index)"
                                    >
                                        <template #icon><n-icon><TrashOutline /></n-icon></template>
                                    </n-button>
                                </div>
                            </div>

                            <div class="space-y-3">
                                <div>
                                    <label class="mb-1 block text-sm font-medium text-gray-700">
                                        Título <span class="text-red-500">*</span>
                                    </label>
                                    <n-input
                                        v-model:value="section.title"
                                        placeholder="Ej. Monitoreo en tiempo real"
                                        :status="sectionFieldError(index, 'title') ? 'error' : undefined"
                                    />
                                    <p v-if="sectionFieldError(index, 'title')" class="mt-1 text-xs text-red-500">
                                        {{ sectionFieldError(index, 'title') }}
                                    </p>
                                </div>

                                <div>
                                    <label class="mb-1 block text-sm font-medium text-gray-700">
                                        Descripción <span class="text-red-500">*</span>
                                    </label>
                                    <n-input
                                        v-model:value="section.description"
                                        type="textarea"
                                        placeholder="Describe los cambios de esta sección..."
                                        :autosize="{ minRows: 3, maxRows: 8 }"
                                        :status="sectionFieldError(index, 'description') ? 'error' : undefined"
                                    />
                                    <p v-if="sectionFieldError(index, 'description')" class="mt-1 text-xs text-red-500">
                                        {{ sectionFieldError(index, 'description') }}
                                    </p>
                                </div>

                                <div>
                                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                        <label class="text-sm font-medium text-gray-700">
                                            Fotografías y videos
                                            <span class="text-xs font-normal text-gray-400">
                                                ({{ mediaCount(section) }}/{{ MAX_MEDIA }})
                                            </span>
                                        </label>
                                        <label
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-md border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-600 transition-colors hover:bg-blue-100"
                                            :class="mediaCount(section) >= MAX_MEDIA ? 'pointer-events-none opacity-50' : ''"
                                        >
                                            <n-icon size="14"><ImageOutline /></n-icon>
                                            Agregar archivos
                                            <input
                                                type="file"
                                                accept="image/*,video/*"
                                                multiple
                                                class="hidden"
                                                :disabled="mediaCount(section) >= MAX_MEDIA"
                                                @change="onMediaSelected(section, $event)"
                                            />
                                        </label>
                                    </div>

                                    <div
                                        v-if="section.existingMedia.length || section.newMedia.length"
                                        class="grid grid-cols-2 gap-3 sm:grid-cols-4"
                                    >
                                        <div
                                            v-for="(media, mediaIndex) in section.existingMedia"
                                            :key="'existing-' + media.id"
                                            class="relative overflow-hidden rounded-lg border border-gray-200 bg-white"
                                        >
                                            <video
                                                v-if="media.type === 'video'"
                                                :src="media.url"
                                                muted
                                                playsinline
                                                preload="metadata"
                                                class="h-24 w-full object-cover"
                                            ></video>
                                            <img
                                                v-else
                                                :src="media.url"
                                                :alt="media.name"
                                                class="h-24 w-full object-cover"
                                            />
                                            <button
                                                type="button"
                                                class="absolute right-1 top-1 rounded-full bg-black/60 p-1 text-white transition-colors hover:bg-black/80"
                                                title="Quitar archivo"
                                                @click="removeExistingMedia(section, mediaIndex)"
                                            >
                                                <n-icon size="14"><CloseOutline /></n-icon>
                                            </button>
                                        </div>

                                        <div
                                            v-for="(media, mediaIndex) in section.newMedia"
                                            :key="'new-' + mediaIndex"
                                            class="relative overflow-hidden rounded-lg border border-blue-200 bg-white"
                                        >
                                            <video
                                                v-if="media.type === 'video'"
                                                :src="media.url"
                                                muted
                                                playsinline
                                                preload="metadata"
                                                class="h-24 w-full object-cover"
                                            ></video>
                                            <img
                                                v-else
                                                :src="media.url"
                                                :alt="media.file.name"
                                                class="h-24 w-full object-cover"
                                            />
                                            <button
                                                type="button"
                                                class="absolute right-1 top-1 rounded-full bg-black/60 p-1 text-white transition-colors hover:bg-black/80"
                                                title="Quitar archivo"
                                                @click="removeNewMedia(section, mediaIndex)"
                                            >
                                                <n-icon size="14"><CloseOutline /></n-icon>
                                            </button>
                                        </div>
                                    </div>
                                    <p v-else class="text-xs italic text-gray-400">
                                        Sin archivos adjuntos.
                                    </p>

                                    <p v-if="sectionMediaError(index)" class="mt-1 text-xs text-red-500">
                                        {{ sectionMediaError(index) }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <template #footer>
                    <div class="flex justify-end gap-2">
                        <n-button :disabled="form.processing" @click="closeFormModal">Cancelar</n-button>
                        <n-button type="primary" :loading="form.processing" @click="submit">
                            <template #icon><n-icon><SaveOutline /></n-icon></template>
                            {{ editingUpdate ? 'Guardar cambios' : 'Publicar actualización' }}
                        </n-button>
                    </div>
                </template>
            </n-card>
        </n-modal>
    </AppLayout>
</template>
