<?php

use Tests\Support\DomainLiteralScanner;

/**
 * F3-27 - El DOMINIO HABLA CODIGOS, ENTERO.
 *
 * REGLA que fija: *el DOMINIO no lanza una frase: lanza un CODIGO*. Y el
 * texto va donde le toca: el de una PANTALLA, al CATALOGO (en los dos
 * idiomas); el de un OPERADOR (la consola o el log), al `detail` del codigo.
 *
 * EL PROBLEMA que esta regla cierra: la F3-21 dio al dominio una excepcion
 * TIPADA con un codigo, y la F3-24 la extdio al camino de la emision. Pero
 * el INTERIOR del dominio seguia hablando en castellano: 149 `throw` con un
 * literal dentro, y el que los escribia no era el que los leia. Una frase en
 * el codigo no se traduce, no se revisa y no se busca, y NADA lo ata: una
 * frase nueva deja la suite en VERDE porque nadie mira el codigo del dominio.
 *
 * EL CRITERIO, Y POR QUE ES EL DE "QUIEN LEE EL TEXTO": una frase que una
 * persona puede leer EN UNA PANTALLA es COPY (sale del catalogo); una frase
 * que SOLO ve el operador en la consola o en el log es un DIAGNOSTICO (viaja
 * en el `detail` del codigo). El texto del COMPROBANTE FISCAL no es copy: las
 * plantillas (`ReceiptTemplate`, `ContingencyFormTemplate`) imprimen el
 * documento, y sus tokens son DATOS DEL PERFIL (F1 art. 8), no copy de la
 * aplicacion. Y la ENTREGA en segundo plano es diagnostico: su fallo no lo ve
 * ninguna persona.
 *
 * Y EL ESCANER LO VIGILA CON UNA LISTA POSITIVA: los diagnosticos son
 * legitimos (su frase va en el `detail`), y sin la lista el guardian se
 * apagaria con ellos. La lista vive en un solo sitio
 * (`DomainErrorCode::diagnosticos()`), y las clases que AUN lanzan su frase
 * estan tambien en una lista, con su motivo: es la DEUDA con nombre.
 */
test('test_el_dominio_no_lanza_una_frase_sino_un_codigo', function () {
    // 1. El DOMINIO no lanza frases: los hallazgos son cero.
    $hallazgos = DomainLiteralScanner::hallazgos();

    expect($hallazgos)->toBeEmpty(DomainLiteralScanner::mensajeDeFallo($hallazgos));

    // 2. Y EL ESCANER NO ES VACIO: un fichero que lanza una frase SE
    //    DETECTA. Sin esto, un escaner roto pasaria en verde.
    $delFixture = array_values(array_filter(
        DomainLiteralScanner::hallazgos(base_path('tests/Fixtures')),
        static fn (array $hallazgo): bool => str_ends_with($hallazgo['ruta'], 'tests/Fixtures/DomainLiteralFixture.php')
    ));

    expect($delFixture)->not->toBeEmpty('El escaner no encuentra nada: no escanea.')
        ->and(array_map(static fn (array $h): string => $h['tipo'], $delFixture))
        ->toContain('frase-sin-codigo');
});

