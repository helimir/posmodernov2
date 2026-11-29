<?php

use App\Domain\Checkout\CheckoutInput;
use App\Domain\Checkout\CheckoutLineInput;
use App\Domain\Checkout\CheckoutPaymentInput;
use App\Domain\Checkout\CheckoutService;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * F3-09 — el OUTBOX de la emision fiscal.
 *
 * REGLA que fija: *una venta cobrada NO puede quedarse sin comprobante y sin
 * trabajo pendiente*.
 *
 * EL HUECO QUE ESTA UNIDAD CIERRA: la emision fiscal (T2) ocurre FUERA de la
 * transaccion de la venta (T1), porque la llamada al actor intermedio es I/O
 * externo y no puede vivir dentro de un bloqueo de fila. Si el proceso MUERE
 * entre el commit de T1 y la emision, la venta queda COBRADA, sin documento
 * emitido y sin nada que recuerde que hay que emitirla. El reintento era
 * MANUAL, y un reintento manual no ocurre el dia que se cierra el mes.
 *
 * LA SOLUCION es el OUTBOX: el mensaje se escribe DENTRO de la transaccion de
 * la venta, y el emisor corre DESPUES, con su propia transaccion.
 *
 * Y EL OUTBOX NO ES UNA TABLA NUEVA: es el PROPIO documento fiscal en
 * borrador (`fiscal_documents.status = 'draft'`). Un documento en borrador
 * es exactamente "una venta que espera su comprobante", y su cabecera ya
 * lleva el identificador de la reserva (`reservation_id`): el reproductor
 * REUTILIZA esa reserva y no reserva un numero nuevo.
 *
 * Y EL REPRODUCTOR ES UNO SOLO: `ops:emit-fiscal`, el mismo comando que ya
 * reintentaba las ventas en `fiscal_failed`. Dos reproductores del mismo
 * trabajo son el mismo trabajo hecho dos veces.
 *
 * El escenario es el de DEMOSTRACION del repo (`PosFixture`), con el
 * interruptor de emision ENCENDIDO.
 */
beforeEach(function () {
    $this->escenario = PosFixture::escenario();
    $this->usuario = PosFixture::usuario($this->escenario['store_id']);

    config(['fiscal.emission_enabled' => true]);
});

/**
 * La venta COBRADA con T1 commiteada y T2 SIN ejecutar.
 *
 * ASI SE SIMULA LA MUERTE DEL PROCESO: el checkout del DOMINIO es T1 entero,
 * y la emision (T2) la dispara el CONTROLADOR, fuera de la transaccion. Cobrar
 * con el dominio y NO emitir es exactamente el estado en el que queda la base
 * cuando el proceso muere entre el commit y la emision.
 *
 * @param  array<string, int>  $escenario
 */
function venta_cobrada_sin_comprobante(array $escenario, $usuario): int
{
    $contexto = new PosContext(DB::connection(), (int) $usuario->id);

    $resultado = app(CheckoutService::class)->checkout(new CheckoutInput(
        storeId: (int) $contexto->store()->id,
        customerId: null,
        documentSeriesId: (int) $contexto->documentSeriesId(),
        controlSeriesId: (int) $contexto->controlSeriesId(),
        providerKind: $contexto->providerKind(),
        lines: [
            new CheckoutLineInput(
                productId: $escenario['product_id'],
                quantity: '2',
                unitPrice: '25.0000',
            ),
        ],
        payments: [
            new CheckoutPaymentInput(
                paymentMethodId: $escenario['payment_method_id'],
                amount: '58.0000',
                paymentMethodType: 'cash',
            ),
        ],
        accounts: $contexto->accounts(),
        issuedAt: $contexto->issuedAt(),
        businessDate: $contexto->businessDate(),
        // EL INTERRUPTOR de emision ENCENDIDO: la venta espera su comprobante.
        emissionEnabled: true,
        actorId: (int) $usuario->id,
    ));

    return $resultado->saleId;
}

/**
 * F3-09 — la venta cobrada sin comprobante la emite el reproductor, con el
 * MISMO numero reservado.
 *
 * REGLA que fija: *una venta cobrada sin comprobante NO se pierde, y el
 * reproductor NO quema numeros*.
 *
 * Y LA DIFERENCIA CON EL REINTENTO MANUAL: la venta NO esta en
 * `fiscal_failed` (el proceso murio antes de que la emision empezara, y no
 * fallo nada), asi que el reintento manual no la encontraba. Y el numero del
 * documento es el MISMO que se reservo la primera vez: la serie no avanza, y
 * hay UNA sola reserva.
 */
