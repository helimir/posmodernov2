<?php

namespace App\Domain\Fiscal;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\Enums\ContingencyCause;
use App\Support\Format\NumberFormats;
use App\Support\Format\StoreNumberFormats;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * El modelo de plantilla del talonario de contingencia.
 *
 * Es el MISMO modelo que usan el comprobante y el Z: el dominio decide QUE se
 * imprime, y cada renderer decide COMO. El talonario de contingencia es UN
 * DOCUMENTO MAS de la casa: se imprime en papel con el mismo mecanismo, y su
 * contenido es lo que la fila del talonario declara.
 *
 * Y LO QUE ESTE MODELO DICE, Y POR QUE:
 *
 *  - LA CAUSA: por que se abrio el talonario. Es el conjunto cerrado de las
 *    ocho causales tasadas, y su ETIQUETA la trae el enum: el papel dice la
 *    causa en palabras y la fila la dice en el valor.
 *  - EL RANGO DECLARADO: el que trae el talonario (control y documento).
 *  - EL RANGO USADO: el de los documentos fisicos que se emitieron en el.
 *    Y mientras todavia no se ha registrado, no hay rango usado: y un papel
 *    sin rango usado no dice que se uso nada.
 *  - LA DESIGNACION DEL DOCUMENTO: la palabra que precede al numero del
 *    documento en el papel. La declara el PERFIL (`fiscal_profile_fields`), no
 *    el codigo: es un literal de la providencia, y un literal en el dominio
 *    seria un fork por pais.
 *
 * Y SUS FRASES SON DIAGNOSTICOS DE OPERADOR: esta plantilla IMPRIME el
 * documento (sus tokens son DATOS DEL PERFIL, no copy de la aplicacion), y su
 * fallo no lo ve ninguna pantalla: lo ve el operador en la consola o en el
 * log. Por eso su frase viaja en el `detail` del codigo, que es texto libre,
 * y no en el catalogo. El CRITERIO es el de QUIEN LEE EL TEXTO: una frase que
 * una persona puede leer en una pantalla es copy; una frase que solo ve el
 * operador en la consola o en el log es un diagnostico.
 *
 * @frases diagnostico
 */