/**
 * Y EL CRITERIO esta ESCRITO Y POR CLASE, y el inventario dice CUANTAS
 * frases hay de cada tipo.
 *
 * Y EL INVENTARIO ES EL DEL CONTRATO: las 35 frases de la F3-27, las 114 de
 * la F3-29, las 10 de la cotizacion (F3-31) y las 15 de las tarjetas de
 * regalo (F3-34), partida en copy de pantalla y diagnostico de operador. El
 * recuento solo BAJA cuando la DEUDA se convierte en codigos, y SUBE cuando
 * el DOMINIO crece: la unidad que abre un modulo nuevo declara sus fallos.
 *
 * Y LA F3-36 (el catalogo del legacy) SUMO tres: los fallos de la carga del
 * catalogo son de OPERADOR (la carga la hace el mantenedor, desde la consola,
 * el dia del corte), asi que son diagnosticos y su frase viaja en el `detail`.
 *
 * Y LA F3-37 (el backoffice de las cotizaciones) SUMO SIETE: seis en el
 * servicio de las cotizaciones (la que no se puede cancelar, la que esta
 * cancelada, la cancelacion sin motivo y la que no existe) y una en el
 * modelo del documento. Los tres codigos NUEVOS son de COPY (los ve alguien
 * en una pantalla) y los demas son codigos ya declarados que ahora se lanzan
 * desde otro sitio.
 *
 * Y LA F3-38 (las campanas de tarjetas) SUMO DOCE: diez en el servicio de las
 * campanas (la campana sin nombre, la que no tiene tarjetas, la que concede un
 * saldo que no es positivo, la que caduca en una fecha que ya paso, la que
 * declara una categoria que no existe o no dice donde se carga, la tarjeta
 * que no es de ninguna campana y la campana que no existe) y dos en el
 * servicio de las tarjetas (la que ya se vendio y la que todavia no se
 * vendio). Todos son de COPY: los ve alguien en una pantalla.
 *
 * Y LA F3-39 (las transferencias entre almacenes) SUMO ONCE Y CAMBIO CINCO: la
 * transferencia tiene PANTALLA (la lista, la ficha y el alta), asi que sus
 * fallos dejan de ser DIAGNOSTICOS (los veia solo el operador, porque el
 * dominio era huerfano) y pasan a ser COPY (los ve una persona). Los cinco
 * codigos del diagnostico se retiran y entran trece codigos de copy: la
 * transferencia que no existe, la que va a la misma tienda, la que no tiene
 * lineas, la que esta en un estado en el que la operacion no aplica, el lote
 * de salida que no existe, el que no es del producto, el que no esta en el
 * origen, el que no tiene stock, el producto sin ficha en el origen, la linea
 * sin cantidad positiva, la linea sin producto, la linea sin lote y la
 * cancelacion sin motivo.
 *
 * Y LA F3-41 (el estado operativo de los saldos) SUMO UNO: la familia sin
 * ajuste en el estado operativo (la del stock, que es un LOTE y no un LIBRO, y
 * por eso no admite un delta) es un fallo de OPERADOR (la correccion la hace
 * el mantenedor, desde la consola), asi que es diagnostico y su frase viaja
 * en el `detail`.
 *
 * Y LA F3-49 (la devolucion de la mercaderia en camino al origen) SUMO TRES:
 * la devolucion sin motivo, la linea sin traza del lote del que salio (no hay
 * a que lote reponer el stock) y el lote de salida que ya no existe. Las tres
 * son de COPY: las ve alguien en la pantalla de la transferencia.
 *
 * Y LA F3-65-d3 (las monedas) SUMO SIETE: el codigo vacio, el que no es el de
 * una moneda (tres letras), el codigo repetido, el nombre vacio, el nombre
 * largo, los decimales que no caben en la escala del dinero y el simbolo
 * largo. Son de COPY: los ve quien administra la numeracion.
 *
 * Y LA F3-72 (la solicitud de alta) SUMO DIECISEIS: la solicitud sin
 * nombre, la que no cabe, el correo que no es un correo, el correo que no
 * cabe, el correo que ya esta en uso, la solicitud que no existe, la que ya
 * se decidio, la que caduco, la que se aprueba sin rol, la que se aprueba sin
 * ambito, el rechazo sin motivo y las tres decisiones repetidas (que se
 * cuentan una vez por sitio que las lanza). Son de COPY: los ve quien
 * administra las personas, en la pantalla de las personas.
 *
 * Y LA F3-73-a (el ACUSE) SUMO TRES: el acuse que no existe (al marcarlo
 * enviado, y al marcarlo fallido: se cuentan una vez por sitio que lo lanza)
 * y el acuse que no se pudo escribir. Los tres son de DIAGNOSTICO: la entrega
 * ocurre en segundo plano y su fallo no lo ve ninguna pantalla.
 *
 * Y LA F3-76 (LOS DOS ACUSES SON UNO) RESTO TRES: el acuse fiscal deja de
 * tener codigos propios, porque el acuse es UNO y el suyo es el general (los
 * `domain.delivery.*`). Los tres que la F3-73-a sumo los sigue lanzando el
 * acuse, pero los lanza el GENERAL: son tres, no seis. Y el recuento BAJA
 * porque el DOMINIO se hizo MAS PEQUEÑO, no porque una frase se escondiera.
 *
 * Y LA F3-78 (EL REPRODUCTOR DEL CORREO DE LA COTIZACION) SUMO UNA: el
 * documento de la cotizacion (`QuotationDocument`), que compone el modelo del
 * papel desde la fila y lanza `domain.quotation.inexistente` cuando la
 * cotizacion no existe. Es de COPY: lo ve quien pide el papel de una
 * cotizacion que no esta.
 *
 * Y LA F3-67-b (EL DOMINIO DEL PEDIDO) SUMO SEIS: las del servicio del pedido
 * (el que no existe, el que no tiene lineas, el que no tiene cliente, el
 * cliente que no es de la tienda, el producto que no se vende en ella y el que
 * no tiene serie). Todas son de COPY: las ve alguien en la pantalla del pedido.
 *
 * Y LA F3-67-c (LAS TRANSICIONES DEL PEDIDO) SUMO DOCE: las de confirmar (el
 * que ya esta confirmado y el que no se puede confirmar), las de cancelar (el
 * que se cancela sin motivo y el que no se puede cancelar) y las de facturar
 * (el que ya se cobro, el que esta cancelado y el que no se puede cobrar), mas
 * las cinco repeticiones del "no existe" (una por metodo que lo lanza). Todas
 * son de COPY: las ve alguien en la pantalla del pedido.
 *
 * Y LA F3-68-b (EL PRESTAMO) SUMO OCHO: las del ALTA (el que no tiene
 * cliente, el cliente que no es de la tienda, el principal que no es positivo,
 * el interes que no es un numero, el interes que es negativo, el importe que
 * no es un numero y el que no tiene cuotas) y una de DIAGNOSTICO (el importe
 * que llega como float). Siete son de COPY (las ve alguien en la pantalla del
 * prestamo) y una es de DIAGNOSTICO (solo la ve el operador en la consola).
 *
 * Y LA F3-68-d (EL DINERO DEL PRESTAMO SALE) SUMO CINCO: el prestamo que no
 * existe, el que ya esta activo (dos veces: la que lo dice antes de dar el
 * dinero y la que lo dice cuando otra caja lo dio primero), el que no se puede
 * activar y el plan de cuentas que no declara la cuenta que el prestamo
 * necesita. Todas son de COPY: las ve alguien en la pantalla del prestamo.
 *
 * Y LA F3-68-e (EL DINERO DEL PRESTAMO VUELVE) SUMO SIETE: las del COBRO (el
 * que ya esta pagado, el que esta cancelado, el que no se puede cobrar, el
 * importe que no es un numero, el pago que no es positivo, el pago que excede
 * lo que debe y el prestamo que no existe cuando se bloquea para escribir).
 * Todas son de COPY: las ve alguien en la pantalla del prestamo.
 *
 * Y LA F3-68-f (LA FICHA DEL PRESTAMO) SUMO TRES: las de la CANCELACION (la
 * que no tiene motivo y la que no se puede cancelar, dos veces: la que lo dice
 * antes y la que lo dice cuando otra persona lo cancelo primero). Todas son
 * de COPY: las ve alguien en la pantalla del prestamo.
 */
