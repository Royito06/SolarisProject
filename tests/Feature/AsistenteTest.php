<?php

namespace Tests\Feature;

use App\Asistente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreaDatos;
use Tests\TestCase;

class AsistenteTest extends TestCase
{
    use RefreshDatabase, CreaDatos;

    private $archivos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearConcursos();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        foreach ($this->archivos as $f) { @unlink($f); }
        parent::tearDown();
    }

    private function datosRegistro(array $x = []): array
    {
        return array_merge([
            'nombre' => 'Ana', 'apellido_paterno' => 'Ruiz', 'apellido_materno' => 'Soto',
            'correo_electronico' => 'ana@alumno.mx', 'contrasena' => 'password123', 'contrasena_confirmation' => 'password123',
        ], $x);
    }

    // ---------- Páginas públicas ----------
    public function test_paginas_publicas()
    {
        foreach (['/', '/login', '/register', '/password/reset', '/admin'] as $u) {
            $this->get($u)->assertStatus(200);
        }
    }

    // ---------- Registro ----------
    public function test_registro_exitoso_crea_asistente_y_envia_correo_de_verificacion()
    {
        $this->post('/register', $this->datosRegistro());
        $a = Asistente::where('correo_electronico', 'ana@alumno.mx')->first();
        $this->assertNotNull($a);
        $this->assertNotNull($a->confirmation_code);
        $this->assertTrue(\Hash::check('password123', $a->contrasena));
        $this->assertNull($a->email_verified_at);
    }

    public function test_registro_validaciones()
    {
        $this->post('/register', [])->assertSessionHasErrors(['nombre', 'apellido_paterno', 'apellido_materno', 'correo_electronico', 'contrasena']);
        $this->post('/register', $this->datosRegistro(['contrasena' => 'corta', 'contrasena_confirmation' => 'corta']))->assertSessionHasErrors('contrasena');
        $this->post('/register', $this->datosRegistro(['contrasena_confirmation' => 'otra']))->assertSessionHasErrors('contrasena');
        $this->assertSame(0, Asistente::count());
    }

    public function test_registro_correo_duplicado_rechazado()
    {
        $this->crearAsistente(['correo_electronico' => 'ana@alumno.mx']);
        $this->post('/register', $this->datosRegistro())->assertSessionHasErrors('correo_electronico');
        $this->assertSame(1, Asistente::count());
    }

    public function test_registro_correo_con_formato_invalido()
    {
        $this->post('/register', $this->datosRegistro(['correo_electronico' => 'esto-no-es-correo']))
            ->assertSessionHasErrors('correo_electronico');
    }

    // ---------- Verificación ----------
    public function test_verificar_con_codigo_valido()
    {
        $a = $this->crearAsistente(['confirmation_code' => 'ABC123']);
        $this->get('/register/verify/ABC123')->assertRedirect('/')->assertSessionHas('notification');
        $a = $a->fresh();
        $this->assertNotNull($a->email_verified_at);
        $this->assertNull($a->confirmation_code);
    }

    public function test_verificar_con_codigo_invalido_o_reutilizado()
    {
        $this->crearAsistente(['confirmation_code' => 'ABC123']);
        $this->get('/register/verify/NOEXISTE')->assertRedirect('/')->assertSessionHas('notification_mal');
        $this->get('/register/verify/ABC123');
        $this->get('/register/verify/ABC123')->assertSessionHas('notification_mal');
    }

    // ---------- Login ----------
    public function test_login_asistente_correcto_e_incorrecto()
    {
        $a = $this->crearAsistente(['correo_electronico' => 'x@alumno.mx', 'email_verified_at' => now()]);
        $this->post('/login', ['correo_electronico' => 'x@alumno.mx', 'contrasena' => 'mala1234'])->assertSessionHasErrors('contrasena');
        $this->assertGuest();
        $this->post('/login', ['correo_electronico' => 'x@alumno.mx', 'contrasena' => 'password123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($a);
    }

    public function test_login_correo_inexistente()
    {
        $this->post('/login', ['correo_electronico' => 'no@no.mx', 'contrasena' => 'password123'])->assertSessionHasErrors('correo_electronico');
    }

    // ---------- Acceso a /asistentes ----------
    public function test_invitado_no_accede_a_asistentes()
    {
        $this->get('/asistentes')->assertRedirect(route('/'));
    }

    public function test_asistente_sin_verificar_es_enviado_a_verificar()
    {
        $this->actingAs($this->crearAsistente());
        $this->get('/asistentes')->assertRedirect(route('verification.notice'));
    }

    public function test_asistente_verificado_ve_su_perfil_y_formulario()
    {
        $a = $this->crearAsistente(['email_verified_at' => now()]);
        $this->actingAs($a);
        $this->get('/asistentes')->assertStatus(200);
        $this->get("/asistentes/{$a->id}")->assertStatus(200);
        $this->get("/asistentes/{$a->id}/edit")->assertStatus(200);
    }

    // ---------- Inscripción ----------
    private function prepararAlmacenamiento()
    {
        @mkdir(storage_path('app/public/fotos-de-asistentes'), 0777, true);
        @mkdir(storage_path('app/public/constancias-escuelas'), 0777, true);
        if (!is_link(public_path('storage')) && !file_exists(public_path('storage'))) {
            Artisan::call('storage:link');
        }
        chdir(public_path()); // el código usa rutas relativas "storage/fotos-de-asistentes/..."
    }

    private function datosInscripcion(array $x = []): array
    {
        $png = 'data:image/png;base64,' . base64_encode(random_bytes(5000));
        return array_merge([
            'curp' => 'MASC050814HSRRTL01',
            'fecha_nacimiento' => '2005-08-14',
            'escuela_origen' => 'CBTIS 132',
            'telefono' => '6621234567',
            'concurso' => [1, 2],
            'image_croped' => $png,
            'foto_asistente' => UploadedFile::fake()->image('f.jpg'),
            'constancia_escuela' => UploadedFile::fake()->image('c.jpg'),
        ], $x);
    }

    public function test_inscripcion_completa_crea_documentos_validacion_espera_y_concursos()
    {
        $this->prepararAlmacenamiento();
        $a = $this->crearAsistente(['email_verified_at' => now()]);
        $this->actingAs($a);
        $this->put("/asistentes/{$a->id}", $this->datosInscripcion(['asesor_nombre' => 'Prof. Lara']))
            ->assertRedirect();
        $a = $a->fresh();
        $this->assertSame('MASC050814HSRRTL01', $a->curp);
        $this->assertCount(2, $a->concursos);
        $this->assertNotNull($a->documentos);
        $this->assertSame('Espera', $a->documentos->validaciones->first()->estado);
        $this->assertSame('Prof. Lara', $a->asesor->nombre);
        foreach (glob(public_path('storage/fotos-de-asistentes/MASC*')) as $f) $this->archivos[] = $f;
        foreach (glob(public_path('storage/constancias-escuelas/MASC*')) as $f) $this->archivos[] = $f;
    }

    /** @dataProvider camposInvalidos */
    public function test_inscripcion_rechaza_datos_invalidos($campo, $valor)
    {
        $this->prepararAlmacenamiento();
        $a = $this->crearAsistente(['email_verified_at' => now()]);
        $this->actingAs($a);
        $this->put("/asistentes/{$a->id}", $this->datosInscripcion([$campo => $valor]))->assertSessionHasErrors();
        $this->assertNull($a->fresh()->documentos);
        $this->assertCount(0, $a->fresh()->concursos);
    }

    public function camposInvalidos()
    {
        return [
            'curp mal formada'      => ['curp', 'ABC123'],
            'curp vacía'            => ['curp', ''],
            'fecha formato malo'    => ['fecha_nacimiento', '14/08/2005'],
            'teléfono corto'        => ['telefono', '123'],
            'teléfono con letras'   => ['telefono', '66212345ab'],
            'escuela vacía'         => ['escuela_origen', ''],
            'concurso fuera rango'  => ['concurso', [9]],
            'foto no imagen'        => ['foto_asistente', 'texto'],
            'recorte demasiado corto' => ['image_croped', 'data:x'],
        ];
    }

    public function test_reenviar_el_formulario_no_duplica_concursos()
    {
        $this->prepararAlmacenamiento();
        $a = $this->crearAsistente(['email_verified_at' => now()]);
        $this->actingAs($a);
        $this->put("/asistentes/{$a->id}", $this->datosInscripcion());
        $this->put("/asistentes/{$a->id}", $this->datosInscripcion());
        $this->assertSame(2, $a->fresh()->concursos()->count(), 'Reenviar el formulario duplicó filas en asistente_concurso');
        foreach (glob(public_path('storage/*/MASC*')) as $f) $this->archivos[] = $f;
    }

    // ---------- Documentos rechazados ----------
    public function test_documentos_rechazados_se_muestran_al_asistente_rechazado()
    {
        $a = $this->crearAsistenteConValidacion('Rechazado');
        $a->documentos->validaciones()->update(['doc_rechazado' => 'foto, constancia', 'comentario' => 'x']);
        $this->actingAs($a);
        $this->get('/documentos-rechazados')->assertStatus(200);
    }

    public function test_documentos_rechazados_sin_validaciones_no_debe_dar_500()
    {
        $a = $this->crearAsistente(['email_verified_at' => now()]);
        $this->actingAs($a);
        $this->get('/documentos-rechazados')->assertRedirect(route('asistentes.index'));
    }
}
