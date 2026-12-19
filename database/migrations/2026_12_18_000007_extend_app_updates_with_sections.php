<?php

use App\Models\AppUpdate;
use App\Models\AppUpdateSection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_update_sections')) {
            Schema::create('app_update_sections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('app_update_id')->constrained('app_updates')->cascadeOnDelete();
                $table->string('title');
                $table->text('description')->nullable();
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();
            });
        }

        Schema::table('app_updates', function (Blueprint $table) {
            $table->string('title')->nullable()->change();
            $table->string('version')->nullable()->after('title');
            $table->text('description')->nullable()->change();
        });

        $this->migrateExistingUpdates();

        if (Schema::hasColumn('app_updates', 'description')) {
            Schema::table('app_updates', function (Blueprint $table) {
                $table->dropColumn('description');
            });
        }

        if (Schema::hasColumn('app_updates', 'published_at')) {
            Schema::table('app_updates', function (Blueprint $table) {
                $table->dropColumn('published_at');
            });
        }
    }

    public function down(): void
    {
        Schema::table('app_updates', function (Blueprint $table) {
            if (! Schema::hasColumn('app_updates', 'description')) {
                $table->text('description')->nullable();
            }
            if (! Schema::hasColumn('app_updates', 'published_at')) {
                $table->date('published_at')->nullable();
            }
        });

        if (Schema::hasTable('app_update_sections')) {
            $updates = DB::table('app_updates')->orderBy('id')->get();

            foreach ($updates as $update) {
                $sections = DB::table('app_update_sections')
                    ->where('app_update_id', $update->id)
                    ->orderBy('position')
                    ->orderBy('id')
                    ->get();

                $first = $sections->first();

                DB::table('app_updates')->where('id', $update->id)->update([
                    'description' => $first?->description,
                    'published_at' => $update->created_at ? substr($update->created_at, 0, 10) : null,
                ]);

                $sectionIds = $sections->pluck('id');

                if ($sectionIds->isNotEmpty()) {
                    DB::table('media')
                        ->where('model_type', AppUpdateSection::class)
                        ->whereIn('model_id', $sectionIds)
                        ->update([
                            'model_type' => AppUpdate::class,
                            'model_id' => $update->id,
                            'collection_name' => 'images',
                        ]);
                }
            }

            Schema::dropIfExists('app_update_sections');
        }

        if (Schema::hasColumn('app_updates', 'version')) {
            Schema::table('app_updates', function (Blueprint $table) {
                $table->dropColumn('version');
            });
        }

        DB::table('app_updates')->whereNull('title')->update(['title' => '']);

        Schema::table('app_updates', function (Blueprint $table) {
            $table->string('title')->nullable(false)->change();
        });
    }

    private function migrateExistingUpdates(): void
    {
        $updates = DB::table('app_updates')->orderBy('id')->get();

        foreach ($updates as $update) {
            $mediaQuery = DB::table('media')
                ->where('model_type', AppUpdate::class)
                ->where('model_id', $update->id);

            $hasMedia = (clone $mediaQuery)->exists();

            if (blank($update->description) && ! $hasMedia) {
                continue;
            }

            $sectionId = DB::table('app_update_sections')->insertGetId([
                'app_update_id' => $update->id,
                'title' => $update->title ?: 'Detalles',
                'description' => $update->description,
                'position' => 0,
                'created_at' => $update->created_at ?? now(),
                'updated_at' => $update->updated_at ?? now(),
            ]);

            $mediaQuery->update([
                'model_type' => AppUpdateSection::class,
                'model_id' => $sectionId,
                'collection_name' => 'media',
            ]);
        }
    }
};
