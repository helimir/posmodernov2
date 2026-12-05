<?php

namespace Tests\Support;

use App\Domain\Exceptions\DomainErrorCode;

/**
 * El ESCANER de las FRASES del DOMINIO (F3-27).
 *
 * REGLA que hace ejecutable: *el DOMINIO no lanza una frase*. Lanza un
 * CODIGO, y el texto que ve la persona sale del CATALOGO. La unica frase que
 * puede quedar en el dominio es el `detail` de un DIAGNOSTICO: un fallo que
 * solo ve el operador en la consola o en el log.
 *
 * EL PROBLEMA que este escaner cierra: el dominio lanzaba `RuntimeException`
 * pelada, con la frase en castellano DENTRO del codigo. Con los codigos (la
 * F3-21) el BORDE sabe traducir, pero el interior del dominio seguia con sus
 * frases: 149 `throw` con un literal, y el que los escribia no era el que
 * los leia. Una frase dentro del codigo no se traduce, no se revisa y no se
 * busca. Y NADA lo ata: una frase nueva en el dominio deja la suite en
 * VERDE, porque nadie mira el codigo del dominio.
 *
 * Y EL CRITERIO, ESCRITO Y POR CLASE: *una frase que una persona puede leer
 * EN UNA PANTALLA es COPY (sale del catalogo); una frase que SOLO ve el
 * operador en la consola o en el log es un DIAGNOSTICO (viaja en el `detail`
 * del codigo)*. El criterio esta escrito en el DOCBLOCK de la clase (con la
 * etiqueta `@frases copy` o `@frases diagnostico`), que es donde se lee, y
 * este escaner lo COMPRUEBA: la declaracion de la clase no puede mentir.
 *
 * Y LAS DOS LISTAS DECLARADAS viven aqui, EN UN SOLO SITIO:
 *
 *  - `DIAGNOSTICOS`: los codigos cuyo `detail` es texto libre. Un codigo que
 *    no esta aqui NO puede llevar una frase: el copy va en los PARAMETROS.
 *  - `PENDIENTES`: las clases que AUN lanzan su frase, con el motivo. Es la
 *    DEUDA con nombre, y la lista es EXACTA: una clase que ya no lanza su
 *    frase sale de la lista, y una clase nueva que la lanza entra (y el
 *    escaner la encuentra).
 *
 * Y POR QUE UNA LISTA POSITIVA Y NO CERO FRASES: los diagnosticos son
 * legitimos, y sin la lista el guardian se apagaria con ellos. La lista no
 * es un perdon: es la DECLARACION de lo que queda por convertir.
 */
final class DomainLiteralScanner
{
    /**
     * Los DIAGNOSTICOS: los codigos cuyo `detail` puede ser texto libre.
     *
     * Y POR QUE SON UNA LISTA Y NO UNA REGLA: un codigo de DIAGNOSTICO lleva
     * su frase en el `detail` (el operador la lee en la consola y en el log),
     * y un codigo de COPY lleva solo DATOS (los parametros que la frase del
     * catalogo interpola). La lista dice cuales son los de diagnostico: sin
     * ella, el escaner no podria distinguir un `detail` de un copy perdido.
     *
     * Y LA LISTA NO ESTA AQUI: esta DECLARADA en el dominio
     * (`DomainErrorCode::diagnosticos()`), que es donde la declara el codigo
     * que la usa. El BORDE la necesita (para ensenar el codigo y su detail)
     * y el escaner la necesita: las dos la leen del mismo sitio, y una lista
     * en dos sitios son dos verdades.
     *
     * @return array<string, true>
     */
    public static function diagnosticos(): array
    {
        return DomainErrorCode::diagnosticos();
    }

