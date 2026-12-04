<?php

namespace Tests\Support;

/**
 * El ESCANER del COPY A PELO del NAVEGADOR (F3-13c).
 *
 * REGLA que hace ejecutable: *el copy de la interfaz no vive en el codigo*.
 * El texto que ve la persona delante de la pantalla sale del CATALOGO (la
 * tabla `language_translations`), que el servidor resuelve y manda en la prop
 * compartida `i18n`. Un literal escrito en una pantalla es un texto que nadie
 * traduce, nadie revisa y nadie sabe que existe.
 *
 * Y POR QUE HACE FALTA UN ESCANER Y NO UNA LISTA: cuando el copy pasa de
 * codigo a dato, NADA lo ata. El escaner de CLAVES (F3-13a) ata las dos
 * direcciones de las claves; el de MENSAJES DEL BORDE (F3-13b) ata los
 * mensajes que el servidor escribe al usuario. Este ata la DIRECCION que
 * ninguno de los dos cubre: el TEXTO que la pantalla escribe en el codigo.
 *
 * Y QUE ESCANEA, en `resources/js/**` (las paginas y los componentes). Y EL
 * NAVEGADOR TIENE CUATRO FORMAS DE ESCRIBIR COPY, y solo cuatro:
 *
 *  - `texto-jsx-a-pelo`: un NODO DE TEXTO del JSX (`>Cart<`).
 *  - `atributo-a-pelo`: un literal en un ATRIBUTO de copy (`placeholder="..."`).
 *  - `set-error-a-pelo`: un literal pasado a una funcion `set...Error` (la
 *    familia del repositorio: `setChargeError`, `setFiscalError`,
 *    `setVoidError`, `setRequestError`, `setRejectError`, `setBudgetError`,
 *    `setCancelError`, `setSearchError`...).
 *  - `copy-de-objeto-a-pelo`: un literal en una PROP DE COPY de un objeto de
 *    JavaScript (`{ label: 'Cuentas por cobrar' }`): los titulos del menu y
 *    las etiquetas de una configuracion viven ahi, no en un atributo.
 *
 * Y LA LISTA DE PROPS DE COPY ES POSITIVA, no negativa: lo que el
 * escaner EXAMINA es lo que lleva copy en este repositorio, y lo demas
 * (`className`, `href`, `type`, `id`, `value`, `key`, `data-*`, `role`,
 * `method`, `action`, `autoComplete`...) NO se examina. Por eso los atributos
 * TECNICOS y los del SVG no pueden dar falsos positivos: no hay ningun
 * filtro que los deje pasar, sencillamente no se miran.
 *
 * Y LA REGLA QUE HACE PRECISO AL ESCANER DE LAS EXPRESIONES: *en una prop de
 * copy, un LITERAL es un hallazgo*. El valor tiene que venir del catalogo
 * (`t('...')`) o de una VARIABLE: una variable no se puede juzgar, y por eso
 * no es un hallazgo.
 *
 * Y EL ESCANER NO ES VACIO: lleva un fixture con una forma de cada tipo, y
 * la prueba comprueba que las ve todas.
 *
 * Y LO QUE EL ESCANER NO VE, con nombre (D9, F3-25): un CONDICIONAL de
 * JavaScript (`cond ? 'Cuentas por cobrar' : 'Ventas'`). Distinguir un
 * literal de copy de un token tecnico dentro de un condicional es ADIVINAR
 * (`'GET'` y `'POST'`, `'active'` y `'inactive'`, `'asc'` y `'desc'` son
 * tokens, no copy), y adivinar en un escaner es peor que no mirar: un falso
 * positivo en la CI es ruido, y el ruido apaga al guardian. EL LIMITE ESTA
 * ESCRITO, y la prueba lo fija.
 */
