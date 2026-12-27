<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Reservaciones_Equipo;
use App\Models\Reservacion;
use App\Models\Admin_bloqueos;
use App\Models\Canchas;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class AdminAbonoController extends Controller
{
    /**
     * Muestra al Admin todas las solicitudes pendientes de su complejo.
     */
    public function index()
    {
        $admin = Auth::user();
        $complejo = $admin->complex;

        if (! $complejo) {
            $solicitudes = collect();
            return view('admin-Cancha.solicitudes-equipo', compact('solicitudes', 'complejo'));
        }

        // Buscamos solicitudes de abono
        // DONDE la cancha ('cancha') pertenezca a mi complejo
        $solicitudes = Reservaciones_Equipo::whereIn('reservacion_estatus', ['PendienteAprobacion', 'Pendiente_Aprobacion'])
            ->whereHas('cancha', function ($query) use ($complejo) {
                $query->where('id_complejo', $complejo->id);
            })
            ->with(['user', 'cancha'])
            ->orderBy('created_at', 'asc')
            ->get();

        return view('admin-Cancha.solicitudes-equipo', compact('solicitudes', 'complejo'));
    }

    /**
     * APRUEBA una solicitud y genera TODAS las reservas.
     */
    public function approve($id_solicitud)
    {
        $solicitud = Reservaciones_Equipo::with('cancha')->find($id_solicitud);
        if (! $solicitud) {
            return back()->with('error', 'Solicitud no encontrada.');
        }

        $complejo = Auth::user()->complex;
        if (! $complejo || ! $solicitud->cancha || $solicitud->cancha->id_complejo !== $complejo->id) {
            abort(403, 'No tienes permiso para aprobar esta solicitud.');
        }

        $periodo = CarbonPeriod::create($solicitud->fecha_inicio, '1 day', $solicitud->fecha_fin);

        // 2. Filtra ese periodo para quedarnos solo con el día de la semana de la solicitud
        $fechasDelAbono = $periodo->filter(function ($date) use ($solicitud) {
             return $date->dayOfWeek == $solicitud->dia_semana;
        });

        $conflictos = [];
        foreach ($fechasDelAbono as $fecha) {
            $fecha_inicio = $fecha->copy()->setTimeFromTimeString($solicitud->hora_inicio);
            $fecha_fin    = $fecha->copy()->setTimeFromTimeString($solicitud->hora_fin);

            $conflictoReserva = Reservacion::where('cancha_id', $solicitud->cancha_id)
                ->where(function ($query) use ($fecha_inicio, $fecha_fin) {
                    $query->where('hora_inicio', '<', $fecha_fin)
                          ->where('hora_fin', '>', $fecha_inicio);
                })->where('reservacion_estatus', '!=', 'Cancelada')->exists();

            $conflictoBloqueo = Admin_bloqueos::where('cancha_id', $solicitud->cancha_id)
                ->where(function ($query) use ($fecha_inicio, $fecha_fin) {
                    $query->where('hora_inicio', '<', $fecha_fin)
                          ->where('hora_fin', '>', $fecha_inicio);
                })->exists();

            if ($conflictoReserva || $conflictoBloqueo) {
                $conflictos[] = $fecha_inicio->toDateTimeString();
            }
        }

        if (!empty($conflictos)) {

            // Convertimos el array de fechas conflictivas en un texto legible
            $listaFechas = implode(', ', $conflictos);

            $mensajeError = 'Acción bloqueada. No se puede aprobar porque el horario choca con otras reservas o bloqueos en las siguientes fechas: ' . $listaFechas;

            return back()->with('error', $mensajeError);
        }
        // --- Fin de la validación ---


        // --- CREACIÓN EN MASA ---
        $cancha = $solicitud->cancha;
        $precioHora = $cancha->precio_por_hora;
        $reservasCreadas = 0;

        foreach ($fechasDelAbono as $fecha) {
            $fecha_inicio = $fecha->copy()->setTimeFromTimeString($solicitud->hora_inicio);
            $fecha_fin    = $fecha->copy()->setTimeFromTimeString($solicitud->hora_fin);

            Reservacion::create([
                'user_id'             => $solicitud->user_id,
                'cancha_id'           => $solicitud->cancha_id,
                'hora_inicio'         => $fecha_inicio,
                'hora_fin'            => $fecha_fin,
                'precio_total'        => $precioHora,
                'metodo_pago'         => 'Abono',
                'pago_estatus'        => 'PendienteEnSitio',
                'reservacion_estatus' => 'Confirmada'
            ]);
            $reservasCreadas++;
        }

        // Marcamos la solicitud original como Aprobada
        $solicitud->reservacion_estatus = 'Aprobada';
        $solicitud->save();

        return redirect()->route('admin.abonos.index')
            ->with('success', '¡Abono Aprobado! Se generaron ' . $reservasCreadas . ' reservas nuevas en el calendario.');
    }


    public function reject($id)
    {
        $solicitud = Reservaciones_Equipo::with('cancha')->findOrFail($id);

        $complejo = Auth::user()->complex;
        if (! $complejo || ! $solicitud->cancha || $solicitud->cancha->id_complejo !== $complejo->id) {
            abort(403, 'No tienes permiso para rechazar esta solicitud.');
        }

        $solicitud->reservacion_estatus = 'Rechazada';
        $solicitud->save();

        return redirect()->back()->with('success', 'Solicitud rechazada correctamente.');
    }
}