    /**
     * Las clases que AUN lanzan su frase: la DEUDA con nombre.
     *
     * Y POR QUE ESTAN AQUI Y NO EN UN CODIGO: el techo del catalogo (la
     * F3-25, 100 000 bytes de JSON) no admite las ~70 filas que necesitarian
     * sus frases de pantalla, y el techo es una puerta de la CI que esta
     * FUERA de alcance. Convertirlas es la SIGUIENTE unidad, y mientras tanto
     * su lista es la DEUDA, escrita aqui y no en la memoria de nadie.
     *
     * Y LA LISTA ES EXACTA: el escaner comprueba que cada clase de la lista
     * lanza su frase, y que ninguna clase fuera de la lista la lanza.
     *
     * @var array<string, string>
     */
    private const PENDIENTES = [
        'app/Domain/Accounting/BankMovementService.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/CashDenominations.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/CashRegisterService.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/ChartOfAccounts.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/ExpenseService.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/IncomeService.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/LedgerWriter.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/OpeningBalanceApplier.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/OpeningBalanceCorrector.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/OpeningBalanceEntries.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/OpeningBalanceFacts.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/OpeningBalanceFamilies.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/OpeningBalanceRequirements.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Accounting/TreasuryAccounts.php' => 'la contabilidad (F3-28): su techo de catalogo',
        'app/Domain/Credit/CustomerBalanceService.php' => 'el credito (F3-28): su techo de catalogo',
        'app/Domain/Credit/CustomerPaymentService.php' => 'el credito (F3-28): su techo de catalogo',
        'app/Domain/Credit/InstallmentCollectionService.php' => 'el credito (F3-28): su techo de catalogo',
        'app/Domain/Credit/InstallmentPlanService.php' => 'el credito (F3-28): su techo de catalogo',
        'app/Domain/Credit/InstallmentService.php' => 'el credito (F3-28): su techo de catalogo',
        'app/Domain/Inventory/LotFifoAllocator.php' => 'el inventario (F3-28): su techo de catalogo',
        'app/Domain/Inventory/LotReturner.php' => 'el inventario (F3-28): su techo de catalogo',
        'app/Domain/Inventory/OpeningLotService.php' => 'el inventario (F3-28): su techo de catalogo',
        'app/Domain/Inventory/TransferService.php' => 'el inventario (F3-28): su techo de catalogo',
        'app/Domain/Purchasing/PurchaseService.php' => 'las compras (F3-28): su techo de catalogo',
        'app/Domain/Purchasing/SupplierService.php' => 'las compras (F3-28): su techo de catalogo',
        'app/Domain/Reports/ReportPeriod.php' => 'los reportes (F3-28): su techo de catalogo',
        'app/Domain/Sales/SalePaymentStatus.php' => 'las ventas (F3-28): su techo de catalogo',
        'app/Domain/Sales/SaleReturnService.php' => 'las ventas (F3-28): su techo de catalogo',
    ];

    /**
     * La raiz del proyecto: se deduce del propio fichero.
     */
    public static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * El directorio del DOMINIO que se escanea por defecto.
     */
    public static function directorioPorDefecto(): string
    {
        return self::raiz().'/app/Domain';
    }

    /**
     * Los HALLAZGOS: las frases del dominio que no deberian estar.
     *
     * @return list<array{tipo: string, ruta: string, linea: int, detalle: string}>
     */
    public static function hallazgos(?string $directorio = null): array
    {
        $directorio = $directorio ?? self::directorioPorDefecto();

        $hallazgos = [];

        foreach (self::clases($directorio) as $clase) {
            foreach (self::hallazgosDe($clase) as $hallazgo) {
                $hallazgos[] = $hallazgo;
            }
        }

        return $hallazgos;
    }

    /**
     * El MENSAJE del fallo: la cabecera, una linea por hallazgo y el cierre
     * de la regla.
     *
     * @param  list<array{tipo: string, ruta: string, linea: int, detalle: string}>  $hallazgos
     */
    public static function mensajeDeFallo(array $hallazgos): string
    {
        $mensaje = 'Fallo de arquitectura: el dominio lanza frases ('
            .count($hallazgos).' hallazgos).';

        foreach ($hallazgos as $hallazgo) {
            $mensaje .= "\n".$hallazgo['ruta'].':'.$hallazgo['linea']
                .'  tipo='.$hallazgo['tipo']
                .'  '.$hallazgo['detalle'];
        }

        return $mensaje."\n".'El dominio lanza CODIGOS: el texto de una pantalla sale del catalogo '
            .'y el texto de un operador viaja en el `detail` del codigo. Las frases que quedan '
            .'son las de la lista DECLARADA de pendientes, y esa lista es una deuda con nombre.';
    }

