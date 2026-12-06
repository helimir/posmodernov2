<?php

namespace App\Domain\Cutover;

/**
 * Los INTERRUPTORES que el DIA del CORTE exige.
 *
 * REGLA que fija esta clase: *el corte no se da por hecho sin sus
 * condiciones*. Un interruptor es una CONDICION del dia, y el comando que
 * ensaya el dia la comprueba: un dia con la emision fiscal apagada no es un
 * dia de corte (el v2 tiene que emitir), y un dia con el sync del legacy
 * encendido NO es un dia de corte (la base vieja tiene que estar CONGELADA:
 * si el legacy sigue empujando lotes, los saldos certificados quedan viejos
 * el primer dia).
 *
 * Y CADA INTERRUPTOR CON SU MOTIVO, porque un interruptor sin motivo es un
 * numero: quien lo tiene que corregir tiene que saber POR QUE.
 *
 * Y EL AGENTE LAN NO BLOQUEA: "segun toque". El canal del agente se enciende
 * cuando la tienda imprime por la LAN, y el corte no depende de el. Asi que
 * se AVISA, pero no bloquea: el dia es el dia con o sin impresora de red.
 */
final class CutoverSwitches
{
    /**
     * La EMISION FISCAL: el dia del corte el v2 EMITE.
     */
    public const EMISION_FISCAL = 'fiscal.emission_enabled';

    /**
     * El SYNC del LEGACY: el maestro del v2 NO acepta lotes del legacy.
     */
    public const SYNC_LEGACY = 'sync.enabled';

    /**
     * El ADAPTADOR del legacy: el receptor del protocolo en el v2.
     */
    public const ADAPTADOR_LEGACY = 'sync.legacy_adapter_enabled';

    /**
     * El AGENTE LAN: el canal de impresion en la red local.
     */
    public const AGENTE_LAN = 'print.lan_agent_enabled';

    /**
     * Los INTERRUPTORES del dia, con su estado y con lo que el dia necesita.
     *
     * @return list<array{clave: string, etiqueta: string, estado: bool, esperado: bool, encendido: string, apagado: string, bloquea: bool, motivo: string}>
     */
    public static function interruptores(): array
    {
        return [
            [
                'clave' => self::EMISION_FISCAL,
                'etiqueta' => 'La emision fiscal',
                'estado' => (bool) config(self::EMISION_FISCAL, false),
                'esperado' => true,
                'encendido' => 'ENCENDIDA',
                'apagado' => 'APAGADA',
                'bloquea' => true,
                'motivo' => 'el dia del corte el v2 EMITE: sin emision no hay comprobantes.',
            ],
            [
                'clave' => self::SYNC_LEGACY,
                'etiqueta' => 'El sync del legacy',
                'estado' => (bool) config(self::SYNC_LEGACY, false),
                'esperado' => false,
                'encendido' => 'ENCENDIDO',
                'apagado' => 'APAGADO',
                'bloquea' => true,
                'motivo' => 'la base vieja se CONGELA: con el sync encendido los saldos certificados quedan viejos el primer dia.',
            ],
            [
                'clave' => self::ADAPTADOR_LEGACY,
                'etiqueta' => 'El adaptador del legacy',
                'estado' => (bool) config(self::ADAPTADOR_LEGACY, false),
                'esperado' => false,
                'encendido' => 'ENCENDIDO',
                'apagado' => 'APAGADO',
                'bloquea' => true,
                'motivo' => 'el adaptador no se enciende hasta que su canal este validado.',
            ],
            [
                'clave' => self::AGENTE_LAN,
                'etiqueta' => 'El agente LAN',
                'estado' => (bool) config(self::AGENTE_LAN, false),
                'esperado' => false,
                'encendido' => 'ENCENDIDO',
                'apagado' => 'APAGADO',
                'bloquea' => false,
                'motivo' => 'segun toque: el canal del agente se enciende si la tienda imprime por la LAN.',
            ],
        ];
    }

    /**
     * Los PROBLEMAS: los interruptores que NO son los que el dia necesita y
     * que BLOQUEAN el corte.
     *
     * @return list<array{clave: string, etiqueta: string, estado: bool, esperado: bool, encendido: string, apagado: string, bloquea: bool, motivo: string, que: string}>
     */
    public static function problemas(): array
    {
        $problemas = [];

        foreach (self::interruptores() as $interruptor) {
            if (! $interruptor['bloquea'] || $interruptor['estado'] === $interruptor['esperado']) {
                continue;
            }

            $problemas[] = $interruptor + ['que' => self::quePasa($interruptor)];
        }

        return $problemas;
    }

    /**
     * Los AVISOS: los interruptores que no son los que el dia necesita pero
     * que NO bloquean el corte.
     *
     * @return list<array{clave: string, etiqueta: string, estado: bool, esperado: bool, encendido: string, apagado: string, bloquea: bool, motivo: string, que: string}>
     */
    public static function avisos(): array
    {
        $avisos = [];

        foreach (self::interruptores() as $interruptor) {
            if ($interruptor['bloquea'] || $interruptor['estado'] === $interruptor['esperado']) {
                continue;
            }

            $avisos[] = $interruptor + ['que' => self::quePasa($interruptor)];
        }

        return $avisos;
    }

    /**
     * Lo que PASA con un interruptor que no es el que el dia necesita.
     *
     * @param  array{etiqueta: string, estado: bool, esperado: bool, encendido: string, apagado: string, motivo: string}  $interruptor
     */
    private static function quePasa(array $interruptor): string
    {
        return sprintf(
            '%s esta %s y el dia la necesita %s: %s',
            $interruptor['etiqueta'],
            $interruptor['estado'] ? $interruptor['encendido'] : $interruptor['apagado'],
            $interruptor['esperado'] ? $interruptor['encendido'] : $interruptor['apagado'],
            $interruptor['motivo'],
        );
    }
}
