<?php

namespace Tests\Feature;

use App\Models\Admin_bloqueos;
use App\Models\Canchas;
use App\Models\Complejos;
use App\Models\Reservacion;
use App\Models\Reservaciones_Equipo;
use App\Models\Roles;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SportBookerFlowTest extends TestCase
{
    use RefreshDatabase;

    private function seedRolesAndComplex(): array
    {
        $rolSuper = Roles::firstOrCreate(['nombre' => 'SuperAdmin']);
        $rolAdmin = Roles::firstOrCreate(['nombre' => 'AdminCancha']);
        $rolOcasional = Roles::firstOrCreate(['nombre' => 'ClienteOcasional']);
        $rolRecurrente = Roles::firstOrCreate(['nombre' => 'ClienteRecurrente']);

        $superAdmin = User::factory()->create(['role_id' => $rolSuper->id, 'email' => 'super@test.local']);
        $adminCancha = User::factory()->create(['role_id' => $rolAdmin->id, 'email' => 'admin@test.local']);
        $cliente = User::factory()->create(['role_id' => $rolOcasional->id, 'email' => 'cliente@test.local']);
        $recurrente = User::factory()->create(['role_id' => $rolRecurrente->id, 'email' => 'equipo@test.local']);

        $complejo = Complejos::create([
            'admin_user_id' => $adminCancha->id,
            'nombre' => 'Complejo Central',
            'direccion' => 'Querétaro',
            'numero_contacto' => '4420000000',
            'status' => 'Activo',
        ]);

        $cancha = Canchas::create([
            'id_complejo' => $complejo->id,
            'nombre' => 'Cancha 1',
            'tipo_deporte' => 'Fútbol',
            'precio_por_hora' => 400.00,
            'status' => 'Disponible',
        ]);

        return compact('superAdmin', 'adminCancha', 'cliente', 'recurrente', 'complejo', 'cancha');
    }

    public function test_public_catalog_and_disponibilidad_api_exclude_reserved_and_blocked_hours(): void
    {
        $data = $this->seedRolesAndComplex();
        $fecha = Carbon::tomorrow()->format('Y-m-d');

        Reservacion::create([
            'user_id' => $data['cliente']->id,
            'cancha_id' => $data['cancha']->id,
            'hora_inicio' => "{$fecha} 10:00:00",
            'hora_fin' => "{$fecha} 11:00:00",
            'precio_total' => 400.00,
            'metodo_pago' => 'EnSitio',
            'pago_estatus' => 'PendienteEnSitio',
            'reservacion_estatus' => 'Confirmada',
        ]);

        Admin_bloqueos::create([
            'cancha_id' => $data['cancha']->id,
            'creada_por' => $data['adminCancha']->id,
            'hora_inicio' => "{$fecha} 14:00:00",
            'hora_fin' => "{$fecha} 16:00:00",
            'rason' => 'Mantenimiento',
        ]);

        $this->get('/')->assertOk();
        $this->get('/canchas')->assertOk()->assertSee('Cancha 1');

        $response = $this->getJson("/api/disponibilidad/{$data['cancha']->id}?fecha={$fecha}");
        $response->assertOk();

        $slots = $response->json();
        $this->assertContains('09:00', $slots);
        $this->assertNotContains('10:00', $slots);
        $this->assertNotContains('14:00', $slots);
        $this->assertNotContains('15:00', $slots);
        $this->assertContains('16:00', $slots);
    }

    public function test_ocasional_registration_uploads_documents_and_sets_pending_status(): void
    {
        Storage::fake('local');
        Roles::firstOrCreate(['nombre' => 'ClienteOcasional']);

        $response = $this->post(route('register.ocasional.store'), [
            'nombre' => 'Ana',
            'apellido' => 'López',
            'email' => 'ana@example.com',
            'password' => 'password123',
            'telefono' => '4421234567',
            'archivo_ine' => UploadedFile::fake()->create('ine.pdf', 100, 'application/pdf'),
            'archivo_dom' => UploadedFile::fake()->create('comprobante.png', 100, 'image/png'),
        ]);

        $response->assertRedirect(route('login'));

        $this->assertDatabaseHas('users', [
            'email' => 'ana@example.com',
            'status' => 'PendienteVerificacion',
        ]);

        $user = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertCount(2, $user->documents);
        foreach ($user->documents as $doc) {
            Storage::disk('local')->assertExists($doc->file_path);
        }
    }

    public function test_rbac_protects_admin_routes_and_backdoor_is_removed(): void
    {
        $data = $this->seedRolesAndComplex();

        $this->get('/arreglar-password')->assertNotFound();

        $this->get('/superadmin/admins')->assertRedirect(route('login'));
        $this->get('/admin/canchas')->assertRedirect(route('login'));

        $this->actingAs($data['cliente'])->get('/superadmin/admins')->assertForbidden();
        $this->actingAs($data['cliente'])->get('/admin/canchas')->assertForbidden();

        $this->actingAs($data['adminCancha'])->get('/superadmin/admins')->assertForbidden();
        $this->actingAs($data['adminCancha'])->get('/admin/canchas')->assertOk();

        $this->actingAs($data['superAdmin'])->get('/superadmin/admins')->assertOk();
    }

    public function test_superadmin_can_approve_pending_user(): void
    {
        $data = $this->seedRolesAndComplex();
        $pendiente = User::factory()->create([
            'status' => 'PendienteVerificacion',
            'email' => 'pending@example.com',
        ]);

        $this->actingAs($data['superAdmin'])
            ->get(route('superadmin.verificacion.aprobar', $pendiente->id))
            ->assertRedirect(route('superadmin.verificacion.index'));

        $this->assertSame('Aprobado', $pendiente->fresh()->status);
    }

    public function test_reservation_allows_adjacent_slots_blocks_overlaps_and_enforces_24h_cancellation(): void
    {
        $data = $this->seedRolesAndComplex();
        $fecha = Carbon::now()->addDays(3)->format('Y-m-d');

        // Primera reserva 19:00 - 20:00
        $this->actingAs($data['cliente'])->post(route('reservas.store'), [
            'cancha_id' => $data['cancha']->id,
            'fecha' => $fecha,
            'hora_inicio' => '19:00',
        ])->assertRedirect('/mi-dashboard');

        // Horario contiguo 20:00 - 21:00 debe permitirse
        $this->actingAs($data['cliente'])->post(route('reservas.store'), [
            'cancha_id' => $data['cancha']->id,
            'fecha' => $fecha,
            'hora_inicio' => '20:00',
        ])->assertRedirect('/mi-dashboard');

        // Traslape exacto 19:00 debe rechazarse
        $this->actingAs($data['cliente'])->post(route('reservas.store'), [
            'cancha_id' => $data['cancha']->id,
            'fecha' => $fecha,
            'hora_inicio' => '19:00',
        ])->assertSessionHasErrors('error');

        // Bloqueo de mantenimiento impide reservar
        Admin_bloqueos::create([
            'cancha_id' => $data['cancha']->id,
            'creada_por' => $data['adminCancha']->id,
            'hora_inicio' => "{$fecha} 12:00:00",
            'hora_fin' => "{$fecha} 13:00:00",
            'rason' => 'Reparación',
        ]);

        $this->actingAs($data['cliente'])->post(route('reservas.store'), [
            'cancha_id' => $data['cancha']->id,
            'fecha' => $fecha,
            'hora_inicio' => '12:00',
        ])->assertSessionHasErrors('error');

        // Reserva en menos de 24h: cliente no puede cancelar, AdminCancha sí
        $cercana = Reservacion::create([
            'user_id' => $data['cliente']->id,
            'cancha_id' => $data['cancha']->id,
            'hora_inicio' => Carbon::now()->addHours(6),
            'hora_fin' => Carbon::now()->addHours(7),
            'precio_total' => 400.00,
            'metodo_pago' => 'EnSitio',
            'pago_estatus' => 'PendienteEnSitio',
            'reservacion_estatus' => 'Confirmada',
        ]);

        $this->actingAs($data['cliente'])
            ->post(route('reservas.cancel', $cercana->id))
            ->assertSessionHas('error');
        $this->assertSame('Confirmada', $cercana->fresh()->reservacion_estatus);

        $this->actingAs($data['adminCancha'])
            ->post(route('reservas.cancel', $cercana->id))
            ->assertSessionHas('success');
        $this->assertSame('Cancelada', $cercana->fresh()->reservacion_estatus);
    }

    public function test_recurring_team_subscription_request_and_admin_approval(): void
    {
        $data = $this->seedRolesAndComplex();
        $inicio = Carbon::now()->addDays(2)->startOfDay();
        $fin = $inicio->copy()->addWeeks(2);

        $this->actingAs($data['recurrente'])->post(route('abonos.store'), [
            'cancha_id' => $data['cancha']->id,
            'dia_semana' => $inicio->dayOfWeek,
            'hora_inicio' => '18:00',
            'hora_fin' => '19:00',
            'fecha_inicio' => $inicio->format('Y-m-d'),
            'fecha_fin' => $fin->format('Y-m-d'),
        ])->assertRedirect('/mi-dashboard');

        $solicitud = Reservaciones_Equipo::firstOrFail();

        $this->actingAs($data['adminCancha'])
            ->get(route('admin.abonos.approve', $solicitud->id))
            ->assertRedirect(route('admin.abonos.index'));

        $this->assertSame('Aprobada', $solicitud->fresh()->reservacion_estatus);
        $this->assertSame(3, Reservacion::where('metodo_pago', 'Abono')->count());
    }

    public function test_database_seeder_runs_cleanly(): void
    {
        $this->seed();

        $this->assertDatabaseHas('roles_tabla', ['nombre' => 'SuperAdmin']);
        $this->assertDatabaseHas('users', ['email' => 'admin@complejo.com']);
        $this->assertDatabaseHas('complejos_tabla', ['nombre' => 'Complejo Deportivo Central']);
        $this->assertDatabaseCount('canchas_tabla', 5);
        $this->assertDatabaseCount('reservaciones_tabla', 3);

        $admin = User::where('email', 'admin@complejo.com')->firstOrFail();
        $this->assertNotNull($admin->complex);
    }
}
