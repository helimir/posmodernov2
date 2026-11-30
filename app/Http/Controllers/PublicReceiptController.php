<?php

namespace App\Http\Controllers;

use App\Domain\Fiscal\PublicReceiptToken;
use App\Http\ReceiptView;
use Illuminate\Http\Response;

/**
 * La CONSULTA PUBLICA del comprobante fiscal: la puerta del CLIENTE.
 *
 * REGLA que fija este controlador: *el comprobante se consulta por un token
 * opaco, sin sesion y sin permiso*. Es la puerta del cliente: el papel lleva
 * un QR, y el QR lleva aqui.
 *
 * Y NO ES LA PUERTA DE LA TIENDA: ahi el comprobante se abre con sesion, con
 * `receipt.read` y con el ambito de la tienda, y por eso el comprobante de
 * otra tienda es un 404. Aqui se resuelve POR TOKEN, y el token es la unica
 * credencial: un cliente no tiene usuario, ni rol, ni ambito.
 *
 * Y LO QUE NO SE DISTINGUE: un token que no existe y un documento que no se
 * puede ver son el MISMO 404. No se le dice al que pregunta que el
 * comprobante existe.
 *
 * Y EL CONTENIDO ES EL MISMO que el de la puerta de la tienda: el mismo
 * blade y el mismo renderer. Un comprobante con dos puertas no puede tener
 * dos contenidos.
 */
final class PublicReceiptController extends Controller
{
    public function __construct(
        private readonly PublicReceiptToken $tokens,
        private readonly ReceiptView $view,
    ) {}

    /**
     * El COMPROBANTE en HTML, listo para imprimir, por su token.
     */
    public function show(string $token): Response
    {
        $document = $this->tokens->resolve($token);

        abort_if($document === null, 404);

        // Un BORRADOR no es un comprobante: no se consulta ni se imprime. El
        // token se acuña con el borrador, pero el borrador no se entrega.
        abort_if((string) $document->status !== 'issued', 404);

        return response()->view('receipts.show', $this->view->datos($document, false));
    }
}
