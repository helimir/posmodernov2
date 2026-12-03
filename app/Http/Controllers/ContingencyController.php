<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\ContingencyFormRenderer;
use App\Domain\Fiscal\ContingencyFormTemplate;
use App\Domain\Fiscal\ContingencyService;
use App\Domain\Fiscal\Enums\ContingencyCause;
use App\Domain\Fiscal\StoreFiscalProfileResolver;
use App\Models\Store;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use RuntimeException;

/**
 * La CONTINGENCIA EN PAPEL: el talonario, su hoja y su remision.
 *
 * REGLA que fija esta clase: *la contingencia se abre POR UNA CAUSA, y lo que
 * se abre es un talonario, no un documento*. El papel no es un documento
 * fiscal paralelo: abrir un talonario no emite ningun comprobante ni consume
 * ningun correlativo, y el papel se concilia al dia siguiente.
 *
 * Y LA PANTALLA ES SIMPLE A PROPOSITO: la contingencia se usa en el PEOR
 * MOMENTO (el sistema esta fallando), asi que la pantalla carga rapido y
 * dice lo que hay que hacer, sin pasos de mas.
 *
 * Y LO QUE LA PANTALLA NO HACE, Y POR QUE:
 *
 *  - NO ADIVINA LA CAUSA: la declara quien esta en el mostrador, porque un
 *    corte de luz no lo puede probar ningun programa. El sistema anota lo que
 *    SI ve (las emisiones que el canal no pudo hacer), y el auditor compara
 *    lo declarado con lo comprobable;
 *  - NO NUMERA EL PAPEL: el talonario viene de la imprenta con sus numeros
 *    puestos, y el sistema DECLARA el rango que trae (no lo reparte, y no lo
 *    renumera nunca);
 *  - NO TRANSMITE: la remision al SENIAT o a la imprenta digital depende del
 *    adaptador, que esta bloqueado por documentacion externa. Esta pantalla
 *    REGISTRA la remision e imprime la hoja, y lo dice.
 *
 * LAS PAGINAS SON INERTIA y las ESCRITURAS SON JSON, como en el resto del
 * repositorio: la pantalla se pide con un GET y lo que se escribe viaja por
 * la API, con el mismo contrato de siempre (422 con `{"errorMsg": "..."}`).
 */
class ContingencyController extends StoreContextController
{
    /**
     * La ACCION de la auditoria: se ha abierto un talonario.
     */
    private const ACCION_ABIERTO = 'fiscal_contingency_form.opened';

    /**
     * La ACCION de la auditoria: se han registrado los documentos fisicos.
     */
    private const ACCION_REGISTRADO = 'fiscal_contingency_form.registered';

    /**
     * La ACCION de la auditoria: se ha impreso la hoja del talonario.
     */
    private const ACCION_IMPRESO = 'fiscal_contingency_form.printed';

    /**
     * La ACCION de la auditoria: se ha reimpreso la hoja del talonario.
     */
    private const ACCION_REIMPRESO = 'fiscal_contingency_form.reprinted';

    /**
     * La ACCION de la auditoria: se han remitido los PDF.
     */
    private const ACCION_REMITIDO = 'fiscal_contingency_form.pdf_remitted';

    /**
     * La ENTIDAD de la auditoria: el talonario.
     */
    private const ENTIDAD = 'fiscal_contingency_form';

    public function __construct(
        Connection $connection,
        private readonly ContingencyFormRenderer $renderer,
    ) {
        parent::__construct($connection);
    }

    /**
     * La PANTALLA de la contingencia: los talonarios de la tienda y lo que
     * hay que hacer con cada uno.
     *
     * EL CONTRATO de los props es el de
     * `resources/js/pages/fiscal/contingency.tsx`:
     *
     *  - `forms`: lista de `{ id, store_id, fiscal_profile_id, profile_code,
     *    profile_name, cause, cause_label, control_from, control_to,
     *    document_from, document_to, used_document_from, used_document_to,
     *    used_control_from, used_control_to, issued_at, registered_at,
     *    pdf_remitted_at, failed_issuances_at_open, status, prints }`.
     *  - `causes`: las ocho causas del conjunto cerrado, con su etiqueta.
     *  - `store`: la tienda donde se opera.
     *  - `evidence`: las emisiones que el canal electronico no pudo hacer.
     *  - `warnings`: lo que la pantalla tiene que decir y no esconde.
     */
    public function index(Request $request): InertiaResponse
    {
        try {
            $tienda = $this->tienda($request);
        } catch (DomainException $fallo) {
            abort(409, $this->mensajeDelDominio($fallo));
        } catch (RuntimeException $fallo) {
            abort(409, $fallo->getMessage());
        }

        return Inertia::render('fiscal/contingency', $this->payload((int) $tienda->id));
    }

