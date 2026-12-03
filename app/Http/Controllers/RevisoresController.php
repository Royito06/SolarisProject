<?php

namespace App\Http\Controllers;

use App\Asistente;
use App\Validaciones;
use App\Revisores;
// use App\Asistente;
use Illuminate\Http\Request;


use Illuminate\Foundation\Auth\AuthenticatesUsers;
use DB;
class RevisoresController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:revisor');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $revisores = Revisores::orderBy('id', 'desc')->get();
        return view('revisor.index', compact('revisores'));
    }

    public function listaEspera()
    {
        $asistentes = Asistente::with(['documentos.validaciones'])
        ->get()
        ->filter(function ($asistente) {
            if (!$asistente->documentos || !$asistente->documentos->validaciones || $asistente->documentos->validaciones->isEmpty()) {
                return false;
            }
            $ultimaValidacion = $asistente->documentos->validaciones->last();
            return $ultimaValidacion && $ultimaValidacion->estado === 'Espera';
        });


        return view('revisor.listaEspera', compact('asistentes'));
    }

    public function listaAsistentes()
    {
        $asistentes = Asistente::with(['documentos.validaciones.revisor', 'concursos', 'asesor'])->get();

        return view('revisor.listaAsistentes', compact('asistentes'));
    }

    public function listaInscritos()
    {
        $asistentesInscritos = Asistente::with(['documentos.validaciones.revisor', 'concursos'])->get();

        return view('revisor.listaInscritos', compact('asistentesInscritos'));
    }

    public function exportarParticipantes()
    {
        $asistentes = Asistente::with(['documentos.validaciones', 'concursos'])->get();

        return $this->descargarCsv($asistentes, 'participantes.csv');
    }

    public function exportarParticipante($id)
    {
        $asistente = Asistente::with(['documentos.validaciones', 'concursos'])->findOrFail($id);

        return $this->descargarCsv(collect([$asistente]), 'participante-' . $asistente->id . '.csv');
    }

    private function descargarCsv($asistentes, $nombreArchivo)
    {
        return response()->streamDownload(function () use ($asistentes) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");

            fputcsv($salida, [
                'Nombre',
                'Fecha de nacimiento',
                'Escuela',
                'Correo electrónico',
                'Teléfono',
                'CURP',
                'Número de folio',
                'Concursos',
                'Estatus',
            ]);

            foreach ($asistentes as $asistente) {
                $validacion = $asistente->documentos
                ? $asistente->documentos->validaciones->last()
                : null;

                if (!$asistente->documentos) {
                    $estatus = 'Enviando';
                } elseif (!$validacion) {
                    $estatus = 'Sin validar';
                } elseif ($validacion->estado === 'Espera') {
                    $estatus = 'En revisión';
                } elseif ($validacion->estado === 'Rechazado') {
                    $estatus = 'Reenvío';
                } else {
                    $estatus = 'Inscrito';
                }

                $fila = [
                    trim(implode(' ', array_filter([
                        $asistente->nombre,
                        $asistente->apellido_paterno,
                        $asistente->apellido_materno,
                    ], function ($nombre) {
                        return $nombre !== null && $nombre !== '';
                    }))),
                    $asistente->fecha_nacimiento,
                    $asistente->escuela_origen,
                    $asistente->correo_electronico,
                    $asistente->telefono,
                    $asistente->curp,
                    $asistente->folio,
                    $asistente->concursos->pluck('nombre')->implode(', '),
                                          $estatus,
                ];

                fputcsv($salida, array_map([$this, 'protegerCeldaCsv'], $fila));
            }

            fclose($salida);
        }, $nombreArchivo, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function protegerCeldaCsv($valor)
    {
        $valor = (string) ($valor === null ? '' : $valor);

        return preg_match('/^[\t\r\n ]*[=+\-@]/', $valor) ? "'" . $valor : $valor;
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        // 1. Validamos los campos
        $request->validate([
            'archivo_correos' => 'nullable|file|mimes:txt,csv|max:2048',
            'correos_manual'  => 'nullable|string',
            'rol'             => 'required|in:Revisor,Visualizador,Administrador',
        ], [
            'archivo_correos.mimes' => 'El archivo debe ser de formato .txt o .csv',
            'rol.required'          => 'Debes seleccionar un rol para los usuarios.',
            'rol.in'                => 'El rol seleccionado no es válido.',
        ]);

        $rawText = '';

        // Si se subió un archivo .txt o .csv, leemos su contenido
        if ($request->hasFile('archivo_correos')) {
            $rawText .= file_get_contents($request->file('archivo_correos')->getRealPath()) . "\n";
        }

        // Si se escribieron usuarios manualmente, los concatenamos
        if (!empty(trim($request->correos_manual))) {
            $rawText .= " " . $request->correos_manual;
        }

        if (empty(trim($rawText))) {
            return redirect()->back()->with('error', 'Debes adjuntar un archivo (.txt o .csv) o ingresar al menos un usuario de forma manual.');
        }

        // Separamos solo por comas o espacios (incluyendo saltos de línea y tabulaciones)
        $tokens = preg_split('/[,\s]+/', trim($rawText), -1, PREG_SPLIT_NO_EMPTY);

        $items = [];
        $i = 0;
        $total = count($tokens);
        $invalidos = [];

        while ($i < $total) {
            $token = trim($tokens[$i]);

            // Verificamos si tiene estructura de usuario/correo electrónico
            if (filter_var($token, FILTER_VALIDATE_EMAIL)) {
                $usuario = strtolower($token);
                $password = null;

                // Si el siguiente token existe y no es otro usuario, corresponde a su contraseña
                if ($i + 1 < $total) {
                    $siguiente = trim($tokens[$i + 1]);
                    if (!filter_var($siguiente, FILTER_VALIDATE_EMAIL)) {
                        $password = $siguiente;
                        $i++; // Consumimos la contraseña correspondiente
                    }
                }

                // Si no se proporcionó contraseña posterior, se asigna la predeterminada
                if (empty($password)) {
                    $password = 'Concurso2026!';
                }

                $items[] = [
                    'usuario'  => $usuario,
                    'password' => $password,
                ];
            } else {
                $invalidos[] = $token;
            }
            $i++;
        }

        if (empty($items)) {
            return redirect()->back()->with('error', 'No se encontraron usuarios válidos en el archivo o texto ingresado.');
        }

        $nuevos = 0;
        $actualizados = 0;

        foreach ($items as $item) {
            $usuarioLimpio = $item['usuario'];
            $passwordLimpia = $item['password'];

            $partes = explode('@', $usuarioLimpio);
            $nombreBase = ucfirst(str_replace(['.', '_', '-'], ' ', $partes[0]));

            $revisor = Revisores::firstOrNew(['correo' => $usuarioLimpio]);

            if (!$revisor->exists) {
                $revisor->nombre = $nombreBase ?: 'Usuario';
                $revisor->apellido_paterno = 'Designado';
                $revisor->apellido_materno = 'Comité';
                $revisor->contrasena = bcrypt($passwordLimpia);
                $revisor->rol = $request->rol;
                $revisor->save();
                $nuevos++;
            } else {
                // Si ya existe, actualizamos su rol y su contraseña
                $revisor->rol = $request->rol;
                $revisor->contrasena = bcrypt($passwordLimpia);
                $revisor->save();
                $actualizados++;
            }
        }

        $mensaje = "¡Operación completada! Se registraron {$nuevos} nuevo(s) usuario(s)";
        if ($actualizados > 0) {
            $mensaje .= " y se actualizaron {$actualizados} existente(s) (incluyendo sus contraseñas y roles)";
        }
        $mensaje .= " con el rol '{$request->rol}'.";

        if (count($invalidos) > 0) {
            $mensaje .= " (Usuarios no válidos ignorados: " . implode(', ', array_slice($invalidos, 0, 5)) . (count($invalidos) > 5 ? '...' : '') . ")";
        }

        return redirect()->route('revisores.index')->with('success', $mensaje);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Revisores  $revisores
     * @return \Illuminate\Http\Response
     */
    public function show(Revisores $revisores)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Revisores  $revisores
     * @return \Illuminate\Http\Response
     */
    public function edit(Revisores $revisores)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Revisores  $revisores
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Revisores $revisores)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Revisores  $revisores
     * @return \Illuminate\Http\Response
     */
    public function wsGetUserData($id){
        $userData = Asistente::with(['documentos.validaciones.revisor'])->findOrFail($id);

        if ($userData->documentos()->exists()) {
            $historial = $userData->documentos->validaciones()->with('revisor')->orderBy('id', 'desc')->get();
            $userStatus = $historial->first();
            $userCourses = $userData->concursos;
            $data = array($userData, $userStatus, $userCourses, $historial);
        } else {
            $inscrito = false;
            $data = array($userData, $inscrito);
        }

        return json_encode($data);
    }


    public function auditoria(Request $request)
    {
        $query = Validaciones::with(['revisor', 'documento.asistente'])
        ->whereIn('estado', ['Aprobado', 'Rechazado']);

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('id_revisor')) {
            $query->where('id_revisor', $request->id_revisor);
        }

        $registros = $query->orderBy('updated_at', 'desc')->get();
        $revisores = Revisores::orderBy('nombre')->get();

        return view('revisor.auditoria', compact('registros', 'revisores'));
    }

}
