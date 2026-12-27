<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Admin_bloqueos;
use App\Models\Canchas;
use App\Models\Reservacion;
use App\Models\User;
use Carbon\Carbon;

class ReservacionController extends Controller
{
    public function store(Request $request)
    {
        // 1. VALIDAR DATOS DEL FORMULARIO
        $request->validate([
            'cancha_id'   => 'required|exists:canchas_tabla,id',
            'fecha'       => 'required|date|after_or_equal:today',
            'hora_inicio' => 'required',
        ]);

        $usuario = Auth::user();
        $cancha_id = $request->cancha_id;

        // 2. CONSTRUIR FECHAS CARBON
        $fecha_inicio = Carbon::parse($request->fecha . ' ' . $request->hora_inicio);
        $fecha_fin = $fecha_inicio->copy()->addHour();

        // 3. VALIDACIÓN DE DISPONIBILIDAD (traslape estricto para permitir horarios contiguos)
        $existeConflicto = Reservacion::where('cancha_id', $cancha_id)
            ->where('hora_inicio', '<', $fecha_fin)
            ->where('hora_fin', '>', $fecha_inicio)
            ->where('reservacion_estatus', '!=', 'Cancelada')
            ->exists();

        if ($existeConflicto) {
            return back()->withErrors(['error' => '¡Lo sentimos! Ese horario ya está ocupado.']);
        }

        $existeBloqueo = Admin_bloqueos::where('cancha_id', $cancha_id)
            ->where('hora_inicio', '<', $fecha_fin)
            ->where('hora_fin', '>', $fecha_inicio)
            ->exists();

        if ($existeBloqueo) {
            return back()->withErrors(['error' => '¡Lo sentimos! Ese horario está bloqueado por mantenimiento.']);
        }

        // 4. PRECIO
        $cancha = Canchas::findOrFail($cancha_id);
        $precioTotal = $cancha->precio_por_hora;

        // 5. CREAR
        Reservacion::create([
            'user_id'             => $usuario->id,
            'cancha_id'           => $cancha_id,
            'hora_inicio'         => $fecha_inicio,
            'hora_fin'            => $fecha_fin,
            'precio_total'        => $precioTotal,
            'metodo_pago'         => 'EnSitio',
            'pago_estatus'        => 'PendienteEnSitio',
            'reservacion_estatus' => 'Confirmada',
        ]);

        // 6. REDIRECCIONAR AL DASHBOARD
        return redirect('/mi-dashboard')->with('success', '¡Reserva confirmada con éxito!');
    }

    /**
     * Cancela una reserva si cumple con las reglas.
     */
    public function cancel($id)
    {
        // 1. Buscar la reserva
        $reserva = Reservacion::with('cancha')->find($id);

        if (! $reserva) {
            return back()->with('error', 'Reserva no encontrada.');
        }

        $usuarioLogueado = Auth::user()->loadMissing('role', 'complex');
        $rolNombre = $usuarioLogueado->role?->nombre;

        $esDuenio = $reserva->user_id === $usuarioLogueado->id;
        $esAdminDelComplejo = $rolNombre === 'AdminCancha'
            && $usuarioLogueado->complex
            && $reserva->cancha
            && $reserva->cancha->id_complejo === $usuarioLogueado->complex->id;
        $esSuperAdmin = $rolNombre === 'SuperAdmin';
        $esAdmin = $esAdminDelComplejo || $esSuperAdmin;

        if (! $esDuenio && ! $esAdmin) {
            return back()->with('error', 'No tienes permiso para cancelar esta reserva.');
        }

        // 2. REGLA DE NEGOCIO (Tiempo límite de 24 h para clientes)
        if (! $esAdmin) {
            $limiteCancelacion = Carbon::parse($reserva->hora_inicio)->subDay();

            if (now() > $limiteCancelacion) {
                return back()->with('error', 'Lo sentimos, solo puedes cancelar con 24 horas de anticipación.');
            }
        }

        // 3. EJECUTAR CANCELACIÓN
        $reserva->reservacion_estatus = 'Cancelada';
        $reserva->save();

        return back()->with('success', 'La reserva ha sido cancelada correctamente.');
    }

    public function create($id)
    {
        $cancha = \App\Models\Canchas::findOrFail($id);
        return view('reservas.cancha-disponibilidad', compact('cancha'));
    }
}