<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Vite;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // ESTA ES LA CLAVE:
        // Le decimos a Laravel: "No busques una carpeta 'public', 
        // la carpeta pública es la misma carpeta base donde estoy corriendo (public_html)".

        // ! Descomentar la linea de abajo para subirlo a producción / Comentarla si se trabajará en local        
        // $this->app->usePublicPath($this->app->basePath());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Como ya definimos arriba que nuestra "public" es la raíz del proyecto,
        // ahora solo le decimos que busque en la carpeta 'build' dentro de ahí.
        // Ruta resultante: /home1/germanac/public_html/build

        // ! Descomentar la linea de abajo para subirlo a producción / Comentarla si se trabajará en local
        // Vite::useBuildDirectory('build');

        $this->configureDompdfFontDirectory();
    }

    /**
     * Dompdf necesita escribir la caché de métricas de fuentes (p. ej. Carlito del Anexo 2)
     * en un directorio existente y con permisos de escritura. En producción `storage/fonts`
     * puede no existir o no ser escribible por el usuario del servidor web; en ese caso se
     * usa un directorio alternativo dentro de storage o del directorio temporal del sistema.
     */
    private function configureDompdfFontDirectory(): void
    {
        $fontDir = config('dompdf.options.font_dir') ?: storage_path('fonts');
        $fontCache = config('dompdf.options.font_cache') ?: $fontDir;

        foreach (array_unique([$fontDir, $fontCache]) as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }

        if (is_dir($fontDir) && is_writable($fontDir) && is_dir($fontCache) && is_writable($fontCache)) {
            return;
        }

        $fallbacks = [
            storage_path('app/dompdf-fonts'),
            rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'spmx-dompdf-fonts',
        ];

        foreach ($fallbacks as $fallback) {
            if (!is_dir($fallback)) {
                @mkdir($fallback, 0775, true);
            }

            if (is_dir($fallback) && is_writable($fallback)) {
                config([
                    'dompdf.options.font_dir' => $fallback,
                    'dompdf.options.font_cache' => $fallback,
                ]);

                return;
            }
        }
    }
}