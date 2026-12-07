<?php

namespace App\Domain\GiftCard;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Models\GiftCardCampaign;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * La CAMPANA de tarjetas de regalo: el lote declarado, las tarjetas que emite
 * y el que se sigue.
 *
 * REGLA que fija esta clase: *una campana es un LOTE DECLARADO*. La tienda
 * declara su nombre, cuantas tarjetas, el saldo que concede cada una, la
 * caducidad y la categoria donde se carga su promocion; y la campana EMITE las
 * tarjetas (un codigo por tarjeta, en el libro de cada una, como `issued`).
 *
 * Y EMITIR NO ES VENDER: al emitir no entra dinero y no nace ningun pasivo. La
 * tarjeta nace con lo pagado a cero y su `value` a cero, y su estado dice que
 * todavia no se vendio. La promesa de la tienda empieza cuando la tarjeta se
 * vende, y el pasivo nace con ella.
 *
 * Y VENDER UNA TARJETA DE CAMPANA ES LA VENTA DE LA F3-34: el efectivo entra,
 * la promocion es un GASTO y el pasivo nace. Lo que cambia es de donde sale el
 * valor que concede la tarjeta (la campana) y donde se carga su promocion (la
 * categoria que DECLARA la campana): dos campanas cargan su promocion en
 * cuentas distintas, y por eso la categoria global no es la de todas.
 *
 * Y LA CAMPANA SE SIGUE con SUMAS del libro de sus tarjetas: cuantas se
 * vendieron, cuanto dinero entro, cuanta promocion costo y cuantas quedan. Y
 * NO CON UN CONTADOR: un contador guardado en la cabecera se desincroniza del
 * libro, y el libro es la verdad.
 *
 * Y SUS FRASES SON COPY: las ve la persona en la pantalla de las campanas
 * (una campana sin nombre, una caducidad que ya paso, una categoria que no
 * dice donde se carga).
 *
 * @frases copy
 */
