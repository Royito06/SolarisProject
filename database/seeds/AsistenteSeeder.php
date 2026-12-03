<?php

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class AsistenteSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $this->asegurarImagenesEjemplo();

        $fecha = Carbon::now()->setTimezone('GMT-7')->format('d_M_Y , g:ia');

        $participantes = [
            [
                'nombre'             => 'Carlos Alberto',
                'apellido_paterno'   => 'Martínez',
                'apellido_materno'   => 'Soto',
                'curp'               => 'MASC050814HSRRTL01',
                'escuela_origen'     => 'CBTIS 132 - Hermosillo',
                'telefono'           => 6621234567,
                'fecha_nacimiento'   => '2005-08-14',
                'correo_electronico' => 'carlos.martinez@ejemplo.com',
                'contrasena'         => Hash::make('concursante123'),
                'email_verified_at'  => now(),
                'concursos'          => [1, 2],
            ],
            [
                'nombre'             => 'Valeria',
                'apellido_paterno'   => 'Gómez',
                'apellido_materno'   => 'Navarro',
                'curp'               => 'GONV060322MSRRTL02',
                'escuela_origen'     => 'COBACH Plantel Reforma',
                'telefono'           => 6629876543,
                'fecha_nacimiento'   => '2006-03-22',
                'correo_electronico' => 'valeria.gomez@ejemplo.com',
                'contrasena'         => Hash::make('concursante123'),
                'email_verified_at'  => now(),
                'concursos'          => [2],
            ],
            [
                'nombre'             => 'Luis Fernando',
                'apellido_paterno'   => 'López',
                'apellido_materno'   => 'Rentería',
                'curp'               => 'LORL051105HSRRTL03',
                'escuela_origen'     => 'Preparatoria Kino',
                'telefono'           => 6625551234,
                'fecha_nacimiento'   => '2005-11-05',
                'correo_electronico' => 'luis.lopez@ejemplo.com',
                'contrasena'         => Hash::make('concursante123'),
                'email_verified_at'  => now(),
                'concursos'          => [1, 3],
            ],
            [
                'nombre'             => 'Sofía Alejandra',
                'apellido_paterno'   => 'Domínguez',
                'apellido_materno'   => 'Paredes',
                'curp'               => 'DOPS070419MSRMRFA4',
                'escuela_origen'     => 'CECyTES Plantel Hermosillo V',
                'telefono'           => 6623487910,
                'fecha_nacimiento'   => '2007-04-19',
                'correo_electronico' => 'sofia.dominguez@ejemplo.com',
                'contrasena'         => Hash::make('concursante123'),
                'email_verified_at'  => now(),
                'concursos'          => [1, 2, 3],
                'asesor'             => [
                    'nombre'             => 'Roberto',
                    'apellido_paterno'   => 'Cárdenas',
                    'apellido_materno'   => 'Vega',
                    'correo_electronico' => 'roberto.cardenas@cecytes.edu.mx',
                    'telefono'           => 2145890,
                    'escuela_origen'     => 'CECyTES Plantel Hermosillo V',
                ],
            ],
            [
                'nombre'             => 'Diego Emiliano',
                'apellido_paterno'   => 'Aguilar',
                'apellido_materno'   => 'Fuentes',
                'curp'               => 'AUFD060928HSRGNGA7',
                'escuela_origen'     => 'CBTIS 11 - Hermosillo',
                'telefono'           => 6628194025,
                'fecha_nacimiento'   => '2006-09-28',
                'correo_electronico' => 'diego.aguilar@ejemplo.com',
                'contrasena'         => Hash::make('concursante123'),
                'email_verified_at'  => now(),
                'concursos'          => [1],
                'asesor'             => [
                    'nombre'             => 'Patricia',
                    'apellido_paterno'   => 'Salazar',
                    'apellido_materno'   => 'Ochoa',
                    'correo_electronico' => 'patricia.salazar@cbtis11.edu.mx',
                    'telefono'           => 2603941,
                    'escuela_origen'     => 'CBTIS 11 - Hermosillo',
                ],
            ],
            [
                'nombre'             => 'Camila Renata',
                'apellido_paterno'   => 'Vázquez',
                'apellido_materno'   => 'Montoya',
                'curp'               => 'VAMC070112MSRZNMA2',
                'escuela_origen'     => 'COBACH Plantel Villa de Seris',
                'telefono'           => 6627045389,
                'fecha_nacimiento'   => '2007-01-12',
                'correo_electronico' => 'camila.vazquez@ejemplo.com',
                'contrasena'         => Hash::make('concursante123'),
                'email_verified_at'  => now(),
                'concursos'          => [2, 3],
                'asesor'             => [
                    'nombre'             => 'Jorge Luis',
                    'apellido_paterno'   => 'Ibarra',
                    'apellido_materno'   => 'Quintero',
                    'correo_electronico' => 'jorge.ibarra@cobachsonora.edu.mx',
                    'telefono'           => 2521784,
                    'escuela_origen'     => 'COBACH Plantel Villa de Seris',
                ],
            ],
        ];

        foreach ($participantes as $p) {
            $concursos = $p['concursos'];
            unset($p['concursos']);
            $asesor = $p['asesor'] ?? null;
            unset($p['asesor']);
            $p['created_at'] = now();
            $p['updated_at'] = now();

            // Evitar duplicados por correo
            $existente = DB::table('asistentes')->where('correo_electronico', $p['correo_electronico'])->first();
            if ($existente) {
                $asistenteId = $existente->id;
            } else {
                $asistenteId = DB::table('asistentes')->insertGetId($p);
            }

            // Asociar asesor si se proporcionó y aún no tiene uno
            if (!empty($asesor)) {
                $asesorExiste = DB::table('asesores')->where('id_asistente', $asistenteId)->exists();
                if (!$asesorExiste) {
                    DB::table('asesores')->insert(array_merge($asesor, [
                        'id_asistente' => $asistenteId,
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ]));
                }
            }

            // Asociar concursos si no estan asociados
            foreach ($concursos as $cId) {
                $concursoExiste = DB::table('asistente_concurso')
                    ->where('id_asistente', $asistenteId)
                    ->where('id_concurso', $cId)
                    ->exists();

                if (!$concursoExiste) {
                    DB::table('asistente_concurso')->insert([
                        'id_asistente' => $asistenteId,
                        'id_concurso'  => $cId,
                    ]);
                }
            }

            // Verificar si ya tiene documentos
            $docExiste = DB::table('documentos')->where('id_asistente', $asistenteId)->first();
            if ($docExiste) {
                $docId = $docExiste->id;
            } else {
                $docId = DB::table('documentos')->insertGetId([
                    'id_asistente'       => $asistenteId,
                    'foto_asistente'     => 'fotos-de-asistentes/foto_ejemplo.jpg',
                    'acta_asistente'     => 'constancias-escuelas/constancia_ejemplo.jpg',
                    'constancia_escuela' => 'constancias-escuelas/constancia_ejemplo.jpg',
                    'fecha_creacion'     => $fecha,
                    'created_at'         => now(),
                    'updated_at'         => now(),
                ]);
            }

            // Verificar si ya tiene validacion registrada
            $valExiste = DB::table('validaciones')->where('id_documento', $docId)->exists();
            if (!$valExiste) {
                DB::table('validaciones')->insert([
                    'id_documento'     => $docId,
                    'id_revisor'       => null,
                    'estado'           => 'Espera',
                    'comentario'       => null,
                    'doc_aprobado'     => null,
                    'doc_rechazado'    => null,
                    'fecha_validacion' => null,
                    'created_at'       => now(),
                    'updated_at'       => now(),
                ]);
            }
        }
    }

    /**
     * Genera imagenes JPEG de ejemplo validas en storage/app/public si no existen.
     */
    private function asegurarImagenesEjemplo(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            return;
        }

        $fotoPath = storage_path('app/public/fotos-de-asistentes/foto_ejemplo.jpg');
        if (!file_exists($fotoPath)) {
            @mkdir(dirname($fotoPath), 0775, true);
            $img = imagecreatetruecolor(300, 360);
            $bg = imagecolorallocate($img, 236, 242, 248);
            $header = imagecolorallocate($img, 30, 64, 124);
            $silueta = imagecolorallocate($img, 148, 163, 184);
            $borde = imagecolorallocate($img, 180, 195, 210);
            $blanco = imagecolorallocate($img, 255, 255, 255);
            $texto = imagecolorallocate($img, 51, 65, 85);

            imagefilledrectangle($img, 0, 0, 299, 359, $bg);
            imagefilledrectangle($img, 0, 0, 299, 52, $header);
            imagerectangle($img, 0, 0, 299, 359, $borde);
            imagestring($img, 4, 62, 18, 'FOTO DE CREDENCIAL', $blanco);

            // Silueta de cabeza y hombros
            imagefilledellipse($img, 150, 145, 96, 96, $silueta);
            imagefilledellipse($img, 150, 285, 190, 140, $silueta);
            imagefilledrectangle($img, 0, 305, 299, 359, $bg);
            imagerectangle($img, 0, 0, 299, 359, $borde);
            imagestring($img, 3, 84, 322, 'Imagen de ejemplo', $texto);

            imagejpeg($img, $fotoPath, 90);
            imagedestroy($img);
        }

        $constanciaPath = storage_path('app/public/constancias-escuelas/constancia_ejemplo.jpg');
        if (!file_exists($constanciaPath)) {
            @mkdir(dirname($constanciaPath), 0775, true);
            $img = imagecreatetruecolor(640, 440);
            $bg = imagecolorallocate($img, 255, 255, 255);
            $header = imagecolorallocate($img, 24, 58, 110);
            $dorado = imagecolorallocate($img, 197, 155, 42);
            $borde = imagecolorallocate($img, 203, 213, 225);
            $linea = imagecolorallocate($img, 226, 232, 240);
            $blanco = imagecolorallocate($img, 255, 255, 255);
            $texto = imagecolorallocate($img, 30, 41, 59);
            $sub = imagecolorallocate($img, 100, 116, 139);

            imagefilledrectangle($img, 0, 0, 639, 439, $bg);
            imagerectangle($img, 12, 12, 627, 427, $borde);
            imagerectangle($img, 16, 16, 623, 423, $dorado);
            imagefilledrectangle($img, 17, 17, 622, 84, $header);

            imagestring($img, 5, 175, 30, 'CONSTANCIA ESCOLAR DE EJEMPLO', $blanco);
            imagestring($img, 3, 148, 56, 'CONCURSO REGIONAL DE FISICA Y MATEMATICAS', $blanco);

            imagestring($img, 4, 50, 115, 'A QUIEN CORRESPONDA:', $texto);
            imagestring($img, 3, 50, 150, 'Se hace constar que el alumno se encuentra inscrito y activo', $sub);
            imagestring($img, 3, 50, 172, 'en el ciclo escolar vigente de la institucion de procedencia.', $sub);

            // Lineas decorativas simulando cuerpo de documento
            for ($y = 215; $y <= 295; $y += 26) {
                imagefilledrectangle($img, 50, $y, 585, $y + 8, $linea);
            }

            // Sello y linea de firma
            imageellipse($img, 135, 360, 74, 74, $dorado);
            imageellipse($img, 135, 360, 66, 66, $dorado);
            imagestring($img, 2, 117, 353, 'SELLO', $dorado);

            imageline($img, 370, 372, 565, 372, $texto);
            imagestring($img, 3, 408, 382, 'Direccion Escolar', $sub);

            imagejpeg($img, $constanciaPath, 90);
            imagedestroy($img);
        }
    }
}
