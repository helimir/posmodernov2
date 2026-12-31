<?php

use App\Domain\Exceptions\DomainException;
use App\Domain\Sms\SmsPlantilla;
use Database\Seeders\MessageTemplateSeeder;
use Illuminate\Support\Facades\DB;

/**
 * F3-79-h — LA PLANTILLA DEL SMS: SU TEXTO Y LOS DATOS CON LOS QUE SE
 * COMPONE.
 *
 * REGLA que fija este fichero: *el texto del mensaje se COMPONE al encolarlo*.
 * Un SMS que compusiera su texto al enviarlo mandaria los datos de HOY, no
 * los del dia en que se encolo.
 *
 * Y UN MARCADOR SIN DATO ES UN FALLO, no un texto a medias: un mensaje con
 * `{{customer_name}}` dentro es un mensaje que no se puede mandar.
 *
 * Y EL TEXTO DE LA PLANTILLA NO ESTA EN EL CATALOGO DE LA I18N: ese catalogo
 * es el del OPERADOR, y el texto del mensaje lo lee el CLIENTE de la tienda.
 */
beforeEach(function () {
    $this->seed(MessageTemplateSeeder::class);

    $this->plantillas = app(SmsPlantilla::class);
});

/**
 * EL CATALOGO TIENE LAS TRES PLANTILLAS DEL NEGOCIO, CON SU TEXTO.
 *
 * REGLA que fija: *una plantilla es un dato del catalogo*, y su texto va con
 * ella (sin texto, una plantilla es un nombre).
 */
test('test_el_catalogo_tiene_las_tres_plantillas_con_su_texto', function () {
    $plantillas = DB::table('message_templates')->orderBy('tag_name')->get();

    expect($plantillas)->toHaveCount(3);

    $factura = $plantillas->firstWhere('tag_name', 'invoice_reminder');

    expect((string) $factura->type)->toBe('invoice')
        ->and((string) $factura->body)->toContain('{{customer_name}}')
        ->and((string) $factura->body)->toContain('{{payable_amount}}');
});

/**
 * Y LA PLANTILLA QUE NO ESTA NO SE INVENTA.
 */
test('test_una_plantilla_que_no_existe_no_se_inventa', function () {
    expect(fn () => $this->plantillas->plantilla('no_existe'))
        ->toThrow(DomainException::class, null, 'domain.sms.sin_plantilla');
});

/**
 * EL TEXTO SE COMPONE CON LOS DATOS DE QUIEN LO RECIBE.
 *
 * REGLA que fija: *el marcador y el dato tienen la misma clave*. Y el texto
 * compuesto NO lleva ningun marcador dentro.
 */
test('test_el_texto_se_compone_con_los_datos_de_quien_lo_recibe', function () {
    $plantilla = $this->plantillas->plantilla('birthday_greeting');

    $texto = $this->plantillas->componer((string) $plantilla->body, $this->plantillas->datosDe('Ana', '+584121234567'));

    expect($texto)->toContain('Ana')
        ->and($texto)->not->toContain('{{')
        ->and($texto)->not->toContain('}}');
});

/**
 * Y UN MARCADOR SIN DATO ES UN FALLO: el mensaje sale entero o no sale.
 *
 * REGLA que fija: *un texto a medias dice una cosa que no quiere decir*. Un
 * mensaje con `{{customer_name}}` dentro no se puede mandar, y el dominio lo
 * dice con su codigo en vez de dejarlo pasar.
 */
test('test_un_marcador_sin_dato_es_un_fallo_y_no_un_texto_a_medias', function () {
    $plantilla = $this->plantillas->plantilla('invoice_reminder');

    expect(fn () => $this->plantillas->componer((string) $plantilla->body, [
        'customer_name' => 'Ana',
    ]))->toThrow(DomainException::class, null, 'domain.sms.plantilla_sin_dato');
});