final readonly class GiftCardCampaignService
{
    /**
     * Las TARJETAS que trae cada pagina de la ficha de una campana.
     */
    private const POR_PAGINA = 50;

    public function __construct(private Connection $connection) {}

    /**
     * DECLARA una campana y EMITE sus tarjetas.
     *
     * REGLA que fija este metodo: *declarar una campana es emitir su lote*.
     * La campana nace con sus tarjetas, cada una con su numero y su
     * movimiento `issued` en el libro, y las dos cosas en la misma
     * transaccion: una campana sin tarjetas no es una campana, y una campana
     * con la mitad de las tarjetas tampoco.
     *
     * Y AL EMITIR NO ENTRA DINERO: el dinero entra cuando la tarjeta se
     * vende, y por eso aqui no hace falta ni la caja abierta ni el pasivo.
     *
     * @return array<string, mixed> La campana con sus codigos.
     *
     * @throws DomainException Cuando lo declarado no vale: el nombre vacio, la
     *                         caducidad invalida, el saldo no positivo, la
     *                         categoria que no existe o que no dice donde se
     *                         carga.
     */
    public function declare(GiftCardCampaignInput $input): array
    {
        $nombre = trim($input->name);

        if ($nombre === '') {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CAMPANA_SIN_NOMBRE, []);
        }

        if ($input->cardCount < 1) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CAMPANA_SIN_TARJETAS, []);
        }

        $granted = $this->importePositivo($input->grantedAmount);

        $expiry = $this->caducidadValida($input->expiresAt, $input->businessDate);

        $categoria = $this->categoriaDePromocion($input->promotionCategoryId);

        return $this->connection->transaction(function () use ($input, $nombre, $granted, $expiry, $categoria): array {
            $campaignId = (int) $this->connection->table('gift_card_campaigns')->insertGetId([
                'store_id' => $input->storeId,
                'name' => $nombre,
                'card_count' => $input->cardCount,
                'granted_amount' => (string) $granted,
                'expires_at' => $expiry,
                'promotion_expense_category_id' => (int) $categoria['id'],
                'created_by' => $input->actorId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Y LAS TARJETAS: una por codigo, con su movimiento `issued` en el
            // libro de cada una.
            $tarjetas = new GiftCardService($this->connection);

            $codigos = [];

            for ($emitida = 0; $emitida < $input->cardCount; $emitida++) {
                $tarjeta = $tarjetas->issue(new GiftCardIssueInput(
                    storeId: $input->storeId,
                    campaignId: $campaignId,
                    expiresAt: $expiry,
                    businessDate: $input->businessDate,
                    issuedAt: $input->issuedAt,
                    actorId: $input->actorId,
                ));

                $codigos[] = (string) $tarjeta['card_no'];
            }

            return [
                'id' => $campaignId,
                'name' => $nombre,
                'card_count' => $input->cardCount,
                'granted_amount' => (string) $granted,
                'expires_at' => $expiry,
                'promotion_category' => $categoria,
                'codes' => $codigos,
            ];
        });
    }

    /**
     * VENDE una tarjeta de una campana.
     *
     * REGLA que fija este metodo: *vender una tarjeta de campana es la venta
     * de la F3-34*. Y EL VALOR QUE CONCEDE lo dice la campana, y la CATEGORIA
     * donde se carga la promocion tambien: el que cobra solo dice lo que
     * paga el cliente.
     *
     * @return array<string, mixed> El resumen de la tarjeta vendida.
     *
     * @throws DomainException Cuando la tarjeta no existe, no es de ninguna
     *                         campana, su campana no existe, ya se vendio o
     *                         los importes no valen.
     */
    public function sell(GiftCardCampaignSellInput $input): array
    {
        $tarjeta = $this->tarjetaDeLaTienda($input->storeId, $input->cardNo);

        if ($tarjeta === null) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_INEXISTENTE, [
                'card' => $input->cardNo,
            ]);
        }

        if ($tarjeta->campaign_id === null) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_SIN_CAMPANA, [
                'card' => $input->cardNo,
            ]);
        }

        $campana = $this->campanaDeLaTienda($input->storeId, (int) $tarjeta->campaign_id);

        if ($campana === null) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CAMPANA_INEXISTENTE, [
                'campaign' => (int) $tarjeta->campaign_id,
            ]);
        }

        return (new GiftCardService($this->connection))->sellIssued(new GiftCardSellIssuedInput(
            storeId: $input->storeId,
            cardNo: $input->cardNo,
            paidAmount: $input->paidAmount,
            // EL VALOR QUE CONCEDE lo declara la campana.
            grantedAmount: (string) $campana->granted_amount,
            // Y LA CATEGORIA de la promocion, tambien.
            promotionCategoryCode: (string) $campana->promotion_category_code,
            businessDate: $input->businessDate,
            issuedAt: $input->issuedAt,
            accounts: $input->accounts,
            actorId: $input->actorId,
        ));
    }

    /**
     * COMO VA LA CAMPANA: cuantas se vendieron, cuanto dinero entro, cuanta
     * promocion costo y cuantas quedan.
     *
     * Y LAS CIFRAS SON SUMAS DEL LIBRO de sus tarjetas: lo pagado es lo que se
     * ha cobrado por ellas y la promocion es lo que ha costado, y las dos se
     * leen de los movimientos, no de un contador.
     *
     * @return array{cards: int, sold: int, pending: int, money_in: string, promotion: string}
     */
    public function progress(int $campaignId): array
    {
        $progresos = $this->progresos([$campaignId]);

        return $progresos[$campaignId] ?? [
            'cards' => 0,
            'sold' => 0,
            'pending' => 0,
            'money_in' => '0.0000',
            'promotion' => '0.0000',
        ];
    }

    /**
     * Las CAMPANAS de la tienda, con su seguimiento.
     *
     * @return list<array<string, mixed>>
     */
    public function campaigns(): array
    {
        $campanas = GiftCardCampaign::query()
            ->with('promotionCategory:id,code,name,account_code')
            ->orderByDesc('id')
            ->get();

        $progresos = $this->progresos($campanas->pluck('id')->map('intval')->all());

        $filas = [];

        foreach ($campanas as $campana) {
            $filas[] = $this->resumen($campana, $progresos[(int) $campana->id] ?? null);
        }

        return $filas;
    }

    /**
     * La CAMPANA, con su seguimiento.
     *
     * Y UNA CAMPANA DE OTRA TIENDA NO EXISTE: el alcance es el del rol, y el
     * que pregunta no tiene por que saber que existe.
     *
     * @return array<string, mixed>|null
     */
    public function campaign(int $campaignId): ?array
    {
        $campana = GiftCardCampaign::query()
            ->with('promotionCategory:id,code,name,account_code')
            ->find($campaignId);

        if ($campana === null) {
            return null;
        }

        return $this->resumen($campana, $this->progress((int) $campana->id));
    }

    /**
     * Las TARJETAS de una campana, con su saldo DERIVADO.
     *
     * @return list<array<string, mixed>>
     */
    public function cardsOf(int $campaignId, int $page = 1, int $perPage = self::POR_PAGINA): array
    {
        $pagina = max(1, $page);
        $porPagina = max(1, min($perPage, 500));

        $filas = $this->connection->table('gift_cards')
            ->where('campaign_id', $campaignId)
            ->orderBy('id')
            ->forPage($pagina, $porPagina)
            ->get();

        $tarjetas = [];

        foreach ($filas as $fila) {
            $tarjetas[] = [
                'id' => (int) $fila->id,
                'card_no' => (string) $fila->card_no,
                'status' => (string) $fila->status,
                'value' => $this->escala($fila->value),
                'balance' => $this->saldoDe((int) $fila->id),
                'paid_amount' => $this->pagadoDe((int) $fila->id),
                'promotion_amount' => $this->promocionDe((int) $fila->id),
                'expires_at' => $fila->expires_at === null ? null : (string) $fila->expires_at,
            ];
        }

        return $tarjetas;
    }

    /**
     * CUANTAS TARJETAS TIENE una campana: el conteo REAL, no el declarado.
     */
    public function cardCount(int $campaignId): int
    {
        return (int) $this->connection->table('gift_cards')
            ->where('campaign_id', $campaignId)
            ->count();
    }

    /**
     * Los CODIGOS de una campana: la hoja que se imprime.
     *
     * Y POR QUE TODAS Y NO UNA PAGINA: la hoja se corta, y una hoja a medias
     * es una campana a medias.
     *
     * @return list<string>
     */
    public function codesOf(int $campaignId): array
    {
        return $this->connection->table('gift_cards')
            ->where('campaign_id', $campaignId)
            ->orderBy('id')
            ->pluck('card_no')
            ->map(static fn ($codigo): string => (string) $codigo)
            ->all();
    }

    /**
     * El SEGUIMIENTO de varias campanas, de una vez.
     *
     * Y POR QUE DE UNA VEZ: la lista de campanas lee el libro de todas sus
     * tarjetas, y una consulta por campana es una consulta por campana.
     *
     * @param  list<int>  $campaignIds
     * @return array<int, array{cards: int, sold: int, pending: int, money_in: string, promotion: string}>
     */
    private function progresos(array $campaignIds): array
    {
        $progresos = [];

        foreach ($campaignIds as $campaignId) {
            $progresos[$campaignId] = [
                'cards' => 0,
                'sold' => 0,
                'pending' => 0,
                'money_in' => '0.0000',
                'promotion' => '0.0000',
            ];
        }

        if ($campaignIds === []) {
            return $progresos;
        }

        // LAS SUMAS DEL LIBRO de las tarjetas de cada campana.
        $sumas = $this->connection->table('gift_card_ledger_entries')
            ->join('gift_cards', 'gift_cards.id', '=', 'gift_card_ledger_entries.gift_card_id')
            ->whereIn('gift_cards.campaign_id', $campaignIds)
            ->groupBy('gift_cards.campaign_id')
            ->selectRaw(
                'gift_cards.campaign_id as campana, '
                .'SUM(gift_card_ledger_entries.paid_amount) as pagado, '
                .'SUM(gift_card_ledger_entries.promotion_amount) as promocion, '
                ."COUNT(DISTINCT gift_card_ledger_entries.gift_card_id) FILTER (WHERE gift_card_ledger_entries.type = 'sold') as vendidas"
            )
            ->get();

        foreach ($sumas as $fila) {
            $id = (int) $fila->campana;

            if (! isset($progresos[$id])) {
                continue;
            }

            $progresos[$id]['money_in'] = $this->escala($fila->pagado ?? '0');
            $progresos[$id]['promotion'] = $this->escala($fila->promocion ?? '0');
            $progresos[$id]['sold'] = (int) $fila->vendidas;
        }

        // Y CUANTAS TARJETAS TIENE cada una: el conteo real.
        $tarjetas = $this->connection->table('gift_cards')
            ->whereIn('campaign_id', $campaignIds)
            ->groupBy('campaign_id')
            ->selectRaw('campaign_id as campana, COUNT(*) as tarjetas')
            ->get();

        foreach ($tarjetas as $fila) {
            $id = (int) $fila->campana;

            if (! isset($progresos[$id])) {
                continue;
            }

            $progresos[$id]['cards'] = (int) $fila->tarjetas;
            $progresos[$id]['pending'] = $progresos[$id]['cards'] - $progresos[$id]['sold'];
        }

        return $progresos;
    }

    /**
     * El RESUMEN de una campana: lo que la pantalla necesita.
     *
     * @param  array<string, mixed>|null  $progreso
     * @return array<string, mixed>
     */
    private function resumen(GiftCardCampaign $campana, ?array $progreso): array
    {
        $progreso ??= [
            'cards' => 0,
            'sold' => 0,
            'pending' => 0,
            'money_in' => '0.0000',
            'promotion' => '0.0000',
        ];

        return [
            'id' => (int) $campana->id,
            'store_id' => (int) $campana->store_id,
            'name' => (string) $campana->name,
            'card_count' => (int) $campana->card_count,
            'granted_amount' => $this->escala($campana->granted_amount),
            'expires_at' => $campana->expires_at === null ? null : $campana->expires_at->format('Y-m-d'),
            'promotion_category' => [
                'id' => (int) $campana->promotion_expense_category_id,
                'code' => (string) ($campana->promotionCategory?->code ?? ''),
                'name' => (string) ($campana->promotionCategory?->name ?? ''),
            ],
            'cards' => (int) $progreso['cards'],
            'sold' => (int) $progreso['sold'],
            'pending' => (int) $progreso['pending'],
            'money_in' => (string) $progreso['money_in'],
            'promotion' => (string) $progreso['promotion'],
            'created_at' => $campana->created_at === null ? null : $campana->created_at->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * La CATEGORIA donde se carga la promocion de la campana.
     *
     * Y POR QUE TIENE QUE EXISTIR Y DECIR DONDE SE CARGA: es la cuenta en la
     * que se carga un gasto, y esa cuenta la decide el negocio. Una campana
     * que declara una categoria que no dice donde se carga, es una campana
     * cuya promocion no tiene donde ir.
     *
     * @return array{id: int, code: string, name: string}
     *
     * @throws DomainException Cuando la categoria no existe o no tiene cuenta.
     */
    private function categoriaDePromocion(int $categoryId): array
    {
        $categoria = $this->connection->table('expense_categories')
            ->where('id', $categoryId)
            ->first();

        if ($categoria === null) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CAMPANA_CATEGORIA_INVALIDA, [
                'category' => (string) $categoryId,
            ]);
        }

        $cuenta = trim((string) ($categoria->account_code ?? ''));

        if ($cuenta === '') {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CAMPANA_CATEGORIA_INVALIDA, [
                'category' => (string) $categoria->code,
            ]);
        }

        return [
            'id' => (int) $categoria->id,
            'code' => (string) $categoria->code,
            'name' => (string) $categoria->name,
        ];
    }

    /**
     * La TARJETA de una tienda, por su numero.
     */
    private function tarjetaDeLaTienda(int $storeId, string $cardNo): ?object
    {
        return $this->connection->table('gift_cards')
            ->where('card_no', GiftCardNumber::normalize($cardNo))
            ->where('store_id', $storeId)
            ->first();
    }

    /**
     * La CAMPANA de una tienda, con su categoria de promocion.
     */
    private function campanaDeLaTienda(int $storeId, int $campaignId): ?object
    {
        return $this->connection->table('gift_card_campaigns')
            ->join('expense_categories', 'expense_categories.id', '=', 'gift_card_campaigns.promotion_expense_category_id')
            ->where('gift_card_campaigns.id', $campaignId)
            ->where('gift_card_campaigns.store_id', $storeId)
            ->first([
                'gift_card_campaigns.id',
                'gift_card_campaigns.granted_amount',
                'expense_categories.code as promotion_category_code',
            ]);
    }

    /**
     * El SALDO DERIVADO de una tarjeta: la suma de sus movimientos.
     */
    private function saldoDe(int $giftCardId): string
    {
        $suma = $this->connection->table('gift_card_ledger_entries')
            ->where('gift_card_id', $giftCardId)
            ->sum('amount');

        return $this->escala($suma ?? '0');
    }

    /**
     * Lo PAGADO por una tarjeta: la suma de lo pagado en sus movimientos.
     */
    private function pagadoDe(int $giftCardId): string
    {
        $suma = $this->connection->table('gift_card_ledger_entries')
            ->where('gift_card_id', $giftCardId)
            ->sum('paid_amount');

        return $this->escala($suma ?? '0');
    }

    /**
     * La PROMOCION de una tarjeta: la suma de las promociones de sus
     * movimientos.
     */
    private function promocionDe(int $giftCardId): string
    {
        $suma = $this->connection->table('gift_card_ledger_entries')
            ->where('gift_card_id', $giftCardId)
            ->sum('promotion_amount');

        return $this->escala($suma ?? '0');
    }

    /**
     * La CADUCIDAD: una fecha, y no antes del dia de la TIENDA.
     *
     * Y EL DIA QUE MANDA es el de la tienda (el de negocio), no el del
     * servidor: una caducidad se mide con el reloj del negocio.
     *
     * @throws DomainException Cuando la caducidad no es una fecha o ya paso.
     */
    private function caducidadValida(?string $expiresAt, DateTimeImmutable $businessDate): ?string
    {
        if ($expiresAt === null || trim($expiresAt) === '') {
            return null;
        }

        $fecha = trim($expiresAt);

        $valida = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);

        if ($valida === false || $valida->format('Y-m-d') !== $fecha) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CAMPANA_CADUCIDAD_INVALIDA, [
                'expires_at' => $fecha,
            ]);
        }

        if ($fecha < $businessDate->format('Y-m-d')) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CAMPANA_CADUCIDAD_INVALIDA, [
                'expires_at' => $fecha,
            ]);
        }

        return $fecha;
    }

    /**
     * Un IMPORTE POSITIVO, como texto decimal.
     *
     * @throws DomainException Cuando el importe no es positivo.
     */
    private function importePositivo(mixed $value): BigDecimal
    {
        $importe = BigDecimal::of((string) $value);

        if ($importe->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw new DomainException(DomainErrorCode::GIFT_CARD_CAMPANA_SALDO_NO_POSITIVO, [
                'amount' => (string) $importe,
            ]);
        }

        return $importe->toScale(4, RoundingMode::HALF_UP);
    }

    /**
     * Normaliza un importe a la escala de la columna.
     */
    private function escala(mixed $value): string
    {
        return (string) BigDecimal::of((string) $value)
            ->toScale(4, RoundingMode::HALF_UP);
    }
}
