<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\Enums\ProviderKind;
use App\Models\FiscalProvider;

/**
 * La DEMANDA de una CREDENCIAL de un proveedor fiscal.
 *
 * REGLA que fija esta clase: *el secreto NUNCA esta en la base de datos*. La
 * fila del proveedor declara el PREFIJO de la variable de entorno (la misma
 * convencion que `sms_providers`), y el secreto se resuelve en runtime, en el
 * momento de usarlo.
 *
 * Y REGLA que fija la SEGUNDA: *un secreto ausente NO es un error de
 * arranque*. El proveedor se resuelve sin credenciales —el canal local no las
 * tiene— y el que las necesita lo dice cuando las pide. Pero una fila SIN
 * prefijo, usada por un canal que las necesita, es un error de
 * CONFIGURACION, y se dice como tal.
 *
 * Y EL MENSAJE dice QUE credencial falta y DE QUE variable sale: el NOMBRE de
 * la variable, nunca su valor. Un secreto en un mensaje de error es un
 * secreto en un log.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: la credencial se resuelve en
 * RUNTIME (la consola o el proceso que emite), y su fallo no lo ve ninguna
 * pantalla: lo ve el operador en la consola o en el log. Por eso su frase
 * viaja en el `detail` del codigo, que es texto libre, y no en el catalogo.
 * El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que una persona puede
 * leer en una pantalla es copy; una frase que solo ve el operador en la
 * consola o en el log es un diagnostico.
 *
 * @frases diagnostico
 */
final class ProviderCredentialResolver
{
    /**
     * La credencial que el canal necesita, o un ERROR UTIL.
     *
     * @throws DomainException Cuando el canal LOCAL la pide (no hay a quien
     *                         autenticarse), cuando la fila NO declara
     *                         prefijo (error de configuracion) o cuando la
     *                         variable de entorno no esta definida.
     */
    public function resolve(FiscalProvider $provider, string $variable): string
    {
        // El canal LOCAL no se autentica: es local.
        if (ProviderKind::tryFrom((string) $provider->kind) === ProviderKind::Printer) {
            throw new DomainException(DomainErrorCode::FISCAL_DIAGNOSTICO_PROVEEDOR_LOCAL, [
                'detail' => "El proveedor '{$provider->code}' es el canal local: no necesita credenciales.",
            ]);
        }

        $nombre = $provider->credentialVariable($variable);

        // Una fila SIN prefijo, usada por un canal que necesita credenciales,
        // es un error de CONFIGURACION: no es que falte el secreto, es que
        // nadie ha declarado de donde sale.
        if ($nombre === null) {
            throw new DomainException(DomainErrorCode::FISCAL_DIAGNOSTICO_PROVEEDOR_SIN_PREFIJO, [
                'detail' => "El proveedor '{$provider->code}' no declara el prefijo de sus credenciales "
                    ."('credential_env_prefix' en null): la credencial '{$variable}' no se puede resolver.",
            ]);
        }

        $valor = $provider->credential($variable);

        if ($valor === null || $valor === '') {
            throw new DomainException(DomainErrorCode::FISCAL_DIAGNOSTICO_CREDENCIAL_AUSENTE, [
                'detail' => "Al proveedor '{$provider->code}' le falta la credencial '{$variable}': "
                    ."no esta definida la variable de entorno '{$nombre}'.",
            ]);
        }

        return $valor;
    }
}
