<?php

namespace Tests\Feature;

use App\Revisores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreaDatos;
use Tests\TestCase;

class RevisoresFuncionesTest extends TestCase
{
    use RefreshDatabase, CreaDatos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearConcursos();
    }

    public function test_cargar_correos_manual_crea_revisores_con_password_por_defecto()
    {
        $this->loginRevisor('Administrador');
        $this->post('/revisores/cargar-correos', ['correos_manual' => 'ana@x.mx, luis@x.mx', 'rol' => 'Revisor'])
            ->assertRedirect(route('revisores.index'))->assertSessionHas('success');
        $r = Revisores::where('correo', 'ana@x.mx')->first();
        $this->assertNotNull($r);
        $this->assertSame('Revisor', $r->rol);
        $this->assertTrue(\Hash::check('Concurso2026!', $r->contrasena));
        $this->assertNotNull(Revisores::where('correo', 'luis@x.mx')->first());
    }

    public function test_cargar_correo_con_password_explicita_y_actualiza_existente()
    {
        $this->loginRevisor('Administrador');
        $this->post('/revisores/cargar-correos', ['correos_manual' => 'ana@x.mx Clave123', 'rol' => 'Visualizador']);
        $this->post('/revisores/cargar-correos', ['correos_manual' => 'ANA@x.mx Nueva456', 'rol' => 'Revisor']);
        $this->assertSame(1, Revisores::where('correo', 'ana@x.mx')->count());
        $r = Revisores::where('correo', 'ana@x.mx')->first();
        $this->assertSame('Revisor', $r->rol);
        $this->assertTrue(\Hash::check('Nueva456', $r->contrasena));
    }

    public function test_cargar_desde_archivo_csv_e_ignora_invalidos()
    {
        $this->loginRevisor('Administrador');
        $f = UploadedFile::fake()->createWithContent('c.csv', "uno@x.mx\nbasura\ndos@x.mx");
        $this->post('/revisores/cargar-correos', ['archivo_correos' => $f, 'rol' => 'Revisor'])
            ->assertSessionHas('success');
        $this->assertNotNull(Revisores::where('correo', 'uno@x.mx')->first());
        $this->assertNotNull(Revisores::where('correo', 'dos@x.mx')->first());
        $this->assertSame(0, Revisores::where('correo', 'basura')->count());
    }

    public function test_cargar_correos_validaciones()
    {
        $this->loginRevisor('Administrador');
        $this->post('/revisores/cargar-correos', ['correos_manual' => 'a@x.mx'])->assertSessionHasErrors('rol');
        $this->post('/revisores/cargar-correos', ['correos_manual' => 'a@x.mx', 'rol' => 'Dios'])->assertSessionHasErrors('rol');
        $this->post('/revisores/cargar-correos', ['rol' => 'Revisor'])->assertSessionHas('error');
        $this->post('/revisores/cargar-correos', ['correos_manual' => 'sinarroba', 'rol' => 'Revisor'])->assertSessionHas('error');
        $f = UploadedFile::fake()->create('x.pdf', 10);
        $this->post('/revisores/cargar-correos', ['archivo_correos' => $f, 'rol' => 'Revisor'])->assertSessionHasErrors('archivo_correos');
    }

    public function test_revisor_no_puede_cargar_correos()
    {
        $this->loginRevisor('Revisor');
        $this->post('/revisores/cargar-correos', ['correos_manual' => 'a@x.mx', 'rol' => 'Administrador'])
            ->assertRedirect(route('revisores.lista-espera'));
        $this->assertSame(0, Revisores::where('correo', 'a@x.mx')->count());
    }

    public function test_exportar_csv_todos_con_bom_estatus_y_concursos()
    {
        $this->loginRevisor('Administrador');
        $this->crearAsistenteConValidacion('Aprobado', [$this->cid[0], $this->cid[1]]);
        $this->crearAsistenteConValidacion('Espera');
        $this->crearAsistenteConValidacion('Rechazado');
        $this->crearAsistente(); // sin documentos
        $r = $this->get('/revisores/participantes/exportar');
        $r->assertStatus(200);
        $csv = $r->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        foreach (['Inscrito', 'En revisión', 'Reenvío', 'Enviando'] as $e) {
            $this->assertStringContainsString($e, $csv);
        }
        $this->assertStringContainsString('Concurso Regional de Física, Concurso Regional de Matemáticas', $csv);
    }

    public function test_exportar_csv_protege_contra_inyeccion_de_formulas()
    {
        $this->loginRevisor('Administrador');
        $a = $this->crearAsistenteConValidacion('Aprobado', null, ['nombre' => '=HYPERLINK("http://mal")']);
        $csv = $this->get("/revisores/participantes/{$a->id}/exportar")->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_exportar_participante_inexistente_da_404()
    {
        $this->loginRevisor('Administrador');
        $this->get('/revisores/participantes/999999/exportar')->assertStatus(404);
    }

    public function test_listas_muestran_datos()
    {
        $this->loginRevisor('Administrador');
        $a = $this->crearAsistenteConValidacion('Espera', null, ['nombre' => 'Zoilo']);
        $b = $this->crearAsistenteConValidacion('Aprobado', null, ['nombre' => 'Aprobadito', 'folio' => '2026-100-001']);
        $this->get('/revisores/lista-espera')->assertSee('Zoilo')->assertDontSee('Aprobadito');
        $this->get('/revisores/lista-inscritos')->assertSee('Aprobadito')->assertSee('Sin autor');
        $this->get('/revisores/lista-asistentes')->assertStatus(200)->assertSee('Zoilo');
    }

    public function test_listas_sin_datos_no_fallan()
    {
        $this->loginRevisor('Administrador');
        foreach (['lista-espera', 'lista-asistentes', 'lista-inscritos', 'auditoria'] as $p) {
            $this->get("/revisores/$p")->assertStatus(200);
        }
        $this->get('/revisores/lista-inscritos')->assertSee('No hay alumnos inscritos');
    }

    public function test_asistente_sin_documentos_no_rompe_listas()
    {
        $this->loginRevisor('Administrador');
        $this->crearAsistente();
        foreach (['lista-espera', 'lista-asistentes', 'lista-inscritos'] as $p) {
            $this->get("/revisores/$p")->assertStatus(200);
        }
    }

    public function test_auditoria_filtros()
    {
        $adm = $this->loginRevisor('Administrador');
        $rev = $this->crearRevisor('Revisor');
        $a = $this->crearAsistenteConValidacion('Aprobado');
        $b = $this->crearAsistenteConValidacion('Rechazado');
        $a->documentos->validaciones()->update(['id_revisor' => $rev->id]);
        $this->get('/revisores/auditoria')->assertStatus(200);
        $this->get('/revisores/auditoria?estado=Aprobado')->assertStatus(200);
        $this->get('/revisores/auditoria?id_revisor=' . $rev->id)->assertStatus(200);
        $this->get('/revisores/auditoria?estado=Rechazado&id_revisor=' . $adm->id)->assertStatus(200);
    }

    public function test_ws_get_user_data_requiere_sesion_de_revisor()
    {
        $a = $this->crearAsistenteConValidacion('Espera');
        $this->get("/wsgetuserdata/{$a->id}")->assertRedirect();
    }

    public function test_ws_get_user_data()
    {
        $this->loginRevisor('Visualizador');
        $a = $this->crearAsistenteConValidacion('Espera');
        $sin = $this->crearAsistente();
        $this->get("/wsgetuserdata/{$a->id}")->assertStatus(200)->assertJsonCount(4);
        $this->get("/wsgetuserdata/{$sin->id}")->assertStatus(200)->assertJsonCount(2);
        $this->get('/wsgetuserdata/999999')->assertStatus(404);
    }

    public function test_ws_get_user_data_no_expone_contrasena()
    {
        $this->loginRevisor('Visualizador');
        $a = $this->crearAsistenteConValidacion('Espera');
        $this->assertStringNotContainsString('password123', $this->get("/wsgetuserdata/{$a->id}")->getContent());
    }
}
