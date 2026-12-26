<?php

use Illuminate\Support\Facades\DB;

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

/**
 * EL REGISTRO PUBLICO DEJA UNA SOLICITUD, NO UNA PERSONA.
 *
 * Antes este test afirmaba lo contrario ("new users can register"): que el
 * registro creaba un usuario y lo dejaba dentro. Eso era el defecto: una
 * persona sin rol, sin tienda y sin auditoria, pero DENTRO de la aplicacion.
 */
test('the public register leaves a request and no session', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
    ]);

    $response->assertRedirect(route('register.pending'));

    $this->assertGuest();

    expect(DB::table('enrollment_requests')->where('email', 'test@example.com')->count())->toBe(1)
        ->and(DB::table('users')->where('email', 'test@example.com')->count())->toBe(0);
});
