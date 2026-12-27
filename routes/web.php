<?php

use App\Http\Controllers\AdminAbonoController;
use App\Http\Controllers\AdminUsuarioController;
use App\Http\Controllers\AdminVerificacionController;
use App\Http\Controllers\BloqueoController;
use App\Http\Controllers\CanchaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\ReservacionController;
use App\Http\Controllers\SolicitudAbonoController;
use Illuminate\Support\Facades\Route;

// --- Rutas públicas ---
Route::get('/', function () {
    return view('home');
})->name('home');

Route::get('/canchas', [CanchaController::class, 'catalogo'])->name('canchas.catalogo');
Route::get('/canchas/detalle', [CanchaController::class, 'detalle'])->name('cancha.detalle');

Route::get('/registro', function () {
    return view('auth.registrarse');
})->name('registrarse');

Route::get('/registro/Usuario_ocasional', [RegistroController::class, 'showOcasional'])
    ->name('register.ocasional');
Route::post('/registro/Usuario_ocasional', [RegistroController::class, 'storeOcasional'])
    ->name('register.ocasional.store');

Route::get('/registro/recurrente', [RegistroController::class, 'showRecurrente'])
    ->name('register.recurrente');
Route::post('/registro/recurrente', [RegistroController::class, 'storeRecurrente'])
    ->name('register.recurrente.store');

// --- Rutas autenticadas ---
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->middleware('verified')->name('dashboard');

    Route::get('/mi-dashboard', [DashboardController::class, 'index'])->name('mi-dashboard');

    Route::get('/reservar/{id}', [ReservacionController::class, 'create'])->name('reservas.create');
    Route::post('/reservar', [ReservacionController::class, 'store'])->name('reservas.store');
    Route::post('/reservas/cancelar/{id}', [ReservacionController::class, 'cancel'])->name('reservas.cancel');

    Route::get('/perfil', [PerfilController::class, 'ver'])->name('perfil');
    Route::get('/perfil/editar', [PerfilController::class, 'editar'])->name('perfil.editar');
    Route::put('/perfil/editar', [PerfilController::class, 'update'])->name('perfil.update');
    Route::get('/perfil/documento/{id}', [PerfilController::class, 'verDocumento'])->name('perfil.documento');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// --- Cliente Recurrente (abonos de equipo) ---
Route::middleware(['auth', 'role:ClienteRecurrente'])->group(function () {
    Route::get('/solicitar-abono', [SolicitudAbonoController::class, 'create'])->name('abonos.create');
    Route::post('/solicitar-abono', [SolicitudAbonoController::class, 'store'])->name('abonos.store');
});

// --- Administrador de Cancha ---
Route::middleware(['auth', 'role:AdminCancha'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/canchas', [CanchaController::class, 'index'])->name('canchas.index');
    Route::get('/canchas/crear', [CanchaController::class, 'create'])->name('canchas.create');
    Route::post('/canchas', [CanchaController::class, 'store'])->name('canchas.store');
    Route::get('/canchas/{id}/editar', [CanchaController::class, 'edit'])->name('canchas.edit');
    Route::put('/canchas/{id}', [CanchaController::class, 'update'])->name('canchas.update');
    Route::delete('/canchas/{id}', [CanchaController::class, 'destroy'])->name('canchas.destroy');

    Route::get('/abonos/pendientes', [AdminAbonoController::class, 'index'])->name('abonos.index');
    Route::get('/abonos/aprobar/{id}', [AdminAbonoController::class, 'approve'])->name('abonos.approve');
    Route::get('/abonos/rechazar/{id}', [AdminAbonoController::class, 'reject'])->name('abonos.reject');

    Route::get('/bloqueos/crear', [BloqueoController::class, 'create'])->name('bloqueos.create');
    Route::post('/bloqueos', [BloqueoController::class, 'store'])->name('bloqueos.store');
});

// --- Super Administrador ---
Route::middleware(['auth', 'role:SuperAdmin'])->group(function () {
    Route::get('/admin/pendientes', [AdminVerificacionController::class, 'index']);

    Route::prefix('superadmin')->name('superadmin.')->group(function () {
        Route::get('/admins', [AdminUsuarioController::class, 'index'])->name('admins.index');
        Route::get('/admins/crear', [AdminUsuarioController::class, 'create'])->name('admins.create');
        Route::post('/admins', [AdminUsuarioController::class, 'store'])->name('admins.store');
        Route::get('/admins/{id}/editar', [AdminUsuarioController::class, 'edit'])->name('admins.edit');
        Route::put('/admins/{id}', [AdminUsuarioController::class, 'update'])->name('admins.update');
        Route::delete('/admins/{id}', [AdminUsuarioController::class, 'destroy'])->name('admins.destroy');

        Route::get('/verificacion', [AdminVerificacionController::class, 'index'])->name('verificacion.index');
        Route::get('/verificacion/aprobar/{id}', [AdminVerificacionController::class, 'aprobar'])->name('verificacion.aprobar');
        Route::get('/verificacion/rechazar/{id}', [AdminVerificacionController::class, 'rechazar'])->name('verificacion.rechazar');
        Route::get('/documentos/{id}', [AdminVerificacionController::class, 'descargarDocumento'])->name('documentos.descargar');
    });
});

require __DIR__.'/auth.php';
