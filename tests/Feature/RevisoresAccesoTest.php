<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaDatos;
use Tests\TestCase;

class RevisoresAccesoTest extends TestCase
{
    use RefreshDatabase, CreaDatos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearConcursos();
    }

    // ---------- Login de revisores ----------

    public function test_pantalla_login_admin_visible_para_invitados()
    {
        $this->get('/admin')->assertStatus(200);
    }

    public function test_login_correcto_administrador_va_al_panel()
    {
        $this->crearRevisor('Administrador', 'adm@test.mx');
        $this->post('/admin/login', ['correo' => 'adm@test.mx', 'contrasena' => 'secreto123'])
            ->assertRedirect('revisores');
        $this->assertAuthenticated('revisor');
    }

    public function test_login_correcto_revisor_va_a_lista_espera()
    {
        $this->crearRevisor('Revisor', 'rev@test.mx');
        $this->post('/admin/login', ['correo' => 'rev@test.mx', 'contrasena' => 'secreto123'])
            ->assertRedirect('revisores/lista-espera');
    }

    public function test_login_contrasena_incorrecta()
    {
        $this->crearRevisor('Revisor', 'rev@test.mx');
        $this->from('/admin')->post('/admin/login', ['correo' => 'rev@test.mx', 'contrasena' => 'equivocada'])
            ->assertRedirect('/admin')->assertSessionHasErrors('contrasena');
        $this->assertGuest('revisor');
    }

    public function test_login_correo_inexistente()
    {
        $this->from('/admin')->post('/admin/login', ['correo' => 'nadie@test.mx', 'contrasena' => 'secreto123'])
            ->assertSessionHasErrors('correo');
    }

    public function test_login_campos_vacios_y_contrasena_corta()
    {
        $this->post('/admin/login', [])->assertSessionHasErrors(['correo', 'contrasena']);
        $this->crearRevisor('Revisor', 'rev@test.mx');
        $this->post('/admin/login', ['correo' => 'rev@test.mx', 'contrasena' => '123'])->assertSessionHasErrors('contrasena');
    }

    public function test_logout_cierra_sesion()
    {
        $this->loginRevisor();
        $this->post('/admin/logout')->assertRedirect('admin');
        $this->assertGuest('revisor');
    }

    public function test_revisor_ya_autenticado_no_ve_el_login()
    {
        $this->loginRevisor();
        $this->get('/admin')->assertRedirect();
    }

    // ---------- Invitados ----------

    public function test_invitado_es_redirigido_en_todas_las_rutas_de_revisores()
    {
        $a = $this->crearAsistenteConValidacion();
        foreach (['/revisores', '/revisores/auditoria', '/revisores/lista-espera', '/revisores/lista-asistentes',
                  '/revisores/lista-inscritos', '/revisores/participantes/exportar',
                  "/revisores/participantes/{$a->id}/exportar", "/revisores/{$a->id}/validacion"] as $ruta) {
            $r = $this->get($ruta);
            $this->assertTrue($r->isRedirection(), "{$ruta} debería redirigir a un invitado (status {$r->status()})");
        }
    }

    // ---------- Matriz de roles ----------

    /** @dataProvider matriz */
    public function test_matriz_de_permisos_por_rol($rol, $ruta, $esperado)
    {
        $a = $this->crearAsistenteConValidacion();
        $this->loginRevisor($rol);
        $ruta = str_replace('{id}', $a->id, $ruta);
        $r = $this->get($ruta);
        if ($esperado === 'ok') {
            $r->assertStatus(200);
        } else {
            $r->assertRedirect(route('revisores.lista-espera'));
            $r->assertSessionHas('error');
        }
    }

    public function matriz()
    {
        $rutas = [
            '/revisores'                              => ['Administrador' => 'ok', 'Revisor' => 'no', 'Visualizador' => 'no'],
            '/revisores/auditoria'                    => ['Administrador' => 'ok', 'Revisor' => 'no', 'Visualizador' => 'no'],
            '/revisores/lista-espera'                 => ['Administrador' => 'ok', 'Revisor' => 'ok', 'Visualizador' => 'ok'],
            '/revisores/lista-asistentes'             => ['Administrador' => 'ok', 'Revisor' => 'ok', 'Visualizador' => 'ok'],
            '/revisores/lista-inscritos'              => ['Administrador' => 'ok', 'Revisor' => 'ok', 'Visualizador' => 'ok'],
            '/revisores/participantes/exportar'       => ['Administrador' => 'ok', 'Revisor' => 'ok', 'Visualizador' => 'no'],
            '/revisores/participantes/{id}/exportar'  => ['Administrador' => 'ok', 'Revisor' => 'ok', 'Visualizador' => 'no'],
            '/revisores/{id}/validacion'              => ['Administrador' => 'ok', 'Revisor' => 'ok', 'Visualizador' => 'no'],
        ];
        foreach ($rutas as $ruta => $roles) {
            foreach ($roles as $rol => $esp) {
                yield "$rol $ruta" => [$rol, $ruta, $esp];
            }
        }
    }
}
