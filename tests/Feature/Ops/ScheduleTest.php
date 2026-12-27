<?php

use App\Console\Schedule\PosSchedule;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/**
 * El PLANIFICADOR.
 *
 * REGLA que fija esta unidad: *un comando que nadie programa es un comando
 * que no existe*. El barrido de leases ya estaba escrito desde la F2-08, y
 * sin planificador **no se ejecutaba nunca**: un agente que moria con un
 * trabajo en las manos dejaba el comprobante sin imprimir para siempre.
 *
 * Y EL PLAN SE COMPRUEBA DE DOS FORMAS, porque una sola no basta:
 *
 *  - sobre el plan **montado por la propia clase**, que es lo que se va a
 *    ejecutar, sin depender del orden de los tests;
 *  - sobre el plan **real**, en un proceso aparte, que es lo que hace el
 *    cron. El planificador de Laravel llena los eventos cuando arranca la
 *    CONSOLA, asi que mirar el contenedor en caliente depende de que otro
 *    test haya arrancado la consola antes: eso no es una comprobacion, es
 *    una coincidencia.
 */
describe('el planificador', function () {
    /**
     * El plan montado por la clase, sobre un planificador PROPIO.
     *
     * ⚠️ Uno propio y no el del contenedor: el del contenedor es un
     * singleton que se comparte entre tests, y un test que depende de lo
     * que otro test dejo en el contenedor no es un test.
     */
    function plan(): Schedule
    {
        $schedule = new Schedule('UTC');

        (new PosSchedule)->define($schedule);

        return $schedule;
    }

    /**
     * El EVENTO de un comando.
     */
    function evento(Schedule $schedule, string $comando): ?Event
    {
        foreach ($schedule->events() as $evento) {
            if (str_contains((string) $evento->command, $comando)) {
                return $evento;
            }
        }

        return null;
    }

    /**
     * El NOMBRE del comando de una declaracion del plan.
     *
     * Y LA DECLARACION NO ES EL NOMBRE A SECAS: Laravel compone la linea
     * que se ejecuta, con el binario delante y los parametros detras. Y LAS
     * COMILLAS SON DE LA MAQUINA: en Linux es `'php' 'artisan' ops:algo` y en
     * Windows es `"php" "artisan" ops:algo`, asi que la declaracion se parte
     * por los espacios y las comillas (de las dos clases) en vez de con un
     * patron que solo funcione en una.
     */
    function nombreDelComando(string $declaracion): string
    {
        $partes = array_values(array_filter(
            preg_split('/[\s\'"]+/', trim($declaracion)),
            static fn (string $parte): bool => $parte !== '',
        ));

        foreach ($partes as $indice => $parte) {
            if ($parte !== 'artisan') {
                continue;
            }

            return $partes[$indice + 1] ?? $declaracion;
        }

        return $declaracion;
    }

    it('programa el barrido de leases cada minuto', function () {
        $evento = evento(plan(), 'ops:print-lease-sweep');

        expect($evento)->not->toBeNull()
            ->and($evento->expression)->toBe('* * * * *');
    });

    it('programa el bombeo de las impresoras que escribe el servidor', function () {
        // Y ESTA NO ERA OPCIONAL: sin ella, los tickets de una impresora de
        // red se quedaban en `queued` para siempre.
        $evento = evento(plan(), 'ops:print-pump');

        expect($evento)->not->toBeNull()
            ->and($evento->expression)->toBe('* * * * *');
    });

    it('programa la reemision de las ventas fiscales pendientes', function () {
        $evento = evento(plan(), 'ops:emit-fiscal');

        expect($evento)->not->toBeNull()
            ->and($evento->expression)->toBe('*/5 * * * *');
    });

    it('programa la reproduccion del correo de la cotizacion cada cinco minutos', function () {
        // Y ESTA TAMBIEN: sin ella, un correo de cotizacion que fallo se
        // queda en `failed` PARA SIEMPRE, a la vista y sin que nadie lo
        // reintente: el correo se pierde en silencio.
        $evento = evento(plan(), 'ops:deliver-quotations');

        expect($evento)->not->toBeNull()
            ->and($evento->expression)->toBe('*/5 * * * *');
    });

    it('programa la reproduccion del aviso del alta cada cinco minutos', function () {
        // Y ESTA TAMBIEN: un comando que nadie programa es un comando que no
        // existe, y el aviso del alta es un trabajo en cola: sin su
        // reproductor, un aviso que fallo se pierde en silencio.
        $evento = evento(plan(), 'ops:deliver-enrollment-notices');

        expect($evento)->not->toBeNull()
            ->and($evento->expression)->toBe('*/5 * * * *');
    });

    it('programa el cierre de las solicitudes de alta vencidas cada cinco minutos', function () {
        // Y ESTA TAMBIEN: sin ella, una solicitud vencida se queda en la base
        // de datos PARA SIEMPRE, y la cola del administrador la esconde sin
        // cerrarla. Una peticion que se pierde es una peticion que nadie
        // puede defender despues.
        $evento = evento(plan(), 'ops:expire-enrollment-requests');

        expect($evento)->not->toBeNull()
            ->and($evento->expression)->toBe('*/5 * * * *');
    });

    it('programa el backup cada noche a las 02:00', function () {
        $evento = evento(plan(), 'ops:backup');

        expect($evento)->not->toBeNull()
            ->and($evento->expression)->toBe('0 2 * * *');
    });

    it('programa la purga de la auditoria con la retencion de un ano', function () {
        $evento = evento(plan(), 'ops:audit-purge');

        expect($evento)->not->toBeNull()
            ->and($evento->expression)->toBe('0 3 * * *')
            ->and((string) $evento->command)->toContain('--dias=365')
            ->and((string) $evento->command)->toContain('--force');
    });

    it('ninguna tarea se pisa con si misma', function () {
        $schedule = plan();

        foreach ([
            'ops:print-lease-sweep',
            'ops:print-pump',
            'ops:emit-fiscal',
            'ops:deliver-receipts',
            'ops:deliver-quotations',
            'ops:deliver-enrollment-notices',
            'ops:expire-enrollment-requests',
            'ops:backup',
            'ops:audit-purge',
        ] as $comando) {
            $evento = evento($schedule, $comando);

            expect($evento)->not->toBeNull()
                ->and($evento->withoutOverlapping)->toBeTrue();
        }
    });

    it('la puerta de despliegue conoce TODAS las tareas del plan', function () {
        // Y LAS DOS LISTAS TIENEN QUE DECIR LO MISMO: el plan dice lo que se
        // ejecuta, y la lista de `deployment.scheduled_commands` dice lo que
        // la puerta de despliegue (`ops:check-deployment`) comprueba. Una
        // tarea que solo esta en UNA de las dos se escapa: el operador no la
        // ve en la guia y la puerta no la comprueba. Y ESO PASÓ: al aviso
        // del alta se le olvido en las dos, y nadie se entero.
        $esperadas = array_values((array) config('deployment.scheduled_commands'));

        $delPlan = [];

        foreach (plan()->events() as $evento) {
            $delPlan[] = nombreDelComando((string) $evento->command);
        }

        // 1. Y EL PLAN NO TIENE TAREAS QUE LA PUERTA DESCONOZCA.
        expect($delPlan)->each->toBeIn($esperadas);

        // 2. Y LA PUERTA NO COMPRUEBA TAREAS QUE EL PLAN NO TIENE.
        expect($esperadas)->each->toBeIn($delPlan);
    });

    it('el plan REAL de la aplicacion tiene las tareas', function () {
        // El PROCESO APARTE: es como lo ve el cron. Aqui la consola
        // arranca de verdad, el planificador se llena, y lo que se comprueba
        // es lo que de verdad se ejecutaria.
        $salida = [];

        exec('php artisan schedule:list 2>&1', $salida);

        $texto = implode("\n", $salida);

        expect($texto)->toContain('ops:print-lease-sweep')
            ->and($texto)->toContain('ops:print-pump')
            ->and($texto)->toContain('ops:emit-fiscal')
            ->and($texto)->toContain('ops:deliver-receipts')
            ->and($texto)->toContain('ops:deliver-quotations')
            ->and($texto)->toContain('ops:deliver-enrollment-notices')
            ->and($texto)->toContain('ops:expire-enrollment-requests')
            ->and($texto)->toContain('ops:backup')
            ->and($texto)->toContain('ops:audit-purge')
            ->and($texto)->toContain('--dias=365');
    });
});