    /**
     * La HOJA del talonario: el HTML que se ve y se imprime.
     *
     * Es el MISMO mecanismo que el Z y el del comprobante: una hoja con su
     * barra de herramientas y su `@media print`. Y no recalcula nada: la hoja
     * sale de la fila del talonario.
     */
    public function show(Request $request, int $form): Response
    {
        $this->formularioDeLaTienda($request, $form);

        $plantilla = ContingencyFormTemplate::fromForm($this->connection, $form);

        return response()->view('fiscal.contingency-form', [
            'html' => $this->renderer->render($plantilla),
            'denomination' => 'Contingency form',
            'formId' => $form,
            'storeName' => $plantilla->storeName,
        ]);
    }

    /**
     * ABRIR un talonario de contingencia.
     *
     * Lo que se declara es el rango que el talonario TRAE (el control y el
     * documento) y la causa tasada por la que se abre. El papel no se
     * numera aqui: el sistema no reparte los numeros del papel.
     */
    public function open(Request $request): JsonResponse
    {
        $error = $this->valida($request, [
            'cause' => ['required', Rule::enum(ContingencyCause::class)],
            'control_from' => ['required', 'integer', 'min:1'],
            'control_to' => ['required', 'integer', 'min:1'],
            'document_from' => ['required', 'integer', 'min:1'],
            'document_to' => ['required', 'integer', 'min:1'],
        ]);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        try {
            $contexto = $this->contexto($request);
            $tienda = $contexto->store();
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        try {
            $profileId = (new StoreFiscalProfileResolver($this->connection))
                ->resolve((int) $tienda->id, $contexto->businessDate()->format('Y-m-d'));

            if ($profileId === null) {
                throw new RuntimeException(
                    app(TranslationCatalog::class)->trans('fiscal.contingency.sin_regimen', [
                        'store' => (int) $tienda->id,
                    ])
                );
            }

            $datos = $request->all();

            $formId = (new ContingencyService($this->connection))->open(
                (int) $tienda->id,
                $profileId,
                ContingencyCause::from((string) $datos['cause']),
                (int) $datos['control_from'],
                (int) $datos['control_to'],
                (int) $datos['document_from'],
                (int) $datos['document_to'],
                $contexto->issuedAt(),
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            self::ACCION_ABIERTO,
            self::ENTIDAD,
            $formId,
            $this->contextoDelFormulario($formId),
            (int) $tienda->id,
        );

        return response()->json($this->fila($formId), 201);
    }

    /**
     * REGISTRAR los documentos fisicos usados en el talonario.
     *
     * Es lo que hace que el papel se pueda conciliar: sin el registro, la
     * remision no tiene contenido, y la remision es a D+1.
     */
    public function registrar(Request $request, int $form): JsonResponse
    {
        $error = $this->valida($request, [
            'document_from' => ['required', 'integer', 'min:1'],
            'document_to' => ['required', 'integer', 'min:1'],
            'control_from' => ['required', 'integer', 'min:1'],
            'control_to' => ['required', 'integer', 'min:1'],
        ]);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        $fila = $this->formularioDeLaTienda($request, $form);

        try {
            $datos = $request->all();

            (new ContingencyService($this->connection))->register(
                $form,
                now()->toDateTimeImmutable(),
                (int) $datos['document_from'],
                (int) $datos['document_to'],
                (int) $datos['control_from'],
                (int) $datos['control_to'],
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            self::ACCION_REGISTRADO,
            self::ENTIDAD,
            $form,
            $this->contextoDelFormulario($form),
            (int) $fila->store_id,
        );

        return response()->json($this->fila($form));
    }

    /**
     * REMITIR los PDF del talonario.
     *
     * Y LA REMISION ES UN HECHO: una remision repetida es una remision
     * duplicada, y el dominio la rechaza.
     */
    public function remitir(Request $request, int $form): JsonResponse
    {
        $fila = $this->formularioDeLaTienda($request, $form);

        try {
            (new ContingencyService($this->connection))->remitPdfs(
                $form,
                now()->toDateTimeImmutable(),
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        } catch (RuntimeException $fallo) {
            return $this->fallo($fallo);
        }

        $this->auditar(
            $request,
            self::ACCION_REMITIDO,
            self::ENTIDAD,
            $form,
            $this->contextoDelFormulario($form),
            (int) $fila->store_id,
        );

        return response()->json($this->fila($form));
    }

    /**
     * IMPRIMIR la hoja del talonario.
     *
     * Y REIMPRIMIR DEJA CONSTANCIA: la primera impresion no tiene motivo (no
     * es una reimpresion), pero a partir de la segunda el motivo es
     * OBLIGATORIO: la hoja del talonario es el documento de la conciliacion,
     * y sacarla otra vez tiene que decir por que.
     */
    public function imprimir(Request $request, int $form): JsonResponse
    {
        $error = $this->valida($request, [
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($error !== null) {
            return response()->json(['errorMsg' => $error], 422);
        }

        $fila = $this->formularioDeLaTienda($request, $form);

        $motivo = trim((string) ($request->input('reason') ?? ''));

        $anteriores = $this->impresionesAnteriores($form);

        $esReimpresion = $anteriores !== [];

        if ($esReimpresion && $motivo === '') {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('fiscal.contingency.reimpresion_motivo_requerido'),
            ], 422);
        }

        $this->auditar(
            $request,
            $esReimpresion ? self::ACCION_REIMPRESO : self::ACCION_IMPRESO,
            self::ENTIDAD,
            $form,
            array_merge($this->contextoDelFormulario($form), [
                'reason' => $motivo === '' ? null : $motivo,
                'reprints' => count($anteriores),
            ]),
            (int) $fila->store_id,
        );

        return response()->json([
            'form_id' => $form,
            'reprint' => $esReimpresion,
            'url' => route('fiscal.contingencia.papel', ['form' => $form]),
        ], 201);
    }

    /**
     * El CONTENIDO de la pantalla de contingencia.
     *
     * @return array<string, mixed>
     */
    private function payload(int $storeId): array
    {
        $filas = $this->connection->table('fiscal_contingency_forms')
            ->where('store_id', $storeId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $fila): array => $this->filaDesdeFila($fila))
            ->all();

        $fallidas = (int) $this->connection->table('sales')
            ->where('store_id', $storeId)
            ->where('status', 'fiscal_failed')
            ->count();

        $avisos = [];

        if ($fallidas === 0) {
            $avisos[] = 'The electronic channel has no failed issuance pending. '
                .'The paper is only for contingency: open a form only when the electronic '
                .'system cannot issue.';
        }

        $avisos[] = 'The transmission of the PDFs to the digital printer or to the tax '
            .'authority is not available in this version: the remittance is recorded and '
            .'the sheet is printed, but nothing leaves the system on its own.';

        return [
            'forms' => $filas,
            'causes' => $this->causes(),
            'store' => $this->propsDeTienda(Store::query()->findOrFail($storeId)),
            'evidence' => ['failed_issuances' => $fallidas],
            'warnings' => $avisos,
        ];
    }

    /**
     * LAS CAUSAS del conjunto cerrado, con su etiqueta.
     *
     * @return list<array{value: string, label: string}>
     */
    private function causes(): array
    {
        $causas = [];

        foreach (ContingencyCause::cases() as $causa) {
            $causas[] = [
                'value' => $causa->value,
                'label' => $causa->label(),
            ];
        }

        return $causas;
    }

    /**
     * UNA fila del talonario, con su contrato de props.
     *
     * @return array<string, mixed>
     */
    private function fila(int $formId): array
    {
        $fila = $this->connection->table('fiscal_contingency_forms')->where('id', $formId)->first();

        if ($fila === null) {
            return [];
        }

        return $this->filaDesdeFila($fila);
    }

    /**
     * UNA fila del talonario, con su perfil.
     *
     * @return array<string, mixed>
     */
    private function filaDesdeFila(object $fila): array
    {
        $perfil = $this->connection->table('fiscal_profiles')
            ->where('id', (int) $fila->fiscal_profile_id)
            ->first();

        $estado = ContingencyFormTemplate::estadoDeFila($fila);

        return [
            'id' => (int) $fila->id,
            'store_id' => (int) $fila->store_id,
            'fiscal_profile_id' => (int) $fila->fiscal_profile_id,
            'profile_code' => $perfil === null ? '' : (string) $perfil->code,
            'profile_name' => $perfil === null ? '' : (string) $perfil->name,
            'cause' => $fila->cause === null ? '' : (string) $fila->cause,
            'cause_label' => $this->etiquetaDeLaCausa($fila->cause),
            'control_from' => (int) $fila->control_from,
            'control_to' => (int) $fila->control_to,
            'document_from' => (int) $fila->document_from,
            'document_to' => (int) $fila->document_to,
            'used_document_from' => $fila->used_document_from === null ? null : (int) $fila->used_document_from,
            'used_document_to' => $fila->used_document_to === null ? null : (int) $fila->used_document_to,
            'used_control_from' => $fila->used_control_from === null ? null : (int) $fila->used_control_from,
            'used_control_to' => $fila->used_control_to === null ? null : (int) $fila->used_control_to,
            'issued_at' => $fila->issued_at === null ? null : (string) $fila->issued_at,
            'registered_at' => $fila->registered_at === null ? null : (string) $fila->registered_at,
            'pdf_remitted_at' => $fila->pdf_remitted_at === null ? null : (string) $fila->pdf_remitted_at,
            'failed_issuances_at_open' => $fila->failed_issuances_at_open === null
                ? null
                : (int) $fila->failed_issuances_at_open,
            'status' => $estado,
            // Las IMPRESIONES que ya tiene: a partir de la segunda, sacarla
            // otra vez es una REIMPRESION y pide su motivo.
            'prints' => count($this->impresionesAnteriores((int) $fila->id)),
        ];
    }

    /**
     * La ETIQUETA de la causa, si la hay.
     */
    private function etiquetaDeLaCausa(mixed $causa): string
    {
        if ($causa === null) {
            return '';
        }

        $caso = ContingencyCause::tryFrom((string) $causa);

        return $caso === null ? '' : $caso->label();
    }

    /**
     * El CONTEXTO de la auditoria de un talonario: lo que se declaro.
     *
     * @return array<string, mixed>
     */
    private function contextoDelFormulario(int $formId): array
    {
        $fila = $this->connection->table('fiscal_contingency_forms')->where('id', $formId)->first();

        if ($fila === null) {
            return [];
        }

        return [
            'store_id' => (int) $fila->store_id,
            'fiscal_profile_id' => (int) $fila->fiscal_profile_id,
            'cause' => $fila->cause === null ? null : (string) $fila->cause,
            'control_from' => (int) $fila->control_from,
            'control_to' => (int) $fila->control_to,
            'document_from' => (int) $fila->document_from,
            'document_to' => (int) $fila->document_to,
            'used_document_from' => $fila->used_document_from === null ? null : (int) $fila->used_document_from,
            'used_document_to' => $fila->used_document_to === null ? null : (int) $fila->used_document_to,
            'used_control_from' => $fila->used_control_from === null ? null : (int) $fila->used_control_from,
            'used_control_to' => $fila->used_control_to === null ? null : (int) $fila->used_control_to,
        ];
    }

    /**
     * El TABLERO que se puede ver: el de la tienda ACTIVA.
     *
     * Un talonario de otra tienda es un 404: no se le dice a un cajero que
     * ese papel existe.
     */
    private function formularioDeLaTienda(Request $request, int $formId): object
    {
        $fila = $this->connection->table('fiscal_contingency_forms')->where('id', $formId)->first();

        abort_if($fila === null, 404);

        try {
            $tienda = $this->tienda($request);
        } catch (DomainException $fallo) {
            abort(409, $this->mensajeDelDominio($fallo));
        } catch (RuntimeException $fallo) {
            abort(409, $fallo->getMessage());
        }

        abort_if(
            (int) $fila->store_id !== (int) $tienda->id,
            404,
            app(TranslationCatalog::class)->trans('fiscal.contingency.de_otra_tienda')
        );

        return $fila;
    }

    /**
     * LAS IMPRESIONES ANTERIORES de la hoja: lo que dice si esto es una
     * reimpresion.
     *
     * @return list<object>
     */
    private function impresionesAnteriores(int $formId): array
    {
        return $this->connection->table('audit_logs')
            ->where('entity_type', self::ENTIDAD)
            ->where('entity_id', $formId)
            ->whereIn('action', [self::ACCION_IMPRESO, self::ACCION_REIMPRESO])
            ->get()
            ->all();
    }

    /**
     * VALIDA la entrada de una escritura.
     *
     * REGLA que fija este metodo: *la FORMA la comprueba la costura y el
     * CONTENIDO el dominio*. Y el fallo es el del contrato: un 422 con
     * `{"errorMsg": "..."}`.
     *
     * @param  array<int, mixed>  $reglas
     * @return string|null El mensaje del error, o `null` si todo esta bien.
     */
    private function valida(Request $request, array $reglas): ?string
    {
        $validador = Validator::make($request->all(), $reglas);

        if ($validador->fails()) {
            return (string) $validador->errors()->first();
        }

        return null;
    }
}
