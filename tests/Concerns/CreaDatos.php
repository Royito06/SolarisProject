<?php

namespace Tests\Concerns;

use App\Asistente;
use App\Concursos;
use App\Documentos;
use App\Revisores;
use App\Validaciones;
use Illuminate\Support\Facades\Hash;

/**
 * Utilidades para crear datos de prueba coherentes con el esquema real.
 */
trait CreaDatos
{
    /** IDs reales de los concursos creados (el autoincrement de MySQL no se reinicia entre pruebas). */
    protected $cid = [];

    protected function crearConcursos(): void
    {
        $this->cid = [];
        // IDs 1..3 explícitos, igual que ConcursosSeeder (el folio depende de ellos).
        foreach (['Concurso Regional de Física', 'Concurso Regional de Matemáticas', 'Preselectivo Olimpiada'] as $i => $n) {
            \Illuminate\Support\Facades\DB::table('concursos')->insert(['id' => $i + 1, 'nombre' => $n]);
            $this->cid[] = $i + 1;
        }
    }

    protected function crearRevisor(string $rol = 'Revisor', string $correo = null): Revisores
    {
        static $n = 0;
        $n++;
        return Revisores::create([
            'nombre'           => "Rev{$n}",
            'apellido_paterno' => 'Prueba',
            'apellido_materno' => 'Test',
            'correo'           => $correo ?: "revisor{$n}@test.mx",
            'contrasena'       => Hash::make('secreto123'),
            'rol'              => $rol,
        ]);
    }

    protected function crearAsistente(array $extra = []): Asistente
    {
        static $n = 0;
        $n++;
        // forceFill: 'folio' y 'email_verified_at' no están en $fillable.
        $a = new Asistente();
        $a->forceFill(array_merge([
            'nombre'             => "Alumno{$n}",
            'apellido_paterno'   => 'Pérez',
            'apellido_materno'   => 'López',
            'correo_electronico' => "alumno{$n}@test.mx",
            'contrasena'         => Hash::make('password123'),
        ], $extra))->save();
        return $a;
    }

    /** Asistente con documentos y una validación en el estado indicado. */
    protected function crearAsistenteConValidacion(string $estado = 'Espera', array $concursos = null, array $extra = []): Asistente
    {
        $a = $this->crearAsistente(array_merge(['email_verified_at' => now()], $extra));
        $a->forceFill([
            'curp' => 'MASC050814HSRRTL01',
            'escuela_origen' => 'CBTIS 132',
            'telefono' => 6621234567,
            'fecha_nacimiento' => '2005-08-14',
            'email_verified_at' => now(),
        ])->save();
        $concursos = $concursos === null ? [$this->cid[0]] : $concursos;
        if ($concursos) {
            $a->concursos()->attach($concursos);
        }
        $doc = new Documentos([
            'foto_asistente' => 'fotos-de-asistentes/x.png',
            'constancia_escuela' => 'constancias-escuelas/x.jpg',
            'fecha_creacion' => '01_Nov_2026 , 1:00pm',
        ]);
        $a->documentos()->save($doc);
        Validaciones::create([
            'id_documento' => $doc->id,
            'estado' => $estado,
        ]);
        return $a->fresh();
    }

    protected function loginRevisor(string $rol = 'Revisor'): Revisores
    {
        $r = $this->crearRevisor($rol);
        $this->actingAs($r, 'revisor');
        return $r;
    }
}
