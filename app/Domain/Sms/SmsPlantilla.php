<?php

namespace App\Domain\Sms;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;

/**
 * LA PLANTILLA del SMS: su texto y los datos con los que se compone.
 *
 * REGLA que fija esta clase: *el texto del mensaje se COMPONE al encolarlo*.
 * Un SMS que compusiera su texto al enviarlo mandaria los datos de HOY, no
 * los del dia en que se encolo.
 *
 * Y LOS MARCADORES son `{{nombre}}` (los mismos del legacy, con la otra
 * forma): el texto de la plantilla lleva `{{customer_name}}` y el dato del
 * cliente llega con esa misma clave. Y UN MARCADOR SIN DATO es un fallo, no
 * un texto a medias: un mensaje con `{{customer_name}}` dentro es un mensaje
 * que no se puede mandar.
 *
 * Y LA PLANTILLA es un DATO del catalogo (la tabla `message_templates`), y su
 * texto va con ella: el texto del mensaje no lo lee el operador (lo lee el
 * cliente de la tienda), asi que no vive en el catalogo de la i18n, que es el
 * del operador.
 *
 * @frases copy
 */
final readonly class SmsPlantilla
{
    /**
     * El MARCADOR de un dato: `{{nombre}}`.
     */
    private const MARCADOR = '/\{\{\s*([a-z0-9_]+)\s*\}\}/i';

    public function __construct(private Connection $connection) {}

    /**
     * LA PLANTILLA: su texto y sus datos.
     *
     * Y SU TEXTO LLEVA DENTRO los marcadores, sin componer: componer es lo
     * que hace `componer()`, con los datos de QUIEN se manda.
     *
     * @throws DomainException Cuando la plantilla no existe.
     */
    public function plantilla(string $tag): object
    {
        $plantilla = $this->connection->table('message_templates')
            ->where('tag_name', $tag)
            ->first();

        if ($plantilla === null) {
            throw new DomainException(DomainErrorCode::SMS_SIN_PLANTILLA, [
                'template' => $tag,
            ]);
        }

        return $plantilla;
    }

    /**
     * COMPONE el texto de una plantilla con los datos de quien la recibe.
     *
     * Y UN MARCADOR SIN DATO ES UN FALLO: el mensaje sale entero o no sale.
     * Un texto a medias (con el marcador dentro) es un mensaje que dice una
     * cosa que no quiere decir.
     *
     * @param  array<string, string>  $datos  El dato de cada marcador.
     *
     * @throws DomainException Cuando el texto tiene un marcador sin dato.
     */
    public function componer(string $texto, array $datos): string
    {
        $faltan = [];

        $compuesto = preg_replace_callback(self::MARCADOR, function (array $marcador) use ($datos, &$faltan): string {
            $nombre = $marcador[1];

            if (! array_key_exists($nombre, $datos)) {
                $faltan[] = $nombre;

                return '';
            }

            return (string) $datos[$nombre];
        }, $texto) ?? $texto;

        if ($faltan !== []) {
            throw new DomainException(DomainErrorCode::SMS_PLANTILLA_SIN_DATO, [
                'template' => implode(', ', $faltan),
            ]);
        }

        return $compuesto;
    }

    /**
     * LOS DATOS de una persona, para los marcadores que los necesitan.
     *
     * Y SOLO LOS DE LA PERSONA: el nombre y el numero. Lo demas (lo que debe
     * una factura, lo que se debe) lo da el hecho al que el mensaje pertenece,
     * y ese lo compone quien lo manda.
     *
     * @return array<string, string>
     */
    public function datosDe(string $nombre, string $numero): array
    {
        return [
            'customer_name' => $nombre,
            'customer_mobile' => $numero,
        ];
    }
}
