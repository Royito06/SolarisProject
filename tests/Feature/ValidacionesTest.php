<?php

namespace Tests\Feature;

use App\Mail\NotificacionValidacionAprobada;
use App\Mail\NotificacionValidacionRechazada;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaDatos;
use Tests\TestCase;

class ValidacionesTest extends TestCase
{
    use RefreshDatabase, CreaDatos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearConcursos();
        Mail::fake();
    }

    private function valId($a)
    {
        return $a->fresh()->documentos->validaciones()->first()->id;
    }

    public function test_pantalla_de_validacion_se_muestra()
    {
        $this->loginRevisor('Revisor');
        $a = $this->crearAsistenteConValidacion();
        $this->get("/revisores/{$a->id}/validacion")->assertStatus(200);
    }

    public function test_validacion_de_asistente_sin_documentos_redirige_con_aviso()
    {
        $this->loginRevisor('Revisor');
        $a = $this->crearAsistente();
        $this->get("/revisores/{$a->id}/validacion")->assertRedirect(route('revisores.lista-espera'))->assertSessionHas('jsAlert');
    }

    public function test_aprobar_genera_folio_guarda_revisor_y_envia_correo()
    {
        $rev = $this->loginRevisor('Revisor');
        $a = $this->crearAsistenteConValidacion('Espera', [$this->cid[0], $this->cid[1]]);
        $id = $this->valId($a);
        $this->put("/revisores/{$id}", [])->assertRedirect(route('revisores.lista-espera'))->assertSessionHas('notification');
        $v = \App\Validaciones::find($id);
        $this->assertSame('Aprobado', $v->estado);
        $this->assertSame($rev->id, $v->id_revisor);
        $a = $a->fresh();
        $this->assertRegExp('/^\d{4}-110-\d{3}$/', $a->folio);
        $this->assertNotNull($a->fecha_registro_aceptado);
        Mail::assertSent(NotificacionValidacionAprobada::class, 1);
    }

    public function test_el_folio_de_un_asistente_ya_con_folio_no_cambia()
    {
        $this->loginRevisor('Administrador');
        $a = $this->crearAsistenteConValidacion();
        $a->forceFill(['folio' => 'FIJO-1'])->save();
        $this->put('/revisores/' . $this->valId($a), []);
        $this->assertSame('FIJO-1', $a->fresh()->folio);
    }

    public function test_folios_consecutivos_no_se_repiten()
    {
        $this->loginRevisor('Administrador');
        $a = $this->crearAsistenteConValidacion();
        $b = $this->crearAsistenteConValidacion();
        $this->put('/revisores/' . $this->valId($a), []);
        $this->put('/revisores/' . $this->valId($b), []);
        $this->assertNotSame($a->fresh()->folio, $b->fresh()->folio);
    }

    public function test_rechazar_con_motivos()
    {
        $rev = $this->loginRevisor('Revisor');
        $a = $this->crearAsistenteConValidacion();
        $id = $this->valId($a);
        $this->put("/revisores/{$id}", ['fotoRechazo' => 'foto', 'textoFotoRechazo' => 'Borrosa',
            'constanciaRechazo' => 'constancia', 'textoConstanciaRechazo' => 'Ilegible'])
            ->assertRedirect(route('revisores.lista-espera'));
        $v = \App\Validaciones::find($id);
        $this->assertSame('Rechazado', $v->estado);
        $this->assertSame('foto, constancia', $v->doc_rechazado);
        $this->assertStringContainsString('Borrosa', $v->comentario);
        $this->assertStringContainsString('Ilegible', $v->comentario);
        $this->assertSame($rev->id, $v->id_revisor);
        $this->assertNull($a->fresh()->folio);
        Mail::assertSent(NotificacionValidacionRechazada::class, 1);
    }

    public function test_rechazar_sin_motivo_no_cambia_el_estado()
    {
        $this->loginRevisor('Revisor');
        $a = $this->crearAsistenteConValidacion();
        $id = $this->valId($a);
        $this->put("/revisores/{$id}", ['fotoRechazo' => 'foto', 'textoFotoRechazo' => '   '])->assertSessionHas('jsAlert');
        $this->assertSame('Espera', \App\Validaciones::find($id)->estado);
        $this->put("/revisores/{$id}", ['constanciaRechazo' => 'constancia'])->assertSessionHas('jsAlert');
        $this->assertSame('Espera', \App\Validaciones::find($id)->estado);
        Mail::assertNothingSent();
    }

    public function test_no_se_puede_dictaminar_dos_veces()
    {
        $this->loginRevisor('Revisor');
        $a = $this->crearAsistenteConValidacion();
        $id = $this->valId($a);
        $this->put("/revisores/{$id}", []);
        $this->put("/revisores/{$id}", ['fotoRechazo' => 'foto', 'textoFotoRechazo' => 'x'])->assertSessionHas('jsAlert');
        $this->assertSame('Aprobado', \App\Validaciones::find($id)->estado);
    }

    public function test_visualizador_no_puede_validar()
    {
        $this->loginRevisor('Visualizador');
        $a = $this->crearAsistenteConValidacion();
        $id = $this->valId($a);
        $this->put("/revisores/{$id}", [])->assertRedirect(route('revisores.lista-espera'))->assertSessionHas('error');
        $this->assertSame('Espera', \App\Validaciones::find($id)->estado);
    }

    public function test_invitado_no_puede_validar()
    {
        $a = $this->crearAsistenteConValidacion();
        $id = $this->valId($a);
        $this->put("/revisores/{$id}", [])->assertRedirect();
        $this->assertSame('Espera', \App\Validaciones::find($id)->estado);
    }

    public function test_validar_id_inexistente_da_404()
    {
        $this->loginRevisor('Revisor');
        $this->put('/revisores/999999', [])->assertStatus(404);
    }

    public function test_si_falla_el_correo_la_aprobacion_se_conserva()
    {
        Mail::shouldReceive('to')->andThrow(new \Exception('SMTP caído'));
        $this->loginRevisor('Revisor');
        $a = $this->crearAsistenteConValidacion();
        $id = $this->valId($a);
        $this->put("/revisores/{$id}", [])->assertRedirect(route('revisores.lista-espera'));
        $this->assertSame('Aprobado', \App\Validaciones::find($id)->estado);
    }

    public function test_aprobado_aparece_en_inscritos_con_su_autor()
    {
        $rev = $this->loginRevisor('Administrador');
        $a = $this->crearAsistenteConValidacion('Espera', null, ['nombre' => 'Marcela']);
        $this->put('/revisores/' . $this->valId($a), []);
        $this->get('/revisores/lista-inscritos')->assertSee('Marcela')->assertSee($rev->nombre);
        $this->get('/revisores/auditoria?estado=Aprobado')->assertSee('Marcela');
    }
}
