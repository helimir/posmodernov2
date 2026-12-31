<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * EL CATALOGO de PLANTILLAS del SMS.
 *
 * Y QUE SIEMBRA, Y POR QUE:
 *
 *  - **LAS TRES PLANTILLAS** que el negocio usa: el AVISO DE LA FACTURA (el
 *    que el legacy mandaba con el saldo y el pago), el **CUMPLEANOS** de la
 *    persona (el que mandaba el `cron.php` de los cumpleaños) y el **MENSAJE DE
 *    CAMPANA** (el texto libre que se manda a un grupo).
 *
 * Y SU TEXTO va CON LA PLANTILLA y no en el catalogo de la i18n: el catalogo
 * de la i18n es el del OPERADOR (el idioma es del usuario), y el texto del
 * mensaje no lo lee el operador: lo lee el cliente de la tienda.
 *
 * Y LOS MARCADORES son `{{nombre}}`, los del legacy con la otra forma (los
 * del legacy eran `[customer_name]` ✗). Un marcador sin dato es un fallo, no
 * un texto a medias: el mensaje sale entero o no sale.
 *
 * Y LO QUE NO SE SIEMBRA: las plantillas de cada persona ✗ (un mensaje
 * personal no es una plantilla ✗) ni las de los demas gateways del legacy ✗
 * (Clickatell, Msg91, Mimsms, Onnorokomsms, ITS24 ✗): el texto no es del
 * transporte ✗.
 *
 * Es IDEMPOTENTE: el `upsert` se apoya en la restriccion unica del
 * `tag_name`.
 */
class MessageTemplateSeeder extends Seeder
{
    /**
     * Siembra el catalogo de plantillas.
     */
    public function run(): void
    {
        $now = now();

        DB::table('message_templates')->upsert([
            [
                'type' => 'invoice',
                'tag_name' => 'invoice_reminder',
                'body' => 'Estimado {{customer_name}}: le recordamos que su factura esta pendiente. '
                    .'Importe pendiente: {{payable_amount}}. Si ya la pago, disregard este mensaje.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'type' => 'birthday',
                'tag_name' => 'birthday_greeting',
                'body' => 'Feliz cumpleanos, {{customer_name}}! Le desea un dia muy feliz la tienda.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'type' => 'campaign',
                'tag_name' => 'campaign_message',
                'body' => '{{customer_name}}: {{campaign_body}}',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['tag_name'], ['type', 'body', 'updated_at']);
    }
}
