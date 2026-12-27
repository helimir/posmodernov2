<?php

namespace App\Domain\Enrollment;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * LAS SOLICITUDES DE ALTA: la persona PIDE entrar y un administrador DECIDE.
 *
 * REGLA que fija esta clase: *el registro publico NO crea personas: crea una
 * SOLICITUD que espera*. Una solicitud son DOS COSAS (un nombre y un correo) y
 * el resto lo pone el administrador: el rol, el ambito de tiendas y las
 * credenciales. Una persona sin rol no puede hacer nada (los permisos vienen
 * del rol) y una persona sin ambito no puede cobrar en ninguna parte, asi que
 * instalar a alguien sin las tres piezas es instalar a alguien que no puede
 * operar.
 *
 * Y POR QUE SON FILAS Y NO COLUMNAS DE `users`: *una solicitud se APRUEBA o se
 * RECHAZA, y las dos son hechos*. Con tres columnas en `users` solo se
 * guardaria el ultimo, y el rechazo se perderia. Una peticion que se pierde
 * es una peticion que nadie puede defender despues.
 *
 * Y EL CORREO ES LA IDENTIDAD DE LA PERSONA: no se pide dos veces (ni entre
 * solicitudes pendientes ni contra una persona que ya existe), y se compara
 * SIN DISTINGUIR MAYUSCULAS, porque `Juan@X.com` y `juan@x.com` son el mismo
 * correo y dos solicitudes de el serian la misma persona pidiendo dos veces.
 * Y UNA SOLICITUD YA DECIDIDA LIBERA EL CORREO: lo que se bloquea es la
 * peticion que AUN ESPERA y la persona que YA ESTA DENTRO, no la persona que
 * una vez pregunto.
 *
 * Y UNA APROBACION ES UN HECHO QUE SE ESCRIBE UNA VEZ: la escritura lleva el
 * estado, asi que dos aprobaciones a la vez no pueden pasar las dos, y una
 * solicitud que ya se aprobo (o se rechazo) no se vuelve a decidir.
 *
 * Y LA CADUCIDAD la declara el DOMINIO, no el borde: una solicitud que nadie
 * atiende en un plazo no espera nada, y una solicitud vencida no se aprueba.
 * Y LA CIERRA EL TIEMPO: el trabajo programado la cierra, y la cierra SIN
 * AUTOR, porque no fue una persona quien la rechazo.
 *
 * @frases copy
 */