final class InterfaceCopyScanner
{
    /**
     * Los ATRIBUTOS que llevan COPY en este repositorio.
     *
     * La lista es POSITIVA: son los atributos que EXAMINA el escaner. Los
     * atributos TECNICOS (`className`, `href`, `type`, `id`, `value`, `key`,
     * `data-*`, `role`, `method`, `action`, `autoComplete`...) y los del SVG
     * no estan aqui, y por eso no pueden dar falsos positivos: no se miran.
     *
     * De donde sale cada uno:
     *
     *  - `title`: `Heading`, `HeadingSmall`, `ReportShell`, `NavItem`,
     *    `BreadcrumbItem`.
     *  - `description`: `Heading`, `HeadingSmall`.
     *  - `label`: `ReportColumn` (la cabecera de una columna del reporte).
     *  - `placeholder`: los campos de texto y los selectores.
     *  - `tooltip`: el boton de la barra lateral.
     *  - `empty`: lo que dice la tabla cuando no hay nada que ensenar.
     *  - `alt`: el texto alternativo de una imagen.
     *  - `aria-label`: el nombre accesible de un boton.
     *  - `aria-placeholder`, `aria-description`: los nombres accesibles
     *    largos.
     *  - `heading`, `confirm`, `caption`, `subtitle`, `message`: la
     *    CONVENCION del repositorio para el resto del copy.
     *
     * @var list<string>
     */
    public const ATRIBUTOS_DE_COPY = [
        'title',
        'label',
        'description',
        'placeholder',
        'heading',
        'tooltip',
        'alt',
        'aria-label',
        'aria-placeholder',
        'aria-description',
        'empty',
        'confirm',
        'caption',
        'subtitle',
        'message',
    ];

    /**
     * Las PROPS de un objeto de CONFIGURACION que llevan copy.
     *
     * Son las MISMAS que las de los atributos del JSX, y la lista es
     * POSITIVA: son las props que EXAMINA el escaner. Las tecnicas (`type`,
     * `method`, `value`, `url`, `icon`...) no estan aqui, y por eso no
     * pueden dar falsos positivos: no se miran.
     *
     * De donde sale cada una:
     *
     *  - `title`, `label`, `description`: los titulos del menu (la `title` de
     *    un `NavItem`), las cabeceras de las columnas de un reporte (la
     *    `label`) y las fichas (la `description`).
     *  - `placeholder`, `heading`, `tooltip`, `message`, `empty`, `caption`,
     *    `subtitle`: la CONVENCION del repositorio para el resto del copy.
     *
     * @var list<string>
     */
    public const PROPIEDADES_DE_COPY_EN_OBJETOS = [
        'label',
        'title',
        'description',
        'placeholder',
        'heading',
        'tooltip',
        'message',
        'empty',
        'caption',
        'subtitle',
    ];

    /**
     * Los TIPOS de hallazgo: uno por forma de escribir copy.
     *
     * @var list<string>
     */
    public const TIPOS = [
        'texto-jsx-a-pelo',
        'atributo-a-pelo',
        'set-error-a-pelo',
        'copy-de-objeto-a-pelo',
    ];

    /**
     * La raiz del proyecto: se deduce del propio fichero.
     */
    public static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * El directorio del NAVEGADOR que se escanea por defecto.
     */
    public static function directorioPorDefecto(): string
    {
        return self::raiz().'/resources/js';
    }

    /**
     * Los HALLAZGOS: el copy de la interfaz que sigue en el codigo.
     *
     * @return list<array{tipo: string, ruta: string, linea: int, texto: string}>
     */
    public static function hallazgos(?string $directorio = null): array
    {
        $directorio = $directorio ?? self::directorioPorDefecto();

        $hallazgos = [];

        foreach (self::ficheros($directorio) as $fichero) {
            foreach (self::hallazgosDe((string) file_get_contents($fichero), self::ruta($fichero)) as $hallazgo) {
                $hallazgos[] = $hallazgo;
            }
        }

        return $hallazgos;
    }

    /**
     * El MENSAJE del fallo: la cabecera, una linea por hallazgo y el cierre
     * de la regla.
     *
     * @param  list<array{tipo: string, ruta: string, linea: int, texto: string}>  $hallazgos
     */
    public static function mensajeDeFallo(array $hallazgos): string
    {
        $mensaje = 'Fallo de arquitectura: el copy de la interfaz sigue en el codigo ('
            .count($hallazgos).' hallazgos).';

        foreach ($hallazgos as $hallazgo) {
            $mensaje .= "\n".$hallazgo['ruta'].':'.$hallazgo['linea']
                .'  tipo='.$hallazgo['tipo']
                .'  texto='.$hallazgo['texto'];
        }

        return $mensaje."\n".'El copy es DATO: el texto que ve la persona sale del catalogo '
            .'(`t(\'...\')`), y nunca de un literal del codigo.';
    }

