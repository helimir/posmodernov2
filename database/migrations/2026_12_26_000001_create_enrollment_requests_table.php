<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_requests', function (Blueprint $table) {
            $table->id();

            // LAS DOS COSAS DE UNA SOLICITUD: un nombre y un correo. Ni rol,
            // ni ambito, ni contrasena: los pone el administrador al aprobar,
            // y la contrasena no se guarda en una tabla que escribe una puerta
            // SIN SESION.
            $table->string('name', 255);
            $table->string('email', 255);

            // EL ESTADO: `pending`, `approved` o `rejected` (el enum del
            // dominio). Y el PLAZO: una solicitud que nadie atiende en
            // treinta dias ya no espera a nadie.
            $table->string('status', 20)->default('pending');
            $table->timestampTz('expires_at');

            // EL ALTA QUE SE APROBO: la persona, su rol y su ambito.
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('role_id')->nullable()->index()->constrained('roles')->nullOnDelete();
            $table->jsonb('stores')->nullable();

            // QUIEN DECIDIO, CUANDO Y POR QUE.
            $table->foreignId('decided_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestampsTz();

            $table->index(['status', 'created_at']);
        });

        // UN CORREO, UNA SOLICITUD VIVA: el indice unico PARCIAL solo mira las
        // pendientes, y el indice es la RED contra dos puertas a la vez (el
        // dominio es el que decide, este es el que no se rompe).
        DB::statement("CREATE UNIQUE INDEX enrollment_requests_correo_vivo ON enrollment_requests (lower(email)) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_requests');
    }
};
