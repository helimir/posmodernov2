<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Un DESTINO de impresión: una impresora concreta en una tienda concreta.
 *
 * El perfil de impresora es DATO, no código (design D5): el destino declara
 * qué sabe hacer la impresora (codepágina, ancho, soporte de QR, límite del
 * payload del QR) y el servidor consulta esas capacidades antes de imprimir.
 *
 * El transporte `browser` no tiene endpoint: renderiza HTML/PDF desde el
 * MISMO modelo de plantilla. Los otros dos escriben bytes en un destino
 * físico, y el USB directo no es un destino admitido.
 */
class PrintTarget extends Model
{
    use HasFactory;

    /**
     * Los TRANSPORTES que escriben bytes en un destino FISICO.
     *
     * El transporte `browser` no esta: no tiene endpoint, porque el
     * navegador ES el destino, y el servidor lo que hace es renderizar el
     * HTML del mismo modelo de plantilla.
     */
    public const TRANSPORTES_FISICOS = ['lan_agent', 'server_socket'];

    protected $fillable = [
        'printer_id',
        'store_id',
        'name',
        'transport',
        'endpoint',
        'printer_profile',
        'char_per_line',
        'charset',
        'max_qr_payload_bytes',
        'supports_qr',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'printer_id' => 'integer',
            'store_id' => 'integer',
            'transport' => 'string',
            'endpoint' => 'string',
            'printer_profile' => 'string',
            'char_per_line' => 'integer',
            'charset' => 'string',
            'max_qr_payload_bytes' => 'integer',
            'supports_qr' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class, 'printer_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    /**
     * LAS CAPACIDADES del destino, leidas de la BASE.
     *
     * Y DE LA BASE, NO DEL MODELO EN MEMORIA: la configuracion del destino es
     * DATO CONGELADO (el `EscposRenderer` la lee de ahi, y no del modelo, que
     * pudo cambiar), y un modelo recien creado NO trae los valores por
     * defecto de las columnas. Un destino recien creado que "no declara" el
     * limite del QR no es un destino sin limite: es un destino con el
     * defecto.
     *
     * Y LAS DOS CAPACIDADES QUE EL TICKET NECESITA: si la impresora sabe
     * hacer QR, y cuanto cabe en el payload del QR.
     *
     * @return array{supports_qr: bool, max_qr_payload_bytes: int}
     *
     * @throws RuntimeException Si el destino no existe.
     */
    public static function capacidades(int $targetId): array
    {
        $fila = DB::table('print_targets')->where('id', $targetId)->first();

        if ($fila === null) {
            throw new RuntimeException("El destino de impresion {$targetId} no existe.");
        }

        return [
            // PostgreSQL devuelve el booleano como `bool`; se acepta tambien
            // la forma textual por si el driver cambia.
            'supports_qr' => in_array($fila->supports_qr, [true, 1, '1', 't', 'true'], true),
            'max_qr_payload_bytes' => (int) $fila->max_qr_payload_bytes,
        ];
    }
}