    /**
     * Los HALLAZGOS de un fichero.
     *
     * @return list<array{tipo: string, ruta: string, linea: int, texto: string}>
     */
    private static function hallazgosDe(string $codigo, string $ruta): array
    {
        [$sinComentarios, $sinNada, $rangosDeCadenas] = self::enmascara($codigo);

        $hallazgos = [];

        // 1. El NODO DE TEXTO del JSX. Solo hay JSX en los ficheros JSX, y
        //    el texto se busca con el codigo SIN CADENAS: un `>` dentro de
        //    una cadena no es el fin de una etiqueta.
        if (str_ends_with($ruta, '.tsx') || str_ends_with($ruta, '.jsx')) {
            foreach (self::textosJsx($sinNada) as $texto) {
                $hallazgos[] = [
                    'tipo' => 'texto-jsx-a-pelo',
                    'ruta' => $ruta,
                    'linea' => self::lineaDe($codigo, $texto['inicio']),
                    'texto' => $texto['texto'],
                    'inicio' => $texto['inicio'],
                ];
            }
        }

        // 2. El literal de un ATRIBUTO de copy.
        foreach (self::coincidencias($sinComentarios, self::patronDeAtributo()) as $coincidencia) {
            $hallazgos[] = [
                'tipo' => 'atributo-a-pelo',
                'ruta' => $ruta,
                'linea' => self::lineaDe($codigo, $coincidencia['inicio']),
                'texto' => $coincidencia['valor'],
                'inicio' => $coincidencia['inicio'],
            ];
        }

        // 3. El literal que se pasa a una funcion `set...Error`.
        foreach (self::literalesDeSetError($sinComentarios) as $coincidencia) {
            $hallazgos[] = [
                'tipo' => 'set-error-a-pelo',
                'ruta' => $ruta,
                'linea' => self::lineaDe($codigo, $coincidencia['inicio']),
                'texto' => $coincidencia['valor'],
                'inicio' => $coincidencia['inicio'],
            ];
        }

        // 4. El literal de la PROP DE COPY de un objeto de JavaScript.
        foreach (self::coincidencias($sinComentarios, self::patronDeCopyEnObjeto()) as $coincidencia) {
            $hallazgos[] = [
                'tipo' => 'copy-de-objeto-a-pelo',
                'ruta' => $ruta,
                'linea' => self::lineaDe($codigo, $coincidencia['inicio']),
                'texto' => $coincidencia['valor'],
                'inicio' => $coincidencia['inicio'],
            ];
        }

        // Un hallazgo que cae dentro de una CADENA no es copy: es codigo que
        // habla de codigo. El patron de los atributos lo puede encontrar
        // dentro de un texto, y ahi no dice nada.
        $hallazgos = array_values(array_filter(
            $hallazgos,
            static fn (array $hallazgo): bool => ! self::estaEnCadena($rangosDeCadenas, $hallazgo['inicio'])
        ));

        usort($hallazgos, static fn (array $a, array $b): int => [$a['ruta'], $a['linea']] <=> [$b['ruta'], $b['linea']]);

        return array_map(
            static fn (array $hallazgo): array => [
                'tipo' => $hallazgo['tipo'],
                'ruta' => $hallazgo['ruta'],
                'linea' => $hallazgo['linea'],
                'texto' => $hallazgo['texto'],
            ],
            $hallazgos
        );
    }

    /**
     * El PATRON de un literal en un ATRIBUTO de copy.
     *
     * El atributo tiene que ir precedido de un espacio (o de `<`, o de `{`),
     * para que `data-title` no cuente como `title`. Y el valor tiene que ser
     * un LITERAL: `placeholder={t('...')}` no es copy a pelo.
     */
    private static function patronDeAtributo(): string
    {
        $atributos = implode('|', array_map(
            static fn (string $atributo): string => preg_quote($atributo, '/'),
            self::ATRIBUTOS_DE_COPY
        ));

        return '/(?<=[\s<{])('.$atributos.')\s*=\s*([\'"])([^\'"\\\\]*)\2/';
    }