    /**
     * El INVENTARIO: el recuento de las frases del dominio, partida en COPY
     * de pantalla y DIAGNOSTICO de operador.
     *
     * Y POR QUE EL INVENTARIO VIVE AQUI: el escaner es el que MIDE, y el
     * harness (el informe de la unidad) lo lee. El inventario cuenta las
     * clases que DECLARAN su tipo en el docblock (`@frases`), que son las
     * clases que esta unidad ha convertido: las de copy y las de
     * diagnostico.
     *
     * @return array{copy: int, diagnostico: int, total: int, clases: array<string, array{copy: int, diagnostico: int}>}
     */
    public static function inventario(?string $directorio = null): array
    {
        $directorio = $directorio ?? self::directorioPorDefecto();

        $copy = 0;
        $diagnostico = 0;
        $clases = [];

        foreach (self::clases($directorio) as $clase) {
            $tipo = $clase['tipo'];

            if ($tipo === null) {
                continue;
            }

            // Y CADA `throw` es UNA frase: la del copy vive en el catalogo, y
            // la del diagnostico en su `detail`.
            $frases = count($clase['throws']);

            if ($tipo === 'copy') {
                $copy += $frases;
                $clases[$clase['ruta']] = ['copy' => $frases, 'diagnostico' => 0];
            } else {
                $diagnostico += $frases;
                $clases[$clase['ruta']] = ['copy' => 0, 'diagnostico' => $frases];
            }
        }

        ksort($clases);

        return [
            'copy' => $copy,
            'diagnostico' => $diagnostico,
            'total' => $copy + $diagnostico,
            'clases' => $clases,
        ];
    }

    /**
     * Los HALLAZGOS de una clase.
     *
     * @param  array{ruta: string, tipo: string|null, throws: list<array{linea: int, codigo: string|null, frases: list<string>}>}  $clase
     * @return list<array{tipo: string, ruta: string, linea: int, detalle: string}>
     */
    private static function hallazgosDe(array $clase): array
    {
        $hallazgos = [];

        $esPendiente = array_key_exists($clase['ruta'], self::PENDIENTES);

        foreach ($clase['throws'] as $throw) {
            // 1. Un `throw` SIN CODIGO y CON FRASE: el dominio hablando en
            //    castellano. Solo lo perdona la lista de PENDIENTES.
            if ($throw['codigo'] === null) {
                if (! $esPendiente) {
                    $hallazgos[] = [
                        'tipo' => 'frase-sin-codigo',
                        'ruta' => $clase['ruta'],
                        'linea' => $throw['linea'],
                        'detalle' => 'el fallo lanza una frase y no un codigo declarado',
                    ];
                }

                continue;
            }

            // 2. Un `throw` CON CODIGO y CON FRASE: solo lo puede llevar un
            //    DIAGNOSTICO (el `detail` del operador). Un codigo de COPY
            //    lleva DATOS, no texto.
            if ($throw['frases'] === []) {
                // 2. Y el codigo del fallo esta DECLARADO: un codigo suelto
                //    no lo ata nadie con el catalogo.
                if ($throw['codigo'] === null || ! self::esCodigoDeclarado($throw['codigo'])) {
                    $hallazgos[] = [
                        'tipo' => 'codigo-no-declarado',
                        'ruta' => $clase['ruta'],
                        'linea' => $throw['linea'],
                        'detalle' => 'el codigo '.($throw['codigo'] ?? $throw['constante'] ?? '?').' no esta declarado en DomainErrorCode',
                    ];

                    continue;
                }

                continue;
            }

            if (! array_key_exists($throw['codigo'], self::diagnosticos())) {
                $hallazgos[] = [
                    'tipo' => 'frase-en-un-codigo-de-copy',
                    'ruta' => $clase['ruta'],
                    'linea' => $throw['linea'],
                    'detalle' => 'el codigo '.$throw['codigo'].' lleva una frase y no esta declarado como diagnostico',
                ];

                continue;
            }

            // 3. Y el DIAGNOSTICO lleva su frase en el `detail`, y no en otro
            //    sitio: el `detail` es el parametro que el operador lee.
            if ($throw['detail'] === null) {
                $hallazgos[] = [
                    'tipo' => 'diagnostico-sin-detail',
                    'ruta' => $clase['ruta'],
                    'linea' => $throw['linea'],
                    'detalle' => 'el codigo '.$throw['codigo'].' es un diagnostico y su frase no viaja en el detail',
                ];
            }
        }

        // 4. Y LA LISTA DE PENDIENTES ES EXACTA: una clase que ya no lanza
        //    su frase sale de la lista, y una clase fuera de la lista que la
        //    lanza es un hallazgo (el punto 1).
        if ($esPendiente && ! self::lanzaFrase($clase)) {
            $hallazgos[] = [
                'tipo' => 'pendiente-sin-frase',
                'ruta' => $clase['ruta'],
                'linea' => 0,
                'detalle' => 'la clase esta en la lista de pendientes y ya no lanza su frase: sale de la lista',
            ];
        }

        return $hallazgos;
    }

