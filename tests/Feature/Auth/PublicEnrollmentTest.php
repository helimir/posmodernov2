<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * EL REGISTRO PUBLICO NO CREA PERSONAS: crea SOLICITUDES.
     *
     * Antes creaba un usuario sin rol, sin tienda y sin auditoria, y ademas
     * lo dejaba DENTRO de la aplicacion. Ahora deja una solicitud que espera
     * a un administrador, y la persona sigue fuera.
     */
    public function test_el_registro_publico_crea_una_solicitud_y_no_una_persona(): void
    {
        $respuesta = $this->post('/register', [
            'name' => 'Ana',
            'email' => 'ana@example.com',
        ]);

        $respuesta->assertRedirect(route('register.pending'));

        $this->assertGuest();

        $this->assertDatabaseHas('enrollment_requests', [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'status' => 'pending',
        ]);

        $this->assertDatabaseMissing('users', ['email' => 'ana@example.com']);
    }

    /**
     * LA SOLICITUD NO GUARDA NINGUNA CONTRASENA.
     *
     * La contrasena la pone el ADMINISTRADOR al aprobar: una contrasena nunca
     * se guarda en una tabla que el publico escribe.
     */
    public function test_la_solicitud_no_guarda_ninguna_contrasena(): void
    {
        $this->post('/register', [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'una-clave-que-nadie-debe-guardar',
            'password_confirmation' => 'una-clave-que-nadie-debe-guardar',
        ]);

        $this->assertNotContains('password', DB::getSchemaBuilder()->getColumnListing('enrollment_requests'));

        $this->assertSame(0, DB::table('users')->count());
    }

    /**
     * UN CORREO QUE YA ESTA EN USO LO DICE EL DOMINIO: y lo dice con el
     * texto del CATALOGO, no con una frase escrita en la puerta.
     */
    public function test_un_correo_que_ya_existe_lo_dice_el_dominio(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $respuesta = $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com']);

        $respuesta->assertStatus(422);
        $respuesta->assertJsonStructure(['errorMsg']);

        $this->assertSame(0, DB::table('enrollment_requests')->count());
    }

    /**
     * UN CORREO NO SE SOLICITA DOS VECES.
     */
    public function test_un_correo_no_se_solicita_dos_veces(): void
    {
        $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com'])->assertRedirect();

        $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com'])->assertStatus(422);

        $this->assertSame(1, DB::table('enrollment_requests')->count());
    }

    /**
     * LA SOLICITUD QUEDA ANOTADA: aunque la pidio alguien sin sesion.
     */
    public function test_la_solicitud_queda_anotada(): void
    {
        $this->post('/register', ['name' => 'Ana', 'email' => 'ana@example.com']);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'enrollment.requested',
            'entity_type' => 'enrollment_request',
        ]);
    }

    /**
     * LA PUERTA PUBLICA ESTA LIMITADA: no es un buzon sin fin.
     */
    public function test_la_puerta_publica_esta_limitada(): void
    {
        // SU PROPIA IP: el limite cuenta por IP, y los tests anteriores ya
        // gastaron la cuota del origen del test.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);

        // UN CORREO DISTINTO CADA VEZ: si se repitiera, el DOMINIO lo
        // rechazaria por correo en uso y no estariamos probando el limite.
        for ($intento = 0; $intento < 5; $intento++) {
            $this->post('/register', [
                'name' => 'Ana',
                'email' => "ana{$intento}@example.com",
            ])->assertRedirect();
        }

        $this->post('/register', [
            'name' => 'Ana',
            'email' => 'ana@otro.example.com',
        ])->assertStatus(429);
    }
}
