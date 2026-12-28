<script setup>
import { computed, ref } from 'vue';
import { NButton, NCard, NEmpty, NIcon, NModal } from 'naive-ui';
import {
    AttachOutline,
    CloudDownloadOutline,
    CubeOutline,
    DocumentTextOutline,
    ImageOutline,
    OpenOutline,
} from '@vicons/ionicons5';

const props = defineProps({
    product: { type: Object, default: null },
    size: { type: Number, default: 40 },
    overlay: { type: Boolean, default: false },
    showFiles: { type: Boolean, default: true },
});

const showImageModal = ref(false);
const showFilesModal = ref(false);

const imageUrl = computed(() => props.product?.image_url || '');
const attachments = computed(() => props.product?.attachments || []);
const hasAttachments = computed(() => props.showFiles && attachments.value.length > 0);

const openImage = () => {
    if (!imageUrl.value) return;
    showImageModal.value = true;
};

const openFileInNewTab = (url) => {
    if (!url) return;
    window.open(url, '_blank', 'noopener,noreferrer');
};

const downloadFile = async (file) => {
    if (!file?.url) return;
    try {
        const response = await fetch(file.url);
        if (!response.ok) throw new Error('No se pudo descargar el archivo');
        const blob = await response.blob();
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = file.name || 'archivo';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(link.href);
    } catch (error) {
        openFileInNewTab(file.url);
    }
};

const getFileIcon = (mimeType) => {
    if (mimeType && mimeType.includes('image')) return ImageOutline;
    if (mimeType && mimeType.includes('pdf')) return DocumentTextOutline;
    return AttachOutline;
};
</script>

<template>
    <div v-if="overlay" class="relative inline-flex flex-shrink-0">
        <button
            v-if="imageUrl"
            type="button"
            class="overflow-hidden rounded-lg border border-gray-200 bg-gray-50 transition hover:opacity-85"
            :style="{ width: `${size}px`, height: `${size}px` }"
            title="Ver imagen en grande"
            @click.stop="openImage"
        >
            <img :src="imageUrl" :alt="product?.name || 'Producto'" class="h-full w-full object-cover" />
        </button>
        <div
            v-else
            class="flex items-center justify-center rounded-lg border border-dashed border-gray-200 bg-gray-50 text-gray-300"
            :style="{ width: `${size}px`, height: `${size}px` }"
        >
            <n-icon :size="Math.min(28, size * 0.55)"><CubeOutline /></n-icon>
        </div>

        <n-button
            v-if="hasAttachments"
            circle
            size="tiny"
            secondary
            type="info"
            class="absolute -right-1.5 -top-1.5 shadow-sm"
            title="Ver archivos"
            @click.stop="showFilesModal = true"
        >
            <template #icon><n-icon :size="13"><AttachOutline /></n-icon></template>
        </n-button>
    </div>

    <div v-else class="inline-flex flex-shrink-0 items-center gap-1.5">
        <button
            v-if="imageUrl"
            type="button"
            class="overflow-hidden rounded-lg border border-gray-200 bg-gray-50 transition hover:opacity-85"
            :style="{ width: `${size}px`, height: `${size}px` }"
            title="Ver imagen en grande"
            @click.stop="openImage"
        >
            <img :src="imageUrl" :alt="product?.name || 'Producto'" class="h-full w-full object-cover" />
        </button>
        <div
            v-else
            class="flex items-center justify-center rounded-lg border border-dashed border-gray-200 bg-gray-50 text-gray-300"
            :style="{ width: `${size}px`, height: `${size}px` }"
        >
            <n-icon :size="Math.min(24, size * 0.55)"><CubeOutline /></n-icon>
        </div>

        <n-button
            v-if="hasAttachments"
            circle
            size="tiny"
            secondary
            type="info"
            title="Ver archivos"
            @click.stop="showFilesModal = true"
        >
            <template #icon><n-icon :size="14"><AttachOutline /></n-icon></template>
        </n-button>
    </div>

    <n-modal v-model:show="showImageModal">
        <n-card
            style="width: 92%; max-width: 720px; padding: 0; overflow: hidden; border-radius: 16px;"
            :bordered="false"
            class="bg-transparent shadow-none"
            role="dialog"
            aria-modal="true"
        >
            <img :src="imageUrl" :alt="product?.name || 'Producto'" class="block h-auto w-full rounded-lg object-contain" />
        </n-card>
    </n-modal>

    <n-modal v-model:show="showFilesModal">
        <n-card
            style="width: 92%; max-width: 600px;"
            :title="`Archivos · ${product?.name || ''}`"
            :bordered="false"
            size="huge"
            role="dialog"
            aria-modal="true"
            closable
            @close="showFilesModal = false"
        >
            <div v-if="attachments.length" class="max-h-[60vh] overflow-y-auto pr-1 space-y-2">
                <div
                    v-for="file in attachments"
                    :key="file.id"
                    class="flex items-center gap-3 rounded-xl border border-gray-100 bg-gray-50/60 p-3"
                >
                    <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-lg bg-white text-blue-500 shadow-sm">
                        <n-icon :size="20">
                            <component :is="getFileIcon(file.mime_type)" />
                        </n-icon>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-gray-700" :title="file.name">{{ file.name }}</p>
                        <p class="text-xs text-gray-400">{{ file.size }}</p>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <n-button size="small" secondary type="primary" @click="openFileInNewTab(file.url)">
                            <template #icon><n-icon :size="15"><OpenOutline /></n-icon></template>
                            Abrir
                        </n-button>
                        <n-button size="small" secondary type="info" @click="downloadFile(file)">
                            <template #icon><n-icon :size="15"><CloudDownloadOutline /></n-icon></template>
                            Descargar
                        </n-button>
                    </div>
                </div>
            </div>
            <n-empty v-else description="Este producto no tiene archivos vinculados" />
        </n-card>
    </n-modal>
</template>
