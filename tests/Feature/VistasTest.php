<?php

namespace Tests\Feature;

use Tests\TestCase;

class VistasTest extends TestCase
{
    /**
     * Compila cada plantilla *.blade.php y verifica que el PHP resultante sea sintácticamente válido.
     * Detecta @if/@foreach sin cerrar y marcadores de conflicto de git olvidados.
     *
     * @dataProvider plantillas
     */
    public function test_la_plantilla_compila_y_es_php_valido($ruta)
    {
        $contenido = file_get_contents($ruta);
        $this->assertNotRegExp('/^\s*(<{7} |={7}\s*$|>{7} )/m', $contenido,
            "$ruta contiene marcadores de conflicto de git");

        $php = $this->app['blade.compiler']->compileString($contenido);
        $tmp = tempnam(sys_get_temp_dir(), 'blade');
        file_put_contents($tmp, $php);
        exec('php -l ' . escapeshellarg($tmp) . ' 2>&1', $salida, $codigo);
        @unlink($tmp);
        $this->assertSame(0, $codigo, "$ruta no compila: " . implode("\n", $salida));
    }

    public function plantillas()
    {
        $base = __DIR__ . '/../../resources/views';
        foreach ((new \Symfony\Component\Finder\Finder)->files()->in($base) as $f) {
            if (substr($f->getFilename(), -10) === '.blade.php' && strpos($f->getFilename(), '.blade.blade') === false) {
                yield str_replace($base . '/', '', $f->getPathname()) => [$f->getPathname()];
            }
        }
    }

    public function test_no_hay_marcadores_de_conflicto_en_el_codigo_fuente()
    {
        $raiz = realpath(__DIR__ . '/../..');
        $malos = [];
        foreach (['app', 'routes', 'config', 'database', 'resources', 'public/js'] as $dir) {
            foreach ((new \Symfony\Component\Finder\Finder)->files()->in("$raiz/$dir") as $f) {
                if (!preg_match('/\.(php|js|css|json|md|env)$/', $f->getFilename())) continue;
                if (preg_match('/^\s*(<{7} |={7}\s*$|>{7} )/m', file_get_contents($f->getPathname()))) {
                    $malos[] = $f->getRelativePathname();
                }
            }
        }
        $this->assertSame([], $malos, 'Archivos con marcadores de conflicto: ' . implode(', ', $malos));
    }
}
