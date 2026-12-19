<?php

namespace App\Http\Controllers;

use App\Models\AppUpdate;
use App\Models\AppUpdateSection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AppUpdateController extends Controller
{
    public function index(): Response
    {
        $updates = AppUpdate::query()
            ->with(['sections.media', 'author:id,name', 'viewers:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (AppUpdate $update) {
                return [
                    'id' => $update->id,
                    'title' => $update->title,
                    'version' => $update->version,
                    'category' => $update->category ?: 'new',
                    'summary' => $update->summary,
                    'created_at' => $update->created_at?->toIso8601String(),
                    'created_at_formatted' => $this->formatDateLabel($update->created_at),
                    'created_at_short' => $update->created_at?->locale('es')->translatedFormat('j M. Y'),
                    'author' => $update->author?->name,
                    'viewers' => $update->viewers->map(fn ($viewer) => [
                        'id' => $viewer->id,
                        'name' => $viewer->name,
                    ])->values(),
                    'sections' => $update->sections->map(fn (AppUpdateSection $section) => [
                        'id' => $section->id,
                        'title' => $section->title,
                        'description' => $section->description,
                        'media' => $section->getMedia('media')->map(fn ($media) => [
                            'id' => $media->id,
                            'url' => $media->getUrl(),
                            'name' => $media->file_name,
                            'mime_type' => $media->mime_type,
                            'type' => str_starts_with((string) $media->mime_type, 'video/') ? 'video' : 'image',
                        ])->values(),
                    ])->values(),
                ];
            })
            ->values();

        return Inertia::render('Updates/Index', [
            'updates' => $updates,
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureDeveloper();

        $validated = $this->validatePayload($request);

        $update = AppUpdate::create([
            'title' => $this->nullableString($validated['title'] ?? null),
            'version' => $this->nullableString($validated['version'] ?? null),
            'category' => $validated['category'] ?? 'new',
            'summary' => $this->nullableString($validated['summary'] ?? null),
            'created_by' => Auth::id(),
        ]);

        $position = 0;

        foreach ($validated['sections'] as $index => $sectionData) {
            $section = $update->sections()->create([
                'title' => $sectionData['title'],
                'description' => $sectionData['description'] ?? null,
                'position' => $position++,
            ]);

            $this->attachMedia($section, $request, $index);
        }

        return back()->with('success', 'Actualización publicada correctamente.');
    }

    public function update(Request $request, AppUpdate $appUpdate)
    {
        $this->ensureDeveloper();

        $validated = $this->validatePayload($request);

        $appUpdate->update([
            'title' => $this->nullableString($validated['title'] ?? null),
            'version' => $this->nullableString($validated['version'] ?? null),
            'category' => $validated['category'] ?? ($appUpdate->category ?: 'new'),
            'summary' => $this->nullableString($validated['summary'] ?? null),
        ]);

        $existingSections = $appUpdate->sections()->with('media')->get()->keyBy('id');

        $payloadSectionIds = collect($validated['sections'])
            ->pluck('id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique();

        $removedSections = $existingSections->filter(
            fn (AppUpdateSection $section, $id) => ! $payloadSectionIds->contains((int) $id)
        );

        foreach ($removedSections as $section) {
            $section->clearMediaCollection('media');
            $section->delete();
        }

        $removeMediaIds = collect($validated['remove_media_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique();

        if ($removeMediaIds->isNotEmpty()) {
            $existingSections
                ->except($removedSections->keys()->all())
                ->flatMap(fn (AppUpdateSection $section) => $section->getMedia('media'))
                ->filter(fn ($media) => $removeMediaIds->contains((int) $media->id))
                ->each->delete();
        }

        $position = 0;

        foreach ($validated['sections'] as $index => $sectionData) {
            $existingId = isset($sectionData['id']) ? (int) $sectionData['id'] : null;
            $section = $existingId ? $existingSections->get($existingId) : null;

            if ($section) {
                $section->update([
                    'title' => $sectionData['title'],
                    'description' => $sectionData['description'] ?? null,
                    'position' => $position++,
                ]);
            } else {
                $section = $appUpdate->sections()->create([
                    'title' => $sectionData['title'],
                    'description' => $sectionData['description'] ?? null,
                    'position' => $position++,
                ]);
            }

            $this->attachMedia($section, $request, $index);
        }

        return back()->with('success', 'Actualización actualizada correctamente.');
    }

    public function markAsViewed(AppUpdate $appUpdate)
    {
        $userId = Auth::id();

        if ($userId) {
            $appUpdate->viewers()->syncWithoutDetaching([$userId]);
        }

        return back();
    }

    public function destroy(AppUpdate $appUpdate)
    {
        $this->ensureDeveloper();

        foreach ($appUpdate->sections()->get() as $section) {
            $section->clearMediaCollection('media');
            $section->delete();
        }

        $appUpdate->delete();

        return back()->with('success', 'Actualización eliminada correctamente.');
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'version' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'in:new,improvement,fix'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'sections' => ['required', 'array', 'min:1'],
            'sections.*.id' => ['nullable', 'integer'],
            'sections.*.title' => ['required', 'string', 'max:255'],
            'sections.*.description' => ['required', 'string', 'max:20000'],
            'sections.*.media' => ['nullable', 'array', 'max:10'],
            'sections.*.media.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif,mp4,webm,mov,m4v', 'max:51200'],
            'remove_media_ids' => ['nullable', 'array'],
            'remove_media_ids.*' => ['integer'],
        ], [
            'title.max' => 'El título no puede exceder los 255 caracteres.',
            'version.max' => 'La versión no puede exceder los 50 caracteres.',
            'category.in' => 'Selecciona una categoría válida.',
            'summary.max' => 'El resumen no puede exceder los 2000 caracteres.',
            'sections.required' => 'Agrega al menos una sección.',
            'sections.min' => 'Agrega al menos una sección.',
            'sections.*.title.required' => 'El título de cada sección es obligatorio.',
            'sections.*.description.required' => 'La descripción de cada sección es obligatoria.',
            'sections.*.media.max' => 'Puedes subir hasta 10 archivos por sección.',
            'sections.*.media.*.mimes' => 'Solo se permiten imágenes (JPG, PNG, WEBP, GIF) o videos (MP4, WEBM, MOV, M4V).',
            'sections.*.media.*.max' => 'Cada archivo debe pesar como máximo 50 MB.',
        ]);
    }

    private function attachMedia(AppUpdateSection $section, Request $request, int|string $sectionIndex): void
    {
        $files = $request->file("sections.{$sectionIndex}.media", []);

        if (! is_array($files)) {
            $files = [$files];
        }

        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $section->addMedia($file)->toMediaCollection('media');
            }
        }
    }

    private function ensureDeveloper(): void
    {
        abort_unless((int) Auth::id() === 1, 403, 'Solo el desarrollador puede gestionar las actualizaciones.');
    }

    private function nullableString(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === '' ? null : $value;
    }

    private function formatDateLabel(?Carbon $date): string
    {
        if (! $date) {
            return '';
        }

        return $date->locale('es')->translatedFormat('j \d\e F \d\e Y');
    }
}