final readonly class ContingencyFormTemplate
{
    /**
     * @param  int  $controlFrom  Primer Numero de Control que trae el talonario.
     * @param  int  $controlTo  Ultimo Numero de Control que trae el talonario.
     * @param  int  $documentFrom  Primer documento que trae el talonario.
     * @param  int  $documentTo  Ultimo documento que trae el talonario.
     * @param  int|null  $usedDocumentFrom  Primer documento fisico usado.
     * @param  int|null  $usedDocumentTo  Ultimo documento fisico usado.
     * @param  int|null  $usedControlFrom  Primer Numero de Control usado.
     * @param  int|null  $usedControlTo  Ultimo Numero de Control usado.
     * @param  int|null  $failedIssuancesAtOpen  Las emisiones fallidas que el
     *                                           sistema vio al abrirlo.
     */
    public function __construct(
        public string $storeName,
        public string $profileCode,
        public string $profileName,
        public string $cause,
        public string $causeLabel,
        public int $controlFrom,
        public int $controlTo,
        public int $documentFrom,
        public int $documentTo,
        public ?int $usedDocumentFrom,
        public ?int $usedDocumentTo,
        public ?int $usedControlFrom,
        public ?int $usedControlTo,
        public DateTimeImmutable $issuedAt,
        public ?DateTimeImmutable $registeredAt,
        public ?DateTimeImmutable $pdfRemittedAt,
        public ?string $documentDesignation,
        public ?int $failedIssuancesAtOpen,
        public NumberFormats $formats = new NumberFormats(
            NumberFormats::FALLBACK_DATE,
            NumberFormats::FALLBACK_TIME,
            true,
        ),
    ) {}

    /**
     * Arma el modelo desde la fila del talonario.
     */
    public static function fromForm(Connection $connection, int $formId): self
    {
        $form = $connection->table('fiscal_contingency_forms')->where('id', $formId)->first();

        if ($form === null) {
            throw new DomainException(DomainErrorCode::FISCAL_DIAGNOSTICO_TALONARIO_INEXISTENTE, [
                'detail' => "El talonario de contingencia {$formId} no existe.",
            ]);
        }

        $storeName = $connection->table('stores')
            ->where('id', (int) $form->store_id)
            ->value('name');

        $profile = $connection->table('fiscal_profiles')
            ->where('id', (int) $form->fiscal_profile_id)
            ->first();

        if ($profile === null) {
            throw new DomainException(DomainErrorCode::FISCAL_DIAGNOSTICO_PERFIL_DEL_TALONARIO_INEXISTENTE, [
                'detail' => "El perfil fiscal {$form->fiscal_profile_id} del talonario {$formId} no existe.",
            ]);
        }

        $cause = $form->cause === null ? null : ContingencyCause::tryFrom((string) $form->cause);

        return new self(
            storeName: $storeName === null ? '' : (string) $storeName,
            profileCode: (string) $profile->code,
            profileName: (string) $profile->name,
            cause: $cause === null ? '' : $cause->value,
            causeLabel: $cause === null ? '' : $cause->label(),
            controlFrom: (int) $form->control_from,
            controlTo: (int) $form->control_to,
            documentFrom: (int) $form->document_from,
            documentTo: (int) $form->document_to,
            usedDocumentFrom: $form->used_document_from === null ? null : (int) $form->used_document_from,
            usedDocumentTo: $form->used_document_to === null ? null : (int) $form->used_document_to,
            usedControlFrom: $form->used_control_from === null ? null : (int) $form->used_control_from,
            usedControlTo: $form->used_control_to === null ? null : (int) $form->used_control_to,
            issuedAt: new DateTimeImmutable((string) $form->issued_at),
            registeredAt: $form->registered_at === null
                ? null
                : new DateTimeImmutable((string) $form->registered_at),
            pdfRemittedAt: $form->pdf_remitted_at === null
                ? null
                : new DateTimeImmutable((string) $form->pdf_remitted_at),
            documentDesignation: self::token($connection, (int) $form->fiscal_profile_id),
            failedIssuancesAtOpen: $form->failed_issuances_at_open === null
                ? null
                : (int) $form->failed_issuances_at_open,
            // Los FORMATOS: los del PAIS de la tienda. El renderer los lee
            // de aqui, y no los escribe: el formato es un DATO.
            formats: (new StoreNumberFormats($connection))->forStore((int) $form->store_id),
        );
    }

    /**
     * EL ESTADO del talonario: donde esta en su ciclo.
     *
     * Son TRES, y van en este orden: se abre, se registran los documentos
     * fisicos, y se remiten los PDF. Un talonario reminds es un talonario
     * cerrado, y no se vuelve a abrir.
     */
    public function status(): string
    {
        return self::estadoDeFila((object) [
            'pdf_remitted_at' => $this->pdfRemittedAt,
            'registered_at' => $this->registeredAt,
        ]);
    }

    /**
     * EL ESTADO de una FILA del talonario.
     *
     * Es el MISMO criterio que el del modelo, y vive aqui para que la
     * pantalla y el papel no lo calculen cada uno por su cuenta: dos copias
     * de una regla divergen, y un talonario que aparece abierto en una parte
     * y cerrado en otra no se puede defender.
     */
    public static function estadoDeFila(object $fila): string
    {
        if ($fila->pdf_remitted_at !== null) {
            return 'remitted';
        }

        if ($fila->registered_at !== null) {
            return 'registered';
        }

        return 'open';
    }

    /**
     * Un token del catalogo del perfil fiscal.
     */
    private static function token(Connection $connection, int $fiscalProfileId): ?string
    {
        $value = $connection->table('fiscal_profile_fields')
            ->where('fiscal_profile_id', $fiscalProfileId)
            ->where('key', 'contingency_document_designation')
            ->value('value');

        return $value === null ? null : (string) $value;
    }
}