test('test_la_venta_cobrada_sin_comprobante_la_emite_el_reproductor_con_el_mismo_numero_reservado', function () {
    $saleId = venta_cobrada_sin_comprobante($this->escenario, $this->usuario);

    $venta = DB::table('sales')->where('id', $saleId)->first();

    // 1. La venta esta COBRADA...
    expect((string) $venta->status)->toBe('paid');

    // 2. ...y NO esta en `fiscal_failed`: no fallo nada, el proceso murio
    //    antes de que la emision empezara. Este es el hueco que el reintento
    //    manual no cubria.
    expect((string) $venta->status)->not->toBe('fiscal_failed');

    // 3. Y su comprobante esta EN BORRADOR: el MENSAJE del outbox, escrito
    //    con la venta, en su misma transaccion.
    $documentId = (int) $venta->fiscal_document_id;
    $numero = (int) DB::table('fiscal_documents')->where('id', $documentId)->value('number');

    expect($documentId)->not->toBe(0)
        ->and(DB::table('fiscal_documents')->where('id', $documentId)->value('status'))->toBe('draft');

    // 4. El mensaje lleva el identificador de la RESERVA: el reproductor
    //    reutiliza esa reserva, no reserva otra.
    $reservaId = (int) DB::table('fiscal_documents')->where('id', $documentId)->value('reservation_id');

    expect($reservaId)->not->toBe(0);

    // 5. El correlativo y el control, ANTES del reproductor.
    $correlativo = (int) DB::table('fiscal_series')
        ->where('id', $this->escenario['document_series_id'])->value('next_number');

    $control = (int) DB::table('fiscal_series')
        ->where('id', $this->escenario['control_series_id'])->value('next_number');

    // 6. EL REPRODUCTOR: va a la cola de lo pendiente y la emite.
    $codigo = Artisan::call('ops:emit-fiscal');

    expect($codigo)->toBe(0)
        ->and(Artisan::output())->toContain((string) $saleId);

    // 7. El documento queda EMITIDO...
    expect(DB::table('fiscal_documents')->where('id', $documentId)->value('status'))->toBe('issued');

    // 8. ...con el MISMO numero que se reservo: el reintento NO quema
    //    numeros, y el correlativo NO avanzo.
    expect((int) DB::table('fiscal_documents')->where('id', $documentId)->value('number'))->toBe($numero)
        ->and((int) DB::table('fiscal_series')
            ->where('id', $this->escenario['document_series_id'])->value('next_number'))->toBe($correlativo);

    // 9. Y hay UNA sola reserva del documento: la que ya tenia.
    expect(DB::table('fiscal_document_reservations')
        ->where('series_id', $this->escenario['document_series_id'])
        ->where('reference_type', 'sale')
        ->where('reference_id', $saleId)
        ->count())->toBe(1);

    // 10. Y el CONTROL tampoco avanza: el documento reutiliza el control que
    //     la venta ya reservo.
    expect((int) DB::table('fiscal_series')
        ->where('id', $this->escenario['control_series_id'])->value('next_number'))->toBe($control)
        ->and(DB::table('fiscal_document_control_assignments')
            ->where('fiscal_document_id', $documentId)->count())->toBe(1);

    // 11. Y la venta vuelve a su estado de PAGO.
    expect(DB::table('sales')->where('id', $saleId)->value('status'))->toBe('paid');
});

/**
 * F3-09 — el mensaje del outbox se escribe DENTRO de la transaccion de la
 * venta.
 *
 * REGLA que fija: *el mensaje va con la venta, o no va*. Si el mensaje se
 * escribiera fuera de la transaccion, un fallo de la venta dejaria un
 * comprobante que no corresponde a ninguna venta, y el fallo inverso —la
 * venta sin mensaje— es el que esta unidad cierra.
 *
 * El fallo se provoca en el RANGO DE CONTROL: la reserva del numero de
 * control se agota, T1 se revierte entera, y el mensaje tiene que irse con
 * ella.
 */
test('test_el_borrador_del_comprobante_se_escribe_dentro_de_la_transaccion_de_la_venta', function () {
    // El rango de CONTROL se agota: su reserva falla y T1 se revierte.
    DB::table('fiscal_series')
        ->where('id', $this->escenario['control_series_id'])
        ->update([
            'next_number' => 2,
            'to_number' => 1,
            'updated_at' => now(),
        ]);

    expect(fn () => venta_cobrada_sin_comprobante($this->escenario, $this->usuario))
        ->toThrow(RuntimeException::class);

    // 1. Ni venta ni borrador: el mensaje del outbox va con la venta.
    expect(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('fiscal_documents')->count())->toBe(0);

    // 2. Y el numero del documento VOLVIO: la serie no tiene hueco.
    expect((int) DB::table('fiscal_series')
        ->where('id', $this->escenario['document_series_id'])->value('next_number'))->toBe(1)
        ->and(DB::table('fiscal_document_reservations')->count())->toBe(0);
});