test('test_el_criterio_de_cada_clase_del_dominio_esta_escrito_en_su_docblock', function () {
    $inventario = DomainLiteralScanner::inventario();

    // 1. EL INVENTARIO: 310 frases, en los dos tipos (la F3-65-d1 sumo las
    //    tres de las alicuotas: la que no existe, la que no tiene fuente y la
    //    que no cabe; la F3-65-d2 sumo las siete del medio de pago; y la
    //    F3-65-d3 sumo las siete de la moneda: el codigo vacio, el que no
    //    es de tres letras, el repetido, el nombre vacio, el nombre largo, los
    //    decimales que no caben y el simbolo largo; y la F3-72 sumo las
    //    dieciseis de la solicitud de alta; y la F3-73-a sumo las tres del
    //    acuse; y la F3-76 RESTO las tres del acuse fiscal, porque el acuse es
    //    uno; y la F3-78 sumo la del documento de la cotizacion; y la F3-67-b
    //    sumo las SEIS del PEDIDO (el que no existe, el que no tiene lineas, el
    //    que no tiene cliente, el cliente que no es de la tienda, el producto
    //    que no se vende en ella y el que no tiene serie); y la F3-67-c sumo
    //    las DOCE de sus TRANSICIONES: el que ya esta confirmado, el que no se
    //    puede confirmar, el que esta cancelado, el que se cancela sin motivo,
    //    el que no se puede cancelar, el que ya se cobro y el que no se puede
    //    cobrar, mas las cinco repeticiones del "no existe"); y la F3-68-b
    //    sumo las OCHO del PRESTAMO (el que no tiene cliente, el cliente que no
    //    es de la tienda, el principal que no es positivo, el interes que no es
    //    un numero, el interes que es negativo, el importe que no es un numero
    //    y el que no tiene cuotas, mas el diagnostico del importe float); y la
    //    F3-68-d sumo las CINCO del DINERO QUE SALE (el que no existe, el que
    //    ya esta activo dos veces, el que no se puede activar y el plan de
    //    cuentas sin la cuenta); y la F3-68-e sumo las SIETE del DINERO QUE
    //    VUELVE (el que ya esta pagado, el que esta cancelado, el que no se
    //    puede cobrar, el importe que no es un numero, el pago que no es
    //    positivo, el pago que excede lo que debe y el que no existe al
    //    bloquear); y la F3-68-f sumo las TRES de la CANCELACION (la que no
    //    tiene motivo y la que no se puede cancelar dos veces); y la F3-79-c
    //    sumo las OCHO del SMS (la que no tiene numero, el numero que no es un
    //    telefono, el texto vacio, el transporte que no existe, el transporte
    //    apagado, el que no hay ningun transporte encendido, la plantilla que
    //    no existe, mas el diagnostico del mensaje que no existe); y la
    //    F3-79-f sumo UNO mas: el diagnostico del TRANSPORTE que no existe
    //    (el que se busca para sacar sus credenciales, que es distinto del
    //    que se busca para mandar); y la F3-79-h sumo la de la PLANTILLA SIN
    //    DATO (el marcador que no llego).
    expect($inventario['total'])->toBe(340)
        ->and($inventario['copy'])->toBe(293)
        ->and($inventario['diagnostico'])->toBe(47)
        ->and($inventario['copy'] + $inventario['diagnostico'])->toBe($inventario['total']);

    // 2. Y cada clase del inventario DECLARA su tipo: el docblock es donde
    //    se lee, y el escaner lo comprueba.
    expect($inventario['clases'])->toHaveCount(57)
        ->and(array_keys($inventario['clases']))->toContain(
            'app/Domain/Cutover/LegacyCatalogueImporter.php',
            'app/Domain/Delivery/DocumentDelivery.php',
            'app/Domain/Enrollment/EnrollmentRequests.php',
            'app/Domain/Fiscal/ContingencyService.php',
            'app/Domain/Fiscal/ReceiptDelivery.php',
            'app/Domain/GiftCard/GiftCardCampaignService.php',
            'app/Domain/GiftCard/GiftCardNumber.php',
            'app/Domain/GiftCard/GiftCardService.php',
            'app/Domain/Inventory/TransferNumber.php',
            'app/Domain/Inventory/TransferService.php',
            'app/Domain/Loan/LoanService.php',
            'app/Domain/Order/OrderService.php',
            'app/Domain/Purchasing/PurchaseService.php',
            'app/Domain/Quotation/QuotationDocument.php',
            'app/Domain/Quotation/QuotationService.php',
            'app/Domain/Quotation/QuotationTemplate.php',
            'app/Domain/Sms/SmsOutbox.php'
        );
});

