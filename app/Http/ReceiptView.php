<?php

namespace App\Http;

use App\Domain\Fiscal\ReceiptRenderer;
use App\Domain\Fiscal\ReceiptTemplate;
use Illuminate\Database\Connection;

/**
 * Los DATOS del comprobante para el blade, y el blade.
 *
 * REGLA que fija esta clase: *un comprobante, dos puertas, UN contenido*.
 * La puerta de la tienda (`/comprobantes/{id}`) y la puerta del cliente
 * (`/comprobante/{token}`) sirven el MISMO comprobante, con el MISMO blade y
 * el MISMO renderer. Por eso los datos se construyen AQUI, en un solo sitio:
 * dos copias de la lista de variables son dos listas que se separan, y un
 * comprobante que se ve distinto en cada puerta es un comprobante que no se
 * puede defender.
 *
 * Y LO UNICO QUE CAMBIA ENTRE PUERTAS ES EL ENLACE DE VUELTA: el cliente no
 * tiene ventas, y un enlace a una pantalla que no puede ver es un enlace
 * roto.
 */
final readonly class ReceiptView
{
    public function __construct(
        private Connection $connection,
        private ReceiptRenderer $renderer,
    ) {}

    /**
     * Los datos del comprobante, tal como los quiere el blade.
     *
     * @param  object  $document  El documento fiscal.
     * @param  bool  $backToSales  Si el papel ofrece el enlace de vuelta a
     *                             las ventas (la puerta de la tienda) o no
     *                             (la puerta del cliente).
     * @return array<string, mixed>
     */
    public function datos(object $document, bool $backToSales): array
    {
        $template = ReceiptTemplate::fromDocument($this->connection, (int) $document->id);

        $store = $this->connection->table('stores')
            ->where('id', (int) $document->store_id)
            ->value('name');

        return [
            'html' => $this->renderer->render($template),
            // El QR QUE DECLARA EL COMPROBANTE: el fiscal si el perfil lo
            // declara, y si no la direccion de la consulta publica. El
            // navegador no tiene el limite del destino, asi que muestra el
            // que el comprobante declara (el papel lo imprime solo si su
            // impresora sabe hacerlo).
            'qr' => $template->qrContent ?? $template->consultationUrl,
            'denomination' => $template->denomination,
            'documentNumber' => $template->documentNumber,
            'controlNumber' => $template->controlNumber,
            // La FECHA con el formato que DECLARA el pais de la tienda, y la
            // HORA en 24 horas: la de la pantalla es tecnica, y el reloj
            // fiscal (el del papel) lo declara la fila.
            'issuedAt' => $template->formats->date($template->issuedAt).' '.$template->issuedAt->format('H:i:s'),
            'total' => $template->totalAmount,
            'currency' => $template->currencyCode,
            'storeName' => $store === null ? null : (string) $store,
            'backToSales' => $backToSales,
        ];
    }
}
