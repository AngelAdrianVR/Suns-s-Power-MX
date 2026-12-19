<?php

namespace Tests\Feature;

use App\Models\AppUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AppUpdateSectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function makeUserWithPermissions(array $permissions): User
    {
        $user = User::factory()->create();

        foreach ($permissions as $name) {
            $permission = Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['description' => 'Test permission', 'module' => 'Actualizaciones']
            );

            $user->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user;
    }

    private function fakePng(string $name = 'captura.png'): UploadedFile
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function fakeMp4(string $name = 'demo.mp4'): UploadedFile
    {
        $bytes = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free";

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    public function test_store_creates_update_with_optional_title_and_sections_media(): void
    {
        $user = $this->makeUserWithPermissions(['updates.create']);

        $response = $this->actingAs($user)->post(route('updates.store'), [
            'title' => '',
            'version' => '1.1',
            'category' => 'improvement',
            'summary' => 'Resumen de prueba',
            'sections' => [
                [
                    'title' => 'Sección uno',
                    'description' => 'Descripción uno',
                    'media' => [$this->fakePng('captura.png')],
                ],
                [
                    'title' => 'Sección dos',
                    'description' => 'Descripción dos',
                ],
            ],
        ]);

        $response->assertRedirect();

        $update = AppUpdate::with('sections.media')->firstOrFail();

        $this->assertNull($update->title);
        $this->assertSame('1.1', $update->version);
        $this->assertSame('improvement', $update->category);
        $this->assertSame('Resumen de prueba', $update->summary);
        $this->assertSame($user->id, $update->created_by);
        $this->assertCount(2, $update->sections);
        $this->assertSame(['Sección uno', 'Sección dos'], $update->sections->pluck('title')->all());
        $this->assertSame([0, 1], $update->sections->pluck('position')->all());
        $this->assertCount(1, $update->sections->first()->getMedia('media'));
        $this->assertSame('image/png', $update->sections->first()->getMedia('media')->first()->mime_type);
    }

    public function test_store_requires_at_least_one_section(): void
    {
        $user = $this->makeUserWithPermissions(['updates.create']);

        $response = $this->actingAs($user)->from(route('updates.index'))->post(route('updates.store'), [
            'title' => 'Prueba',
            'sections' => [],
        ]);

        $response->assertSessionHasErrors('sections');
        $this->assertDatabaseCount('app_updates', 0);
    }

    public function test_index_returns_updates_with_their_sections_and_media(): void
    {
        $user = $this->makeUserWithPermissions(['updates.index']);

        $update = AppUpdate::create([
            'title' => 'Versión inicial',
            'version' => '1.0',
            'category' => 'fix',
            'summary' => 'Resumen de la versión',
            'created_by' => $user->id,
        ]);

        $section = $update->sections()->create([
            'title' => 'Sección principal',
            'description' => 'Detalles',
            'position' => 0,
        ]);

        $section->addMedia($this->fakePng('foto.png'))->toMediaCollection('media');

        $response = $this->actingAs($user)->get(route('updates.index'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Updates/Index')
            ->has('updates', 1)
            ->where('updates.0.title', 'Versión inicial')
            ->where('updates.0.version', '1.0')
            ->where('updates.0.category', 'fix')
            ->where('updates.0.summary', 'Resumen de la versión')
            ->where('updates.0.sections.0.title', 'Sección principal')
            ->where('updates.0.sections.0.media.0.type', 'image')
            ->where('updates.0.sections.0.media.0.mime_type', 'image/png')
        );
    }

    public function test_update_replaces_sections_and_media_and_destroy_removes_everything(): void
    {
        $user = $this->makeUserWithPermissions(['updates.edit', 'updates.delete']);

        $update = AppUpdate::create([
            'title' => 'Original',
            'version' => '1.0',
            'created_by' => $user->id,
        ]);

        $sectionA = $update->sections()->create([
            'title' => 'Sección A',
            'description' => 'Desc A',
            'position' => 0,
        ]);

        $mediaA = $sectionA->addMedia($this->fakePng('vieja.png'))->toMediaCollection('media');

        $sectionB = $update->sections()->create([
            'title' => 'Sección B',
            'description' => 'Desc B',
            'position' => 1,
        ]);

        $sectionB->addMedia($this->fakePng('otra.png'))->toMediaCollection('media');

        $response = $this->actingAs($user)->post(route('updates.update', $update), [
            'title' => 'Actualizada',
            'version' => '1.1',
            'sections' => [
                [
                    'id' => $sectionA->id,
                    'title' => 'Sección A editada',
                    'description' => 'Desc A editada',
                    'media' => [$this->fakeMp4('demo.mp4')],
                ],
                [
                    'title' => 'Sección nueva',
                    'description' => 'Desc nueva',
                ],
            ],
            'remove_media_ids' => [$mediaA->id],
        ]);

        $response->assertRedirect();

        $update->refresh();

        $this->assertSame('Actualizada', $update->title);
        $this->assertSame('1.1', $update->version);
        $this->assertSame(['Sección A editada', 'Sección nueva'], $update->sections()->pluck('title')->all());
        $this->assertDatabaseMissing('app_update_sections', ['id' => $sectionB->id]);
        $this->assertDatabaseMissing('media', ['id' => $mediaA->id]);

        $newMedia = $update->sections()->first()->getMedia('media');
        $this->assertCount(1, $newMedia);
        $this->assertSame('video/mp4', $newMedia->first()->mime_type);

        $response = $this->actingAs($user)->delete(route('updates.destroy', $update));

        $response->assertRedirect();
        $this->assertDatabaseMissing('app_updates', ['id' => $update->id]);
        $this->assertDatabaseCount('app_update_sections', 0);
        $this->assertDatabaseCount('media', 0);
    }

    public function test_user_can_mark_update_as_viewed_only_once(): void
    {
        $user = $this->makeUserWithPermissions(['updates.index']);

        $update = AppUpdate::create([
            'title' => 'Para ver',
            'version' => '1.0',
            'category' => 'new',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)->post(route('updates.mark-viewed', $update))->assertRedirect();
        $this->assertDatabaseHas('app_update_views', [
            'app_update_id' => $update->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)->post(route('updates.mark-viewed', $update))->assertRedirect();
        $this->assertDatabaseCount('app_update_views', 1);

        $response = $this->actingAs($user)->get(route('updates.index'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('updates', 1)
            ->where('updates.0.viewers.0.id', $user->id)
            ->where('updates.0.viewers.0.name', $user->name)
        );
    }

    public function test_only_developer_can_manage_updates(): void
    {
        $this->makeUserWithPermissions(['updates.index']);
        $other = $this->makeUserWithPermissions(['updates.create', 'updates.edit', 'updates.delete']);

        $this->assertNotSame(1, $other->id);

        $update = AppUpdate::create([
            'title' => 'Existente',
            'version' => '1.0',
            'category' => 'new',
            'created_by' => 1,
        ]);

        $this->actingAs($other)->post(route('updates.store'), [
            'sections' => [['title' => 'X', 'description' => 'Y']],
        ])->assertForbidden();

        $this->actingAs($other)->post(route('updates.update', $update), [
            'sections' => [['title' => 'X', 'description' => 'Y']],
        ])->assertForbidden();

        $this->actingAs($other)->delete(route('updates.destroy', $update))->assertForbidden();

        $this->assertDatabaseHas('app_updates', ['id' => $update->id, 'title' => 'Existente']);
    }

    public function test_sections_validate_required_fields_and_file_types(): void
    {
        $user = $this->makeUserWithPermissions(['updates.create']);

        $response = $this->actingAs($user)->from(route('updates.index'))->post(route('updates.store'), [
            'sections' => [
                [
                    'title' => '',
                    'description' => '',
                    'media' => [UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf')],
                ],
            ],
        ]);

        $response->assertSessionHasErrors([
            'sections.0.title',
            'sections.0.description',
            'sections.0.media.0',
        ]);

        $this->assertDatabaseCount('app_updates', 0);
        $this->assertDatabaseCount('app_update_sections', 0);
    }
}