final readonly class EnrollmentRequests
{
    /**
     * Los DIAS que una solicitud espera una decision.
     *
     * Y LA REGLA es la del negocio: un administrador mira la cola cuando
     * puede, y treinta dias es tiempo de sobra para que mire la cola. Pasado
     * ese plazo, la solicitud ya no espera a nadie.
     */
    public const DIAS_PARA_APROBAR = 30;

    /**
     * El TOPE del NOMBRE: el de la columna (`string(255)`).
     */
    private const NOMBRE_MAXIMO = 255;

    /**
     * El TOPE del CORREO: el de la columna (`string(255)`).
     */
    private const CORREO_MAXIMO = 255;

    public function __construct(private Connection $connection) {}

    /**
     * REGISTRA una solicitud de alta: su nombre y su correo.
     *
     * Y SOLO ESO: la solicitud no trae rol, ni ambito, ni contrasena. Los
     * pone el administrador al aprobar, y la contrasena no se guarda aqui
     * porque esta tabla la escribe una puerta SIN SESION.
     *
     * @throws DomainException Cuando el nombre esta vacio, el correo no es un
     *                         correo, o el correo ya esta en uso (por una
     *                         solicitud PENDIENTE o por una persona que ya
     *                         existe).
     */
    public function create(string $name, string $email): int
    {
        $nombre = $this->nombre($name);
        $correo = $this->correo($email);

        // EL CORREO ES UNO: una solicitud con el correo de una persona que ya
        // esta dentro es una solicitud de una persona que ya esta dentro.
        if ($this->correoEnUso($correo)) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_EMAIL_TAKEN, ['email' => $correo]);
        }

        return (int) $this->connection->table('enrollment_requests')->insertGetId([
            'name' => $nombre,
            'email' => $correo,
            'status' => EnrollmentRequestStatus::Pending->value,
            'expires_at' => now()->addDays(self::DIAS_PARA_APROBAR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * LA COLA de las solicitudes PENDIENTES: las que esperan una decision.
     *
     * Y SOLO LAS PENDIENTES, y solo las que NO CADUCARON: una solicitud
     * vencida no se puede aprobar, asi que no esta en la mesa de trabajo de
     * quien puede aprobar.
     *
     * @return list<array{id: int, name: string, email: string, status: string, requested_at: string, expires_at: string}>
     */
    public function pending(): array
    {
        $filas = $this->connection->table('enrollment_requests')
            ->where('status', EnrollmentRequestStatus::Pending->value)
            ->where('expires_at', '>', now())
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'status', 'created_at', 'expires_at']);

        $cola = [];

        foreach ($filas as $fila) {
            $cola[] = [
                'id' => (int) $fila->id,
                'name' => (string) $fila->name,
                'email' => (string) $fila->email,
                'status' => (string) $fila->status,
                'requested_at' => $this->instante($fila->created_at),
                'expires_at' => $this->instante($fila->expires_at),
            ];
        }

        return $cola;
    }

    /**
     * UNA solicitud, tal como la ve quien la va a aprobar.
     *
     * @return array{id: int, name: string, email: string, status: string}
     *
     * @throws DomainException Cuando la solicitud no existe.
     */
    public function find(int $id): array
    {
        $fila = $this->connection->table('enrollment_requests')->where('id', $id)->first();

        if ($fila === null) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_REQUEST_NOT_FOUND, ['id' => $id]);
        }

        return [
            'id' => (int) $fila->id,
            'name' => (string) $fila->name,
            'email' => (string) $fila->email,
            'status' => (string) $fila->status,
        ];
    }

    /**
     * APRUEBA una solicitud: instala a la persona y cierra la peticion.
     *
     * Y LOS DATOS DE LA DECISION se guardan CON la solicitud: quien la
     * aprobo, cuando, que persona se instalo, con que rol y con que ambito.
     * La solicitud es el HECHO, y un hecho que no dice con que credenciales
     * se aprobo no se puede defender despues.
     *
     * Y NO SE APRUEBA SIN ROL NI SIN AMBITO: una persona sin rol no puede
     * hacer nada, y una persona sin ambito no puede cobrar en ninguna parte.
     *
     * @param  list<int>  $storeIds  El ambito de tiendas con el que se
     *                               instala a la persona.
     *
     * @throws DomainException Cuando la solicitud no existe, ya se decidio,
     *                         caduco, o la aprobacion va sin rol o sin ambito.
     */
    public function approve(
        int $id,
        int $userId,
        ?int $roleId,
        array $storeIds,
        ?int $decidedBy,
    ): void {
        $fila = $this->decisionable($id);

        // SIN ROL: una persona sin rol no puede hacer nada.
        if ($roleId === null) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_WITHOUT_ROLE, ['id' => $id]);
        }

        // SIN AMBITO: una persona sin ambito no puede cobrar en ninguna parte.
        if ($storeIds === []) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_WITHOUT_SCOPE, ['id' => $id]);
        }

        $tiendas = array_values(array_unique(array_map('intval', $storeIds)));

        $afectadas = $this->connection->table('enrollment_requests')
            ->where('id', $id)
            ->where('status', EnrollmentRequestStatus::Pending->value)
            ->update([
                'status' => EnrollmentRequestStatus::Approved->value,
                'user_id' => $userId,
                'role_id' => $roleId,
                'stores' => json_encode($tiendas),
                'decided_by' => $decidedBy,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);

        // LA APROBACION ES UN HECHO Y SE ESCRIBE UNA VEZ: la escritura lleva
        // el estado, asi que dos aprobaciones a la vez no pueden pasar las dos.
        if ($afectadas === 0) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_ALREADY_DECIDED, ['id' => $id]);
        }
    }

    /**
     * RECHAZA una solicitud, con su motivo.
     *
     * Y EL RECHAZO ES UN HECHO CON SU EXPLICACION: un "no" sin motivo no le
     * dice nada a quien pidio el alta.
     *
     * @throws DomainException Cuando la solicitud no existe, ya se decidio, o
     *                         el rechazo va sin motivo.
     */
    public function reject(int $id, string $reason, ?int $decidedBy): void
    {
        $this->decisionable($id);

        $motivo = trim($reason);

        if ($motivo === '') {
            throw new DomainException(DomainErrorCode::ENROLLMENT_REJECTION_WITHOUT_REASON, ['id' => $id]);
        }

        $afectadas = $this->connection->table('enrollment_requests')
            ->where('id', $id)
            ->where('status', EnrollmentRequestStatus::Pending->value)
            ->update([
                'status' => EnrollmentRequestStatus::Rejected->value,
                'rejection_reason' => $motivo,
                'decided_by' => $decidedBy,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);

        if ($afectadas === 0) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_ALREADY_DECIDED, ['id' => $id]);
        }
    }

    /**
     * CIERRA una solicitud CADUCADA.
     *
     * Y LA CIERRA SIN AUTOR: no fue una persona quien la rechazo, fue el
     * tiempo. Por eso su `decided_by` queda en `null` y su motivo en `null`:
     * el sistema no tiene un motivo que dar, y un motivo inventado es una
     * mentira con fecha.
     *
     * Y NO PASA POR LA PUERTA DE LAS DECISIONES: una solicitud vencida ya
     * no espera a nadie, asi que el filtro de "todavia se puede decidir" (que
     * es el que la veta) no se le aplica: el plazo vencido ES la decision.
     *
     * Y EL QUE LLAMA ELIGE: la caducidad la declara `expired()` (las
     * pendientes cuyo plazo se vencio) y este metodo cierra la que le pasan.
     *
     * @throws DomainException Cuando la solicitud no existe o ya se decidio.
     */
    public function expire(int $id): void
    {
        $this->pendienteDeDecision($id);

        $afectadas = $this->connection->table('enrollment_requests')
            ->where('id', $id)
            ->where('status', EnrollmentRequestStatus::Pending->value)
            ->update([
                'status' => EnrollmentRequestStatus::Rejected->value,
                'decided_by' => null,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);

        if ($afectadas === 0) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_ALREADY_DECIDED, ['id' => $id]);
        }
    }

    /**
     * LAS SOLICITUDES CADUCADAS: las pendientes cuyo plazo se vencio.
     *
     * Y SON LAS QUE LIMPIA EL PLANIFICADOR: una solicitud vencida no espera
     * a nadie, y una cola con soliciting vencidas es una cola que nadie mira.
     *
     * @return list<int>
     */
    public function expired(): array
    {
        $ids = $this->connection->table('enrollment_requests')
            ->where('status', EnrollmentRequestStatus::Pending->value)
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->pluck('id');

        return array_map(static fn ($id): int => (int) $id, $ids->all());
    }

    /**
     * La fila de una solicitud que aun NO esta decidida.
     *
     * Y LOS DOS MOTIVOS por los que no se puede: no existe, o ya se decidio
     * (una aprobacion o un rechazo son hechos, y un hecho no se repite).
     *
     * Y ESTA PUERTA NO MIRA EL PLAZO: el plazo decide quien puede decidir
     * (una persona), y la caducidad decide quien CIERRA (el tiempo).
     *
     * @throws DomainException Cuando la solicitud no existe o ya se decidio.
     */
    private function pendienteDeDecision(int $id): object
    {
        $fila = $this->connection->table('enrollment_requests')->where('id', $id)->first();

        if ($fila === null) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_REQUEST_NOT_FOUND, ['id' => $id]);
        }

        if ((string) $fila->status !== EnrollmentRequestStatus::Pending->value) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_ALREADY_DECIDED, ['id' => $id]);
        }

        return $fila;
    }

    /**
     * La fila de una solicitud que aun se puede DECIDIR.
     *
     * Y LOS TRES MOTIVOS por los que no se puede: no existe, ya se decidio
     * (una aprobacion o un rechazo son hechos, y un hecho no se repite) o
     * CADUCO (una solicitud vencida ya no espera a nadie).
     *
     * @throws DomainException Cuando la solicitud no existe, ya se decidio o
     *                         caduco.
     */
    private function decisionable(int $id): object
    {
        $fila = $this->pendienteDeDecision($id);

        $caduca = Carbon::parse((string) $fila->expires_at);

        if ($caduca->lessThanOrEqualTo(now())) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_EXPIRED, ['id' => $id]);
        }

        return $fila;
    }

    /**
     * LAS SOLICITUDES QUE CERRO EL TIEMPO: las cerradas por el paso del
     * plazo, sin autor y sin motivo.
     *
     * Y SON LAS QUE AVISA EL AVISO DE LA CADUCIDAD: a quien la cerro el
     * tiempo hay que decirle que caduco, porque el aviso del alta (F3-73-b)
     * le dijo que esperaba y nadie le dijo despues que ya no esperaba nada.
     *
     * Y EL CRITERIO esta en un solo sitio (`criterioDeCaducidad()`), para que
     * la lista y la pregunta no puedan divergir.
     *
     * @return list<int>
     */
    public function cerradasPorCaducidad(): array
    {
        $ids = $this->criterioDeCaducidad($this->connection->table('enrollment_requests'))
            ->orderBy('id')
            ->pluck('id');

        return array_map(static fn ($id): int => (int) $id, $ids->all());
    }

    /**
     * ¿LA CERRO EL TIEMPO esa solicitud?
     *
     * Y EL MISMO CRITERIO que `cerradasPorCaducidad()`: cerrada, sin autor y
     * sin motivo. Un rechazo SIEMPRE lleva motivo (el dominio lo exige) y un
     * cierre por caducidad NUNCA lo lleva: la cerro el tiempo, y un motivo
     * inventado es una mentira con fecha.
     */
    public function laCerroElTiempo(int $id): bool
    {
        return $this->criterioDeCaducidad($this->connection->table('enrollment_requests'))
            ->where('id', $id)
            ->exists();
    }

    /**
     * EL CRITERIO DE "LA CERRO EL TIEMPO", en una sola forma.
     *
     * Y SON TRES CONDICIONES: cerrada, SIN AUTOR y SIN MOTIVO. Y POR QUE
     * TRES: un rechazo lleva siempre un motivo y (casi) siempre un autor, y
     * un cierre por caducidad no lleva ninguno de los dos: no fue una
     * persona quien la rechazo.
     */
    private function criterioDeCaducidad(Builder $consulta): Builder
    {
        return $consulta
            ->where('status', EnrollmentRequestStatus::Rejected->value)
            ->whereNull('decided_by')
            ->whereNull('rejection_reason');
    }

    /**
     * ¿Este CORREO ya esta en uso?
     *
     * Y LOS DOS LUGARES: una solicitud PENDIENTE con ese correo, y una
     * persona que ya existe con ese correo. Y SIN DISTINGUIR MAYUSCULAS: el
     * correo es la identidad de la persona, y `Juan@X.com` y `juan@x.com` son
     * el mismo correo.
     *
     * Y SOLO LAS PENDIENTES, Y NO POR CASUALIDAD: lo que se bloquea es la
     * persona que YA ESTA DENTRO (una persona que existe) y la peticion que
     * AÚN ESPERA (una solicitud pendiente). Una solicitud YA DECIDIDA (rechazada
     * o caducada) es un hecho cerrado: la persona pidio el alta, se le
     * respondio, y puede volver a pedirlo cuando quiera. Bloquearla seria una
     * condena sin fin, y no es lo que dice el dominio (la clase dice "ni entre
     * solicitudes PENDIENTES"), ni lo que dice la base de datos (su indice unico
     * es PARCIAL: solo mira las pendientes).
     */
    private function correoEnUso(string $correo): bool
    {
        $enSolicitudes = $this->connection->table('enrollment_requests')
            ->where('status', EnrollmentRequestStatus::Pending->value)
            ->whereRaw('lower(email) = ?', [$correo])
            ->exists();

        if ($enSolicitudes) {
            return true;
        }

        return $this->connection->table('users')
            ->whereRaw('lower(email) = ?', [$correo])
            ->exists();
    }

    /**
     * El NOMBRE de la persona que pide el alta.
     *
     * @throws DomainException Cuando el nombre esta vacio o no cabe.
     */
    private function nombre(string $name): string
    {
        $nombre = trim($name);

        if ($nombre === '') {
            throw new DomainException(DomainErrorCode::ENROLLMENT_NAME_EMPTY, []);
        }

        if (mb_strlen($nombre) > self::NOMBRE_MAXIMO) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_NAME_TOO_LONG, ['max' => self::NOMBRE_MAXIMO]);
        }

        return $nombre;
    }

    /**
     * El CORREO de la persona que pide el alta.
     *
     * Y SE NORMALIZA A MINUSCULAS: el correo es la identidad de la persona,
     * y dos formas del mismo correo tienen que ser el mismo correo (o la
     * unicidad de la persona dejaria de valer).
     *
     * @throws DomainException Cuando el correo esta vacio, no es un correo o
     *                         no cabe.
     */
    private function correo(string $email): string
    {
        $correo = mb_strtolower(trim($email));

        if ($correo === '') {
            throw new DomainException(DomainErrorCode::ENROLLMENT_EMAIL_INVALID, ['email' => $correo]);
        }

        if (filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_EMAIL_INVALID, ['email' => $correo]);
        }

        if (mb_strlen($correo) > self::CORREO_MAXIMO) {
            throw new DomainException(DomainErrorCode::ENROLLMENT_EMAIL_TOO_LONG, ['max' => self::CORREO_MAXIMO]);
        }

        return $correo;
    }

    /**
     * Un INSTANTE de la base, en ISO 8601.
     */
    private function instante(mixed $valor): string
    {
        return Carbon::parse((string) $valor)->toIso8601String();
    }
}