/**
 * F3-09 — el reproductor es IDEMPOTENTE.
 *
 * REGLA que fija: *correr el reproductor dos veces NO emite dos veces*. Una
 * doble emision ante la autoridad NO se puede deshacer (el numero publicado
 * no vuelve al correlativo), asi que el segundo paso tiene que ser un
 * no-op: ni una segunda llamada al actor intermedio, ni un segundo evento de
 * emision, ni un numero nuevo.
 */
test('test_el_reproductor_no_emite_dos_veces_la_misma_venta', function () {
    $saleId = venta_cobrada_sin_comprobante($this->escenario, $this->usuario);

    $documentId = (int) DB::table('sales')->where('id', $saleId)->value('fiscal_document_id');

    // 1. La primera pasada emite.
    expect(Artisan::call('ops:emit-fiscal'))->toBe(0);

    $eventos = DB::table('fiscal_document_events')->where('fiscal_document_id', $documentId)->count();

    $correlativo = (int) DB::table('fiscal_series')
        ->where('id', $this->escenario['document_series_id'])->value('next_number');

    // 2. La segunda pasada NO emite otra vez: la venta ya no esta pendiente.
    expect(Artisan::call('ops:emit-fiscal'))->toBe(0);

    // 3. Y no hay un segundo evento de emision, ni un numero nuevo, ni una
    //    segunda reserva.
    expect(DB::table('fiscal_document_events')->where('fiscal_document_id', $documentId)->count())->toBe($eventos)
        ->and(DB::table('fiscal_documents')->where('id', $documentId)->value('status'))->toBe('issued')
        ->and((int) DB::table('fiscal_series')
            ->where('id', $this->escenario['document_series_id'])->value('next_number'))->toBe($correlativo)
        ->and(DB::table('fiscal_document_reservations')
            ->where('series_id', $this->escenario['document_series_id'])
            ->where('reference_type', 'sale')
            ->where('reference_id', $saleId)
            ->count())->toBe(1);
});

/**
 * F3-09 — una venta ANULADA no se emite.
 *
 * REGLA que fija: *el guard de la venta anulada sigue en pie*. Una venta
 * anulada (F3-03) no espera ningun comprobante: su numero se consume con la
 * anulacion y su correccion es una NOTA, no una emision. El reproductor no
 * puede resucitar una venta anulada.
 */
test('test_una_venta_anulada_no_se_emite', function () {
    $saleId = venta_cobrada_sin_comprobante($this->escenario, $this->usuario);

    $documentId = (int) DB::table('sales')->where('id', $saleId)->value('fiscal_document_id');

    // 1. La venta se anula.
    DB::table('sales')->where('id', $saleId)->update([
        'status' => 'cancelled',
        'updated_at' => now(),
    ]);

    // 2. El reproductor no la emite.
    expect(Artisan::call('ops:emit-fiscal'))->toBe(0);

    expect(DB::table('fiscal_documents')->where('id', $documentId)->value('status'))->toBe('draft')
        ->and(DB::table('fiscal_document_events')->where('fiscal_document_id', $documentId)->count())->toBe(0);
});

/**
 * F3-09 — con el interruptor APAGADO no se emite nada.
 *
 * REGLA que fija: *el interruptor apagado es una emision que NO ocurre*, no
 * una emision que falla. El reproductor es una emision mas, asi que con el
 * interruptor apagado no emite: ni las ventas pendientes de antes, ni las
 * nuevas.
 */
test('test_el_reproductor_no_emite_nada_con_el_interruptor_apagado', function () {
    $saleId = venta_cobrada_sin_comprobante($this->escenario, $this->usuario);

    $documentId = (int) DB::table('sales')->where('id', $saleId)->value('fiscal_document_id');

    config(['fiscal.emission_enabled' => false]);

    expect(Artisan::call('ops:emit-fiscal'))->toBe(0);

    expect(DB::table('fiscal_documents')->where('id', $documentId)->value('status'))->toBe('draft')
        ->and(DB::table('fiscal_document_events')->where('fiscal_document_id', $documentId)->count())->toBe(0);
});