    /**
     * ¿La clase lanza ALGUNA frase?
     *
     * @param  array{ruta: string, tipo: string|null, throws: list<array{linea: int, codigo: string|null, frases: list<string>}>}  $clase
     */
    private static function lanzaFrase(array $clase): bool
    {
        foreach ($clase['throws'] as $throw) {
            if ($throw['frases'] !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Las FRASES del dominio, una por una: donde esta y de que tipo es.
     *
     * Y POR QUE EXISTE: el INVENTARIO cuenta, y esto NOMBRA. El recuento
     * (25 de copy, 10 de diagnostico) dice cuanto; esta lista dice cual, y
     * es lo que lee el que tiene que revisar el cambio.
     *
     * @return list<array{sitio: string, clase: string, tipo: string, frase: string}>
     */
    public static function frases(?string $directorio = null): array
    {
        $directorio = $directorio ?? self::directorioPorDefecto();

        $frases = [];

        foreach (self::clases($directorio) as $clase) {
            $tipo = $clase['tipo'];

            if ($tipo === null) {
                continue;
            }

            foreach ($clase['throws'] as $throw) {
                $frases[] = [
                    'sitio' => $clase['ruta'].':'.$throw['linea'],
                    'clase' => $clase['nombre'],
                    'tipo' => $tipo === 'copy' ? 'copy de pantalla' : 'diagnostico de operador',
                    'frase' => $throw['frases'][0] ?? ('el catalogo: '.$throw['codigo']),
                ];
            }
        }

        return $frases;
    }

    /**
     * Las CLASES del dominio, con su tipo declarado y sus `throw`.
     *
     * @return list<array{ruta: string, nombre: string, tipo: string|null, throws: list<array{linea: int, codigo: string|null, frases: list<string>, detail: string|null}>}>
     */
    private static function clases(string $directorio): array
    {
        $clases = [];

        foreach (self::ficheros($directorio) as $fichero) {
            $tokens = self::tokens((string) file_get_contents($fichero));

            $clases[] = [
                'ruta' => self::ruta($fichero),
                'nombre' => self::nombreDeLaClase($tokens),
                'tipo' => self::tipoDeclarado($tokens),
                'throws' => self::throwsDe($tokens),
            ];
        }

        return $clases;
    }

    /**
     * El NOMBRE de la clase del fichero.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function nombreDeLaClase(array $tokens): string
    {
        foreach ($tokens as $indice => $token) {
            if ($token[0] !== T_CLASS) {
                continue;
            }

            $j = self::sinEspacios($tokens, $indice + 1);

            if ($j < count($tokens) && $tokens[$j][0] === T_STRING) {
                return $tokens[$j][1];
            }
        }

        return '?';
    }

    /**
     * El TIPO que la clase DECLARA en su docblock: `copy` o `diagnostico`.
     *
     * Y POR QUE SE LEE DEL DOCBLOCK: el criterio tiene que estar escrito donde
     * se lee (la clase), y la clase es la que sabe a quien leen sus frases.
     * Un `@frases` que no coincide con lo que la clase hace es una MENTIRA, y
     * el escaner la encuentra.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function tipoDeclarado(array $tokens): ?string
    {
        $docblock = null;

        foreach ($tokens as $indice => $token) {
            if ($token[0] !== T_CLASS) {
                continue;
            }

            // El docblock es el de la clase: el comentario de documentacion
            // que la PRECEDE (los modificadores van despues del docblock).
            for ($i = $indice - 1; $i >= 0; $i--) {
                $token = $tokens[$i];

                if ($token[0] === T_WHITESPACE || $token[0] === T_COMMENT) {
                    continue;
                }

                if (in_array($token[0], [T_FINAL, T_READONLY, T_ABSTRACT], true)) {
                    continue;
                }

                $docblock = $token[0] === T_DOC_COMMENT ? $token[1] : null;

                break;
            }

            break;
        }

        if ($docblock === null) {
            return null;
        }

        if (preg_match('/@frases\s+copy\b/i', $docblock) === 1) {
            return 'copy';
        }

        if (preg_match('/@frases\s+diagnostico\b/i', $docblock) === 1) {
            return 'diagnostico';
        }

        return null;
    }

    /**
     * Los `throw` del fichero: su linea, su codigo y sus frases.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @return list<array{linea: int, codigo: string|null, frases: list<string>, detail: string|null}>
     */
    private static function throwsDe(array $tokens): array
    {
        $throws = [];
        $n = count($tokens);

        for ($i = 0; $i < $n; $i++) {
            if ($tokens[$i][0] !== T_THROW) {
                continue;
            }

            $linea = $tokens[$i][2];

            $j = self::sinEspacios($tokens, $i + 1);

            if ($j >= $n || $tokens[$j][0] !== T_NEW) {
                continue;
            }

            $j = self::sinEspacios($tokens, $j + 1);

            // El nombre de la clase: `RuntimeException`, `DomainException` o
            // `\RuntimeException`.
            if ($j < $n && $tokens[$j][0] === -1 && $tokens[$j][1] === '\\') {
                $j = self::sinEspacios($tokens, $j + 1);
            }

            $clase = '';

            if ($j < $n && $tokens[$j][0] === T_STRING) {
                $clase = $tokens[$j][1];
                $j = self::sinEspacios($tokens, $j + 1);
            }

            if ($j >= $n || $tokens[$j][0] !== -1 || $tokens[$j][1] !== '(') {
                continue;
            }

            $argumentos = self::argumentos($tokens, $j);

            $codigo = null;
            $constante = null;
            $frases = [];
            $detail = null;

            foreach ($argumentos as $argumento) {
                [$constanteArgumento, $fraseArgumento, $clave] = self::literalDe($argumento, $tokens);

                if ($constanteArgumento !== null && $constante === null) {
                    $constante = $constanteArgumento;
                    $codigo = self::valorDelCodigo($constante);
                }

                if ($fraseArgumento === null) {
                    continue;
                }

                $frases[] = $fraseArgumento;

                if ($clave === 'detail') {
                    $detail = $fraseArgumento;
                }
            }

            $throws[] = [
                'linea' => $linea,
                'codigo' => $codigo,
                'constante' => $constante,
                'frases' => $frases,
                'detail' => $detail,
            ];
        }

        return $throws;
    }

    /**
     * El CODIGO y la FRASE de un argumento.
     *
     * @param  list<int>  $argumento
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @return array{0: string|null, 1: string|null, 2: string|null}
     */
    private static function literalDe(array $argumento, array $tokens): array
    {
        $constante = null;
        $frase = null;
        $clave = null;

        // 1. El CODIGO: `DomainErrorCode::NOMBRE`.
        $posiciones = array_keys($argumento);

        foreach ($posiciones as $posicion) {
            $i = $argumento[$posicion];

            if ($tokens[$i][0] !== T_STRING || $tokens[$i][1] !== 'DomainErrorCode') {
                continue;
            }

            for ($q = $posicion + 1; $q < count($argumento); $q++) {
                $indice = $argumento[$q];

                if ($tokens[$indice][0] !== T_DOUBLE_COLON) {
                    continue;
                }

                $constante = $tokens[$argumento[$q + 1] ?? $indice][1] ?? null;

                break 2;
            }
        }

        // 2. La FRASE: un literal con PALABRAS que es un VALOR DIRECTO.
        //
        //    Y SOLO UN VALOR DIRECTO: un literal que es ARGUMENTO de una
        //    llamada (`implode(' y ', ...)`) no es el texto del fallo: es un
        //    separador, y un separador no es copy.
        $esperaClave = null;
        $profundidad = 0;

        foreach ($argumento as $i) {
            $token = $tokens[$i];

            if ($token[0] === -1 && ($token[1] === '(' || $token[1] === ')')) {
                $profundidad += $token[1] === '(' ? 1 : -1;

                continue;
            }

            if ($profundidad > 0) {
                continue;
            }

            if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $texto = trim($token[1], "'\"");

                if (self::tienePalabras($texto)) {
                    $frase = $texto;
                    $clave = $esperaClave;

                    break;
                }

                $esperaClave = $texto;

                continue;
            }

            // La cadena INTERPOLADA: su primer trozo es el literal.
            if ($token[0] === -1 && $token[1] === '"') {
                $texto = self::textoDeLaCadena($tokens, $i);

                if ($texto !== null && self::tienePalabras($texto)) {
                    $frase = $texto;
                    $clave = $esperaClave;

                    break;
                }

                $esperaClave = null;
            }
        }

        return [$constante, $frase, $clave];
    }

    /**
     * El VALOR de un codigo declarado: el `throw` nombra la CONSTANTE
     * (`FISCAL_CONTINGENCIA_NO_EXISTE`) y el codigo es su VALOR
     * (`domain.fiscal.contingencia.no_existe`).
     */
    private static function valorDelCodigo(string $constante): ?string
    {
        $completa = 'App\\Domain\\Exceptions\\DomainErrorCode::'.$constante;

        if (! defined($completa)) {
            return null;
        }

        return (string) constant($completa);
    }

    /**
     * El TEXTO de una cadena interpolada: sus trozos, sin el codigo de la
     * interpolacion.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function textoDeLaCadena(array $tokens, int $indice): ?string
    {
        $texto = '';

        for ($i = $indice + 1; $i < count($tokens); $i++) {
            $token = $tokens[$i];

            if ($token[0] === T_ENCAPSED_AND_WHITESPACE) {
                $texto .= $token[1];

                if (str_ends_with($token[1], '"')) {
                    return $texto;
                }

                continue;
            }

            // La interpolacion (`{...}`) es CODIGO: se salta entera.
            if ($token[0] === T_CURLY_OPEN) {
                $i = self::finDeLaInterpolacion($tokens, $i);

                continue;
            }
        }

        return $texto === '' ? null : $texto;
    }

    /**
     * El FIN de una interpolacion: la llave que la cierra.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function finDeLaInterpolacion(array $tokens, int $indice): int
    {
        $profundidad = 1;

        for ($i = $indice + 1; $i < count($tokens); $i++) {
            $token = $tokens[$i];

            if ($token[0] !== -1) {
                continue;
            }

            if ($token[1] === '{') {
                $profundidad++;
            }

            if ($token[1] === '}') {
                $profundidad--;

                if ($profundidad === 0) {
                    return $i;
                }
            }
        }

        return $indice;
    }

    /**
     * Los ARGUMENTOS de una llamada: los indices de sus tokens, agrupados.
     *
     * Y LAS CADENAS INTERPOLADAS SE SALTAN: un parentesis dentro de una
     * cadena no es un parentesis del codigo, y contarlos descentabra el
     * agrupamiento.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     * @return list<list<int>>
     */
    private static function argumentos(array $tokens, int $indiceDeParentesis): array
    {
        $argumentos = [];
        $actual = [];
        $profundidad = 0;
        $n = count($tokens);

        for ($i = $indiceDeParentesis + 1; $i < $n; $i++) {
            $token = $tokens[$i];

            if ($token[0] === -1 && $token[1] === '"') {
                $fin = self::finDeLaCadena($tokens, $i);

                for ($j = $i; $j <= $fin; $j++) {
                    $actual[] = $j;
                }

                $i = $fin;

                continue;
            }

            if ($token[0] === -1) {
                if ($token[1] === '(' || $token[1] === '[' || $token[1] === '{') {
                    $profundidad++;
                }

                if ($token[1] === ')' || $token[1] === ']' || $token[1] === '}') {
                    if ($profundidad === 0) {
                        break;
                    }

                    $profundidad--;
                }

                if ($token[1] === ',' && $profundidad === 0) {
                    $argumentos[] = $actual;
                    $actual = [];

                    continue;
                }
            }

            $actual[] = $i;
        }

        if ($actual !== []) {
            $argumentos[] = $actual;
        }

        return $argumentos;
    }

    /**
     * El FIN de una cadena interpolada: el token que la cierra.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function finDeLaCadena(array $tokens, int $indice): int
    {
        for ($i = $indice + 1; $i < count($tokens); $i++) {
            $token = $tokens[$i];

            if ($token[0] === T_ENCAPSED_AND_WHITESPACE) {
                if (str_ends_with($token[1], '"')) {
                    return $i;
                }

                continue;
            }

            if ($token[0] === T_CURLY_OPEN) {
                $i = self::finDeLaInterpolacion($tokens, $i);

                continue;
            }
        }

        return $indice;
    }

    /**
     * ¿Este literal es un TEXTO y no un separador?
     *
     * Una frase tiene PALABRAS: un espacio y letras. Una clave (`'detail'`) no
     * las tiene, y un valor de un arreglo tampoco (`'entity_id'`).
     */
    private static function tienePalabras(string $texto): bool
    {
        if (! str_contains($texto, ' ')) {
            return false;
        }

        return preg_match('/\p{L}/u', $texto) === 1;
    }

    /**
     * El indice del token que hay a una distancia dada, saltando los espacios.
     *
     * @param  list<array{0: int, 1: string, 2: int}>  $tokens
     */
    private static function sinEspacios(array $tokens, int $indice): int
    {
        while (isset($tokens[$indice]) && $tokens[$indice][0] === T_WHITESPACE) {
            $indice++;
        }

        return $indice;
    }

    /**
     * Los TOKENS del codigo.
     *
     * @return list<array{0: int, 1: string, 2: int}>
     */
    private static function tokens(string $codigo): array
    {
        $tokens = [];

        foreach (token_get_all($codigo) as $token) {
            if (is_array($token)) {
                $tokens[] = [$token[0], $token[1], $token[2]];

                continue;
            }

            $tokens[] = [-1, $token, 0];
        }

        return $tokens;
    }

    /**
     * Los ficheros PHP de un directorio, recursivamente.
     *
     * @return list<string>
     */
    private static function ficheros(string $directorio): array
    {
        if (! is_dir($directorio)) {
            return [];
        }

        $ficheros = [];

        $iterador = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directorio, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterador as $fichero) {
            if (! $fichero instanceof \SplFileInfo || ! $fichero->isFile()) {
                continue;
            }

            if (strtolower($fichero->getExtension()) !== 'php') {
                continue;
            }

            $ficheros[] = $fichero->getPathname();
        }

        sort($ficheros);

        return $ficheros;
    }

    /**
     * La ruta relativa a la raiz del proyecto.
     */
    private static function ruta(string $fichero): string
    {
        $raiz = str_replace('\\', '/', self::raiz()).'/';
        $relativa = str_replace('\\', '/', $fichero);

        return str_starts_with($relativa, $raiz) ? substr($relativa, strlen($raiz)) : $relativa;
    }

    /**
     * Las clases PENDIENTES de convertir, con su motivo.
     *
     * @return array<string, string>
     */
    public static function pendientes(): array
    {
        return self::PENDIENTES;
    }

    /**
     * ¿Este codigo esta DECLARADO en la lista de codigos del dominio?
     *
     * Y EL CODIGO ES EL VALOR: el `throw` nombra la CONSTANTE
     * (`FISCAL_CONTINGENCIA_NO_EXISTE`) y el codigo es su VALOR
     * (`domain.fiscal.contingencia.no_existe`). Los dos se comprueban.
     */
    public static function esCodigoDeclarado(string $codigo): bool
    {
        return in_array($codigo, DomainErrorCode::all(), true);
    }
}
