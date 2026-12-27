<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ComplejoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $adminId = DB::table('users')->where('email', 'admin@complejo.com')->value('id') ?? 1;

        DB::table('complejos_tabla')->insert([
            [
                'admin_user_id' => $adminId,

                'nombre' => 'Complejo Deportivo Central',
                'direccion' => 'Querétaro, Querétaro',
                'numero_contacto' => '4420000000',
                'imagen_url' => null, 
                'descripcion' => 'Complejo principal para pruebas del equipo.', 
                'status' => 'Activo', 
                
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ],
        ]);
    }
}