    /**
     * El PATRON de una llamada a una funcion `set...Error`.
     */
    private static function patronDeSetError(): string
    {
        return '/(?<![\w$])set[A-Za-z0-9]*Error\s*\(/';
    }

    /**
     * Los LITERALES que se pasan a una funcion `set...Error`.
     *
     * El literal no tiene que ser el ARGUMENTO DIRECTO: un `setError(cond
     * ? fallo.message : 'No se pudo guardar.')` tambien escribe un mensaje
     * en el codigo, y por eso tambien se ve.
     *
     * @return list<array{valor: string, inicio: int}>
     */
    private static function literalesDeSetError(string $codigo): array
    {
        $literales = [];

        if (preg_match_all(self::patronDeSetError(), $codigo, $encontradas, PREG_OFFSET_CAPTURE) === 0) {
            return $literales;
        }

        foreach ($encontradas[0] as $encontrada) {
            $abre = strpos($codigo, '(', $encontrada[1]);

            if ($abre === false) {
                continue;
            }

            $fin = self::finDeArgumentos($codigo, $abre);

            $argumento = substr($codigo, $abre + 1, max(0, $fin - $abre - 1));

            // La RESOLUCION del catalogo (`t('...')`) no es copy: es la
            // CLAVE que se pide al catalogo. Solo se ven los literales que
            // se escriben DE NUEVO en el codigo.
            $traducciones = self::rangosDeTraduccion($argumento);

            if (preg_match_all('/([\'"])((?:[^\'\\\\]|\\\\.)*)\1/', $argumento, $literalesInternos, PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }

            foreach ($literalesInternos[2] as $literal) {
                if ($literal[0] === '') {
                    continue;
                }

                if (self::estaEnRango($traducciones, $literal[1])) {
                    continue;
                }

                $literales[] = [
                    'valor' => $literal[0],
                    'inicio' => $encontrada[1],
                ];
            }
        }

        return $literales;
    }

    /**
     * Los RANGOS de las llamadas al TRADUCTOR dentro de un argumento.
     *
     * @return list<array{0: int, 1: int}>
     */
    private static function rangosDeTraduccion(string $argumento): array
    {
        $rangos = [];

        if (preg_match_all('/(?<![\w$])t\s*\(/', $argumento, $encontradas, PREG_OFFSET_CAPTURE) === 0) {
            return $rangos;
        }

        foreach ($encontradas[0] as $encontrada) {
            $abre = strpos($argumento, '(', $encontrada[1]);

            if ($abre === false) {
                continue;
            }

            $rangos[] = [$encontrada[1], self::finDeArgumentos($argumento, $abre)];
        }

        return $rangos;
    }

    /**
     * ¿Esta posicion cae dentro de uno de estos rangos?
     *
     * @param  list<array{0: int, 1: int}>  $rangos
     */
    private static function estaEnRango(array $rangos, int $posicion): bool
    {
        foreach ($rangos as $rango) {
            if ($posicion >= $rango[0] && $posicion < $rango[1]) {
                return true;
            }
        }

        return false;
    }

    /**
     * El FINAL de la lista de argumentos: el indice que sigue al parentesis
     * que la cierra.
     */
    private static function finDeArgumentos(string $codigo, int $abre): int
    {
        $n = strlen($codigo);
        $profundidad = 0;
        $i = $abre;

        while ($i < $n) {
            $c = $codigo[$i];

            if ($c === '(') {
                $profundidad++;
                $i++;

                continue;
            }

            if ($c === ')') {
                $profundidad--;
                $i++;

                if ($profundidad === 0) {
                    return $i;
                }

                continue;
            }

            if ($c === '"' || $c === "'" || $c === '`') {
                $i = self::finDeCadena($codigo, $i);

                continue;
            }

            $i++;
        }

        return $n;
    }

    /**
     * El PATRON de un literal en una PROP DE COPY de un objeto de JavaScript.
     *
     * El nombre de la prop tiene que ser uno de la lista POSITIVA de props de
     * copy, y el valor tiene que ser un LITERAL DIRECTO: una declaracion de
     * tipo (`title: string`) no es copy, una RESOLUCION del catalogo
     * (`label: t('...')`) es la clave que se pide al catalogo, una VARIABLE
     * (`label: variable`) no se puede juzgar, y un CONDICIONAL
     * (`label: cond ? 'a' : 'b'`) no se juzga porque distinguirlo de un token
     * tecnico seria adivinar (D9).
     */
    private static function patronDeCopyEnObjeto(): string
    {
        $propiedades = implode('|', array_map(
            static fn (string $propiedad): string => preg_quote($propiedad, '/'),
            self::PROPIEDADES_DE_COPY_EN_OBJETOS
        ));

        return '/(?<![\w$])('.$propiedades.')\s*:\s*([\'"`])([^\'"`\\\\]*)\2/';
    }

    /**
     * Las COINCIDENCIAS de un patron, con su posicion y su valor.
     *
     * @return list<array{valor: string, inicio: int}>
     */
    private static function coincidencias(string $codigo, string $patron): array
    {
        $coincidencias = [];

        if (preg_match_all($patron, $codigo, $encontradas, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === 0) {
            return $coincidencias;
        }

        foreach ($encontradas as $encontrada) {
            // El ULTIMO grupo es el texto del literal.
            $valor = $encontrada[count($encontrada) - 1][0];

            if ($valor === '') {
                continue;
            }

            $coincidencias[] = [
                'valor' => $valor,
                'inicio' => $encontrada[0][1],
            ];
        }

        return $coincidencias;
    }

    /**
     * La ENMASCARA del codigo: tres versiones del mismo fichero.
     *
     *  - La primera tiene los COMENTARIOS en blanco: un mensaje en un
     *    docblock no es un mensaje en el codigo.
     *  - La segunda tiene, ademas, el CONTENIDO de las cadenas en blanco: un
     *    `>` dentro de un texto no es el fin de una etiqueta.
     *  - La tercera son los RANGOS de las cadenas, para saber que no es.
     *
     * @return array{0: string, 1: string, 2: list<array{0: int, 1: int}>}
     */
    private static function enmascara(string $codigo): array
    {
        $n = strlen($codigo);
        $sinComentarios = $codigo;
        $sinNada = $codigo;
        $rangos = [];

        $i = 0;

        while ($i < $n) {
            $c = $codigo[$i];

            // El COMENTARIO de linea.
            if ($c === '/' && ($codigo[$i + 1] ?? '') === '/') {
                $fin = strpos($codigo, "\n", $i);
                $fin = $fin === false ? $n : $fin;

                $sinComentarios = self::enblanco($sinComentarios, $i, $fin);
                $sinNada = self::enblanco($sinNada, $i, $fin);

                $i = $fin;

                continue;
            }

            // El COMENTARIO de bloque.
            if ($c === '/' && ($codigo[$i + 1] ?? '') === '*') {
                $fin = strpos($codigo, '*/', $i + 2);
                $fin = $fin === false ? $n : $fin + 2;

                $sinComentarios = self::enblanco($sinComentarios, $i, $fin);
                $sinNada = self::enblanco($sinNada, $i, $fin);

                $i = $fin;

                continue;
            }

            // La CADENA.
            if ($c === '"' || $c === "'" || $c === '`') {
                // El APOSTROFE de un texto (`Let's`) no es el principio de una
                // cadena: si no, el enmascarado se come el resto del
                // fichero y el escaner deja de ver la mitad del copy.
                if (($c === '"' || $c === "'") && self::esApostrofe($codigo, $i)) {
                    $i++;

                    continue;
                }

                $fin = self::finDeCadena($codigo, $i);

                $sinNada = self::enblanco($sinNada, $i + 1, max($i + 1, $fin - 1));

                $rangos[] = [$i, $fin];

                $i = $fin;

                continue;
            }

            $i++;
        }

        return [$sinComentarios, $sinNada, $rangos];
    }

    /**
     * Pone en BLANCO un tramo del codigo, sin tocar los saltos de linea: la
     * linea de un hallazgo no puede cambiar al enmascarar.
     */
    private static function enblanco(string $codigo, int $inicio, int $fin): string
    {
        for ($i = $inicio; $i < $fin && $i < strlen($codigo); $i++) {
            if ($codigo[$i] !== "\n" && $codigo[$i] !== "\r") {
                $codigo[$i] = ' ';
            }
        }

        return $codigo;
    }

    /**
     * ¿Esta comilla es el APOSTROFE de un texto y no el principio de una
     * cadena?
     *
     * Un apostrofe va DENTRO de una palabra (`Let's`, `don't`): la letra
     * anterior y la posterior son letras. Y una cadena empieza con una
     * comilla que NO tiene una letra pegada delante (`'text'`, `= 'text'`).
     */
    private static function esApostrofe(string $codigo, int $i): bool
    {
        $anterior = $codigo[$i - 1] ?? ' ';
        $siguiente = $codigo[$i + 1] ?? ' ';

        if ($anterior === '\\') {
            return false;
        }

        return self::esLetra($anterior) && self::esLetra($siguiente);
    }

    /**
     * ¿Este caracter es una LETRA?
     */
    private static function esLetra(string $caracter): bool
    {
        return $caracter !== '' && preg_match('/\p{L}/u', $caracter) === 1;
    }

    /**
     * El FINAL de una CADENA: el indice que sigue a la comilla que la
     * cierra.
     */
    private static function finDeCadena(string $codigo, int $i): int
    {
        $n = strlen($codigo);
        $comilla = $codigo[$i];
        $i++;

        while ($i < $n) {
            if ($codigo[$i] === '\\') {
                $i += 2;

                continue;
            }

            if ($codigo[$i] === $comilla) {
                return $i + 1;
            }

            $i++;
        }

        return $n;
    }

    /**
     * El FINAL de una EXPRESION entre llaves: el indice que sigue a la llave
     * que la cierra.
     */
    private static function finDeExpresion(string $codigo, int $i): int
    {
        $n = strlen($codigo);
        $profundidad = 0;

        while ($i < $n) {
            $c = $codigo[$i];

            if ($c === '{') {
                $profundidad++;
                $i++;

                continue;
            }

            if ($c === '}') {
                $profundidad--;
                $i++;

                if ($profundidad === 0) {
                    return $i;
                }

                continue;
            }

            if ($c === '"' || $c === "'" || $c === '`') {
                $i = self::finDeCadena($codigo, $i);

                continue;
            }

            $i++;
        }

        return $n;
    }

    /**
     * Los TEXTOS del JSX: los nodos de texto que la pantalla escribe.
     *
     * El codigo se recorre de etiqueta en etiqueta: un texto solo es texto
     * si esta entre el fin de una etiqueta y el principio de la siguiente.
     * Y dentro de una EXPRESION (`{...}`) solo se buscan etiquetas, porque
     * el codigo de la expresion no es el copy de la pantalla.
     *
     * @return list<array{texto: string, inicio: int}>
     */
    private static function textosJsx(string $codigo): array
    {
        $hallazgos = [];

        self::recorreEnCodigo($codigo, 0, strlen($codigo), $hallazgos);

        return $hallazgos;
    }

    /**
     * El RECORRIDO del codigo: busca etiquetas y, en cada una, sus hijos.
     *
     * @param  list<array{texto: string, inicio: int}>  $hallazgos
     */
    private static function recorreEnCodigo(string $codigo, int $inicio, int $fin, array &$hallazgos): void
    {
        $i = $inicio;

        while ($i < $fin) {
            if ($codigo[$i] !== '<') {
                $i++;

                continue;
            }

            $etiqueta = self::analizaEtiqueta($codigo, $i, $fin);

            if ($etiqueta === null) {
                $i++;

                continue;
            }

            if ($etiqueta['cierra'] || $etiqueta['autocerrada']) {
                $i = $etiqueta['fin'];

                continue;
            }

            $finCierre = self::buscaCierre($codigo, $etiqueta['nombre'], $etiqueta['fin'], $fin);

            self::recorreEnHijos($codigo, $etiqueta['fin'], $finCierre, $hallazgos);

            $i = $finCierre;
        }
    }

    /**
     * El RECORRIDO de los HIJOS de una etiqueta: aqui el texto SI es copy.
     *
     * @param  list<array{texto: string, inicio: int}>  $hallazgos
     */
    private static function recorreEnHijos(string $codigo, int $inicio, int $fin, array &$hallazgos): void
    {
        $i = $inicio;

        while ($i < $fin) {
            $c = $codigo[$i];

            if ($c === '<') {
                $etiqueta = self::analizaEtiqueta($codigo, $i, $fin);

                if ($etiqueta === null) {
                    $i++;

                    continue;
                }

                if ($etiqueta['cierra'] || $etiqueta['autocerrada']) {
                    $i = $etiqueta['fin'];

                    continue;
                }

                $finCierre = self::buscaCierre($codigo, $etiqueta['nombre'], $etiqueta['fin'], $fin);

                self::recorreEnHijos($codigo, $etiqueta['fin'], $finCierre, $hallazgos);

                $i = $finCierre;

                continue;
            }

            // La EXPRESION: dentro de ella solo se buscan etiquetas.
            if ($c === '{') {
                $finExpr = self::finDeExpresion($codigo, $i);

                self::recorreEnCodigo($codigo, $i + 1, max($i + 1, $finExpr - 1), $hallazgos);

                $i = $finExpr;

                continue;
            }

            // El TEXTO: corre hasta la siguiente etiqueta o expresion.
            $j = $i;

            while ($j < $fin && $codigo[$j] !== '<' && $codigo[$j] !== '{') {
                $j++;
            }

            $texto = trim(substr($codigo, $i, $j - $i));

            if (self::esCopy($texto)) {
                $hallazgos[] = ['texto' => $texto, 'inicio' => $i];
            }

            $i = $j;
        }
    }

    /**
     * La ETIQUETA que hay en una posicion, si la hay.
     *
     * @return array{nombre: string, cierra: bool, autocerrada: bool, fin: int}|null
     */
    private static function analizaEtiqueta(string $codigo, int $i, int $fin): ?array
    {
        $n = min($fin, strlen($codigo));
        $j = $i + 1;

        if ($j >= $n) {
            return null;
        }

        // El comentario de HTML no es una etiqueta.
        if ($codigo[$j] === '!') {
            return null;
        }

        $cierra = false;

        if ($codigo[$j] === '/') {
            $cierra = true;
            $j++;
        }

        $inicioNombre = $j;

        while ($j < $n && (ctype_alnum($codigo[$j])
            || $codigo[$j] === '_'
            || $codigo[$j] === '$'
            || $codigo[$j] === '-'
            || $codigo[$j] === '.'
            || $codigo[$j] === ':')) {
            $j++;
        }

        $nombre = substr($codigo, $inicioNombre, $j - $inicioNombre);

        // El FRAGMENTO: `<>` o `</>`.
        if ($nombre === '') {
            if ($j < $n && $codigo[$j] === '>') {
                return ['nombre' => '', 'cierra' => $cierra, 'autocerrada' => false, 'fin' => $j + 1];
            }

            return null;
        }

        // Un PARAMETRO DE TIPO (`<T,>`) es un generico, no una etiqueta.
        if ($j < $n && $codigo[$j] === ',') {
            return null;
        }

        // Un `<` precedido por un IDENTIFICADOR es un GENERICO de TypeScript
        // (`useState<string>`), no una etiqueta de JSX. La excepcion es la
        // palabra `return`, que abre JSX.
        if (! $cierra && ! self::abreJsx($codigo, $i)) {
            return null;
        }

        $autocerrada = false;

        while ($j < $n) {
            $c = $codigo[$j];

            if ($c === '{') {
                $j = self::finDeExpresion($codigo, $j);

                continue;
            }

            if ($c === '"' || $c === "'" || $c === '`') {
                $j = self::finDeCadena($codigo, $j);

                continue;
            }

            if ($c === '/' && ($codigo[$j + 1] ?? '') === '>') {
                $autocerrada = true;
                $j += 2;

                break;
            }

            if ($c === '>') {
                $j++;

                break;
            }

            $j++;
        }

        return ['nombre' => $nombre, 'cierra' => $cierra, 'autocerrada' => $autocerrada, 'fin' => $j];
    }

    /**
     * ¿Este `<` abre JSX, o es un GENERICO de TypeScript?
     */
    private static function abreJsx(string $codigo, int $i): bool
    {
        $k = $i - 1;

        while ($k >= 0 && ($codigo[$k] === ' ' || $codigo[$k] === "\t" || $codigo[$k] === "\n" || $codigo[$k] === "\r")) {
            $k--;
        }

        if ($k < 0) {
            return true;
        }

        $anterior = $codigo[$k];

        if (! ctype_alnum($anterior) && $anterior !== '_' && $anterior !== '$') {
            return true;
        }

        // La PALABRA anterior: solo `return` abre JSX.
        $fin = $k + 1;
        $inicio = $fin;

        while ($inicio > 0 && (ctype_alnum($codigo[$inicio - 1]) || $codigo[$inicio - 1] === '_' || $codigo[$inicio - 1] === '$')) {
            $inicio--;
        }

        return substr($codigo, $inicio, $fin - $inicio) === 'return';
    }

    /**
     * El FINAL de la etiqueta que CIERRA a otra.
     *
     * Y CUENTA LA ANIDACION: un `<div>` que contiene otro `<div>` se cierra
     * con el cierre del de dentro, y el de fuera sigue abierto. Sin contar
     * la anidacion, la region de los hijos se corta antes de tiempo y el
     * escaner ve el mismo texto DOS veces.
     */
    private static function buscaCierre(string $codigo, string $nombre, int $desde, int $fin): int
    {
        if ($nombre === '') {
            $pos = strpos($codigo, '</>', $desde);

            return $pos === false ? $fin : $pos + 4;
        }

        $patron = '/<(\/)?'.preg_quote($nombre, '/').'(?![A-Za-z0-9_.\-:])/';

        if (preg_match_all($patron, $codigo, $encontradas, PREG_OFFSET_CAPTURE, $desde) === 0) {
            return $fin;
        }

        $profundidad = 1;

        foreach ($encontradas[0] as $encontrada) {
            $pos = $encontrada[1];

            if ($pos >= $fin) {
                break;
            }

            $etiqueta = self::analizaEtiqueta($codigo, $pos, $fin);

            if ($etiqueta === null || $etiqueta['nombre'] !== $nombre) {
                continue;
            }

            if ($etiqueta['cierra']) {
                $profundidad--;

                if ($profundidad === 0) {
                    return $etiqueta['fin'];
                }
            } elseif (! $etiqueta['autocerrada']) {
                $profundidad++;
            }
        }

        return $fin;
    }

    /**
     * ¿Este texto es COPY o es CODIGO?
     *
     * El texto del JSX es un TEXTO: letras, digitos y la puntuacion de una
     * frase. Y una FRASE, no un identificador: tiene espacios o mayusculas.
     * Un `return` o un `await getJson` no son copy, y un `Total` si.
     */
    private static function esCopy(string $texto): bool
    {
        if ($texto === '') {
            return false;
        }

        // El BLANCO de un texto del JSX puede ser un salto de linea: el
        // navegador lo ensena como un espacio, y asi lo se mira.
        $texto = (string) preg_replace('/\s+/u', ' ', $texto);

        // El signo final no dice nada del texto.
        $base = rtrim($texto, '?!.');

        if ($base === '') {
            return false;
        }

        if (preg_match("/^[,.;:!?]?[A-Za-z\x{00C0}-\x{024F}0-9][A-Za-z\x{00C0}-\x{024F}0-9 ,.:;!?()\'’%\x{2013}\x{2014}\x{2026}\-]*$/u", $base) !== 1) {
            return false;
        }

        // Al menos DOS letras: un solo caracter es un glifo, no un texto.
        if (preg_match_all('/\p{L}/u', $base) < 2) {
            return false;
        }

        // Una FRASE, no un identificador.
        return preg_match('/\s/u', $base) === 1 || preg_match('/\p{Lu}/u', $base) === 1;
    }

    /**
     * ¿Esta posicion cae dentro de una CADENA?
     *
     * @param  list<array{0: int, 1: int}>  $rangos
     */
    private static function estaEnCadena(array $rangos, int $posicion): bool
    {
        foreach ($rangos as $rango) {
            if ($posicion >= $rango[0] && $posicion < $rango[1]) {
                return true;
            }
        }

        return false;
    }

    /**
     * La LINEA de una posicion.
     */
    private static function lineaDe(string $codigo, int $posicion): int
    {
        return substr_count($codigo, "\n", 0, $posicion) + 1;
    }

    /**
     * Los ficheros del NAVEGADOR, recursivamente.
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

            if (! in_array(strtolower($fichero->getExtension()), ['ts', 'tsx', 'js', 'jsx'], true)) {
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
}