/**
 * F3-29 - LAS 114 FRASES QUE QUEDABAN SON CODIGOS, Y LA DEUDA QUEDA VACIA.
 *
 * REGLA que fija: *la lista de PENDIENTES esta vacia*. La F3-28 la declaro
 * con su motivo (el techo del catalogo no admitia sus ~70 filas), y ese
 * motivo ya NO VALE: con la particion por area de la F3-25 el catalogo entero
 * NO viaja por pagina (lo que viaja es el `common.*` en la prop compartido y
 * el bote de UN area por recurso), y por eso el techo que hay que vigilar es
 * el de CADA area.
 *
 * Y POR QUE LA LISTA SE QUEDA (VACIA) Y NO SE BORRA: una clase nueva que
 * lance su frase tiene que aparecer aqui (con su motivo) o el escaner la
 * encuentra como un hallazgo. Con la lista vacia, el hallazgo es la REGLA y
 * no una excepcion.
 *
 * Y LAS 28 CLASES CONVERTIDAS declaran su criterio, y el escaner lo
 * COMPRUEBA: una declaracion que no coincide con lo que la clase hace (un
 * diagnostico en una clase de copy, o al reves) es un hallazgo.
 */
test('test_las_114_frases_del_dominio_son_codigos_y_la_deuda_de_pendientes_queda_vacia', function () {
    // 1. La DEUDA esta VACIA: no queda ninguna clase que lance su frase.
    expect(DomainLiteralScanner::pendientes())->toBe([]);

    // 2. Y las 28 clases que se convierte DECLARAN su criterio.
    $convertidas = [
        'app/Domain/Accounting/BankMovementService.php',
        'app/Domain/Accounting/CashDenominations.php',
        'app/Domain/Accounting/CashRegisterService.php',
        'app/Domain/Accounting/ChartOfAccounts.php',
        'app/Domain/Accounting/ExpenseService.php',
        'app/Domain/Accounting/IncomeService.php',
        'app/Domain/Accounting/LedgerWriter.php',
        'app/Domain/Accounting/OpeningBalanceApplier.php',
        'app/Domain/Accounting/OpeningBalanceCorrector.php',
        'app/Domain/Accounting/OpeningBalanceEntries.php',
        'app/Domain/Accounting/OpeningBalanceFacts.php',
        'app/Domain/Accounting/OpeningBalanceFamilies.php',
        'app/Domain/Accounting/OpeningBalanceRequirements.php',
        'app/Domain/Accounting/TreasuryAccounts.php',
        'app/Domain/Credit/CustomerBalanceService.php',
        'app/Domain/Credit/CustomerPaymentService.php',
        'app/Domain/Credit/InstallmentCollectionService.php',
        'app/Domain/Credit/InstallmentPlanService.php',
        'app/Domain/Credit/InstallmentService.php',
        'app/Domain/Inventory/LotFifoAllocator.php',
        'app/Domain/Inventory/LotReturner.php',
        'app/Domain/Inventory/OpeningLotService.php',
        'app/Domain/Inventory/TransferService.php',
        'app/Domain/Purchasing/PurchaseService.php',
        'app/Domain/Purchasing/SupplierService.php',
        'app/Domain/Reports/ReportPeriod.php',
        'app/Domain/Sales/SalePaymentStatus.php',
        'app/Domain/Sales/SaleReturnService.php',
    ];

    $inventario = DomainLiteralScanner::inventario();

    foreach ($convertidas as $ruta) {
        expect($inventario['clases'])->toHaveKey($ruta);
    }

    // 3. Y LAS CUATRO CLASES CON MEZCLA (una regla de negocio que ve la
    //    persona y un invariante que solo ve el operador) cuentan en las dos
    //    columnas: el criterio se aplica FRASE POR FRASE, no clase por clase.
    foreach ([
        'app/Domain/Accounting/CashRegisterService.php',
        'app/Domain/Credit/CustomerBalanceService.php',
        'app/Domain/Credit/CustomerPaymentService.php',
        'app/Domain/Credit/InstallmentService.php',
    ] as $ruta) {
        expect($inventario['clases'][$ruta]['copy'])->toBeGreaterThan(0)
            ->and($inventario['clases'][$ruta]['diagnostico'])->toBeGreaterThan(0);
    }

    // 4. Y EL ESCANER NO ES VACIO: una clase que lance su frase SIN
    //    declarar su criterio es un hallazgo (el guardian tiene dientes).
    $delFixture = array_values(array_filter(
        DomainLiteralScanner::hallazgos(base_path('tests/Fixtures')),
        static fn (array $hallazgo): bool => $hallazgo['tipo'] === 'frase-sin-criterio'
    ));

    expect($delFixture)->not->toBeEmpty('El escaner no ve la clase sin criterio: no escanea.');
});
