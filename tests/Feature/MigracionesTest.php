<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Regresión del error reportado:
 *   SQLSTATE[42S02] Table 'concursofm.asistente_concurso' doesn't exist
 * La causa fue que 'revisores' se creaba dos veces y `php artisan migrate`
 * se detenía antes de llegar a 'asistente_concurso'.
 */
class MigracionesTest extends TestCase
{
    use DatabaseMigrations;

    public function test_existen_todas_las_tablas()
    {
        foreach (['users', 'password_resets', 'failed_jobs', 'asistentes', 'documentos', 'asesores',
                  'concursos', 'validaciones', 'revisores', 'asistente_concurso', 'eventos',
                  'validacion_definiciones'] as $tabla) {
            $this->assertTrue(Schema::hasTable($tabla), "Falta la tabla {$tabla}");
        }
    }

    public function test_tabla_pivote_tiene_las_columnas_que_usa_el_modelo()
    {
        $this->assertTrue(Schema::hasColumns('asistente_concurso', ['id_asistente', 'id_concurso']));
    }

    public function test_revisores_tiene_valores_por_defecto_y_rol()
    {
        $this->assertTrue(Schema::hasColumns('revisores', ['nombre', 'correo', 'contrasena', 'rol']));
        DB::table('revisores')->insert(['correo' => 'a@b.mx', 'contrasena' => 'x']);
        $r = DB::table('revisores')->first();
        $this->assertSame('Revisor', $r->rol);
        $this->assertSame('Revisor', $r->nombre);
    }

    public function test_migrate_es_idempotente_y_no_falla_si_se_ejecuta_otra_vez()
    {
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }

    public function test_se_puede_hacer_rollback_completo_y_volver_a_migrar()
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--force' => true]));
        $this->assertFalse(Schema::hasTable('asistente_concurso'));
        $this->assertFalse(Schema::hasTable('revisores'));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(Schema::hasTable('asistente_concurso'));
    }

    public function test_reparacion_de_una_base_a_medio_migrar()
    {
        // Reproduce el estado de la máquina afectada: revisores existe, pero faltan las migraciones posteriores.
        Schema::dropIfExists('asistente_concurso');
        Schema::dropIfExists('eventos');
        Schema::dropIfExists('validacion_definiciones');
        DB::table('migrations')->where('migration', 'like', '2021_02_17_044608%')
            ->orWhere('migration', 'like', '2021_02_17_201129%')
            ->orWhere('migration', 'like', '2021_02_18%')
            ->orWhere('migration', 'like', '2021_05_31%')->delete();

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(Schema::hasTable('asistente_concurso'));
        $this->assertTrue(Schema::hasTable('eventos'));
    }

}
