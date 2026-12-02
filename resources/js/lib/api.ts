/**
 * Las PETICIONES JSON de la aplicacion: el token CSRF, el `Accept` y el
 * `errorMsg` del servidor.
 *
 * REGLA que fija este fichero: *toda escritura sale por aqui*. Una peticion
 * sin el token CSRF recibe un 419 y no se guarda nada; y un fallo del
 * servidor se enseña con SU mensaje, el `errorMsg`, porque el servidor sabe
 * mas del motivo del fallo que el navegador.
 *
 * El `errorMsg` es el CONTRACTO de error de la API: un 422 con
 * `{"errorMsg": "..."}`. La pantalla lo enseña tal cual.
 *
 * Y EL RESPALDO ES TECNICO, NO COPY: este fichero es un MODULO, y un
 * modulo no puede usar el gancho del traductor (y el catalogo solo se
 * consulta con CLAVES LITERALES, para que el escaner las pueda comprobar).
 * Cuando el servidor NO manda un `errorMsg`, lo que se enseña es el estado
 * HTTP: un token, no una frase.
 */

/**
 * El error de la API: el `errorMsg` del servidor, si lo hay.
 */
export interface ApiError {
    errorMsg?: string;
}

/**
 * El token CSRF de la SESION.
 *
 * REGLA que fija esta funcion: *el token sale de la COOKIE, no del `meta`*.
 *
 * El `meta` de la pagina es el del DOCUMENTO que se cargo: una navegacion
 * del cliente (Inertia) cambia el cuerpo de la pagina pero no su `meta`, y el
 * token de la sesion SI cambia (entrar regenera la sesion, y con ella el
 * token). Con el `meta` viejo, TODA escritura de la aplicacion recibia un
 * 419: un fallo que solo existia en el navegador, y que solo se veia
 * cargando la pagina.
 *
 * La cookie `XSRF-TOKEN` la pone el servidor en CADA respuesta, asi que
 * siempre esta al dia. Es la misma via que usa Inertia (axios lee la cookie
 * y la envia en `X-XSRF-TOKEN`), y el servidor la acepta descifrandola.
 */
export function csrfToken(): string {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));

    if (cookie === undefined) {
        return '';
    }

    const value = cookie.substring('XSRF-TOKEN='.length);

    try {
        return decodeURIComponent(value);
    } catch {
        return value;
    }
}

/**
 * Una peticion JSON, con el token CSRF y con la respuesta en JSON.
 *
 * Un fallo LANZA con el mensaje del servidor: la pantalla lo enseña en vez
 * de seguir como si nada.
 *
 * @param  url  La URL de la peticion.
 * @param  method  El verbo: `GET`, `POST` o `PUT`.
 * @param  payload  El cuerpo, si lo hay.
 */
async function request<T>(url: string, method: string, payload?: unknown): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': csrfToken(),
    };

    const init: RequestInit = {
        method,
        headers,
        credentials: 'same-origin',
    };

    if (payload !== undefined) {
        headers['Content-Type'] = 'application/json';
        init.body = JSON.stringify(payload);
    }

    const response = await fetch(url, init);

    const data = (await response.json().catch(() => ({}))) as ApiError;

    if (!response.ok) {
        throw new Error(data.errorMsg ?? `HTTP ${response.status}`);
    }

    return data as T;
}

/**
 * Una LECTURA: un GET que responde JSON.
 */
export function getJson<T>(url: string): Promise<T> {
    return request<T>(url, 'GET');
}

/**
 * Una ESCRITURA: un POST que responde JSON.
 */
export function postJson<T>(url: string, payload: unknown): Promise<T> {
    return request<T>(url, 'POST', payload);
}

/**
 * Una ESCRITURA: un PUT que responde JSON.
 */
export function putJson<T>(url: string, payload: unknown): Promise<T> {
    return request<T>(url, 'PUT', payload);
}

/**
 * Una ESCRITURA: un DELETE que responde JSON.
 *
 * El cuerpo va vacio: un borrado no lleva datos, solo la cuenta que se
 * borra en la propia URL.
 */
export function deleteJson<T>(url: string): Promise<T> {
    return request<T>(url, 'DELETE');
}
