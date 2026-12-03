<?php

namespace Tests\Feature;

use App\Asistente;
use App\Concursos;
use App\Validaciones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreaDatos;
use Tests\TestCase;

class RelacionesTest extends TestCase
{
    use RefreshDatabase, CreaDatos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearConcursos();
    }

    public function test_asistente_concursos_usa_la_tabla_pivote()
    {
        $a = $this->crearAsistente();
        $a->concursos()->attach([$this->cid[0], $this->cid[1]]);
        $this->assertCount(2, $a->fresh()->concursos);
        $this->assertSame(['Concurso Regional de Física', 'Concurso Regional de Matemáticas'],
            $a->concursos->pluck('nombre')->all());
    }

    public function test_concurso_asistentes_relacion_inversa()
    {
        $a = $this->crearAsistente();
        $b = $this->crearAsistente();
        $a->concursos()->attach($this->cid[0]);
        $b->concursos()->attach($this->cid[0]);
        $this->assertCount(2, Concursos::find($this->cid[0])->asistentes);
    }

    public function test_documentos_devuelve_el_mas_reciente()
    {
        $a = $this->crearAsistenteConValidacion();
        $nuevo = new \App\Documentos(['foto_asistente' => 'n.png', 'constancia_escuela' => 'n.jpg', 'fecha_creacion' => 'x']);
        $a->documentos()->save($nuevo);
        $this->assertSame($nuevo->id, $a->fresh()->documentos->id);
    }

    public function test_validaciones_y_revisor()
    {
        $r = $this->crearRevisor();
        $a = $this->crearAsistenteConValidacion();
        $v = $a->documentos->validaciones->first();
        $v->id_revisor = $r->id;
        $v->save();
        $this->assertSame($r->id, $v->fresh()->revisor->id);
        $this->assertSame($a->id, $v->documento->asistente->id);
        $this->assertCount(1, $r->validaciones);
    }

    public function test_cascada_al_borrar_asistente()
    {
        $a = $this->crearAsistenteConValidacion();
        $docId = $a->documentos->id;
        // validaciones.id_documento no tiene onDelete cascade: se borra primero
        DB::table('validaciones')->where('id_documento', $docId)->delete();
        $a->delete();
        $this->assertSame(0, DB::table('asistente_concurso')->count());
        $this->assertSame(0, DB::table('documentos')->count());
    }

    public function test_asesor_relacion()
    {
        $a = $this->crearAsistente();
        \App\Asesor::create(['id_asistente' => $a->id, 'nombre' => 'Prof', 'apellido_paterno' => '', 'apellido_materno' => '',
            'correo_electronico' => 'p@x.mx', 'telefono' => 0, 'escuela_origen' => 'E']);
        $this->assertSame('Prof', $a->fresh()->asesor->nombre);
    }

    public function test_crear_validacion_sin_estado_usa_el_valor_por_defecto()
    {
        // Documentos::validaciones()->create([$id]) (usado en el registro de documentos) no manda 'estado'.
        $a = $this->crearAsistenteConValidacion();
        $v = $a->documentos->validaciones()->create([$a->documentos->id]);
        $this->assertSame('Espera', $v->fresh()->estado);
    }
}
