/**
 * Every question to our own server goes through here, so all pages tell people in the same words what went wrong.
 */
const UNREACHABLE = 'لا يوجد اتصال بالإنترنت الآن.';
const SIGNED_OUT = 'انتهت جلستك. سجّل الدخول من جديد.';
const SERVER_TROUBLE = 'لم يستجب مشوار كما يجب.';
const GONE = 'لم يعد هذا متاحاً.';
const NOT_ALLOWED = 'لا يمكن تنفيذ هذا الطلب من حسابك.';

/**
 * @returns {Promise<{ok: boolean, status: number, isRefused: boolean, isSignedOut: boolean, problem: ?string, data: ?object}>}
 *          isRefused: the server read the request and said no, so asking again changes nothing
 */
export async function ask(method, url, body = undefined, { timeout } = {}) {
    let status = 0;
    let data = null;

    try {
        const response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                ...(method === 'GET' ? {} : { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': formToken() }),
            },
            body: body === undefined ? undefined : JSON.stringify(body),
            signal: timeout ? AbortSignal.timeout?.(timeout) : undefined,
        });
        status = response.status;
        data = await response.json();
    } catch {
        // No connection, or a page that is not ours, such as the sign-in page of a Wi-Fi network
    }

    const ok = data !== null && status >= 200 && status < 300;
    const isSignedOut = [401, 419].includes(status);
    const isPassing = data === null || isSignedOut || [408, 429].includes(status) || status >= 500;

    return {
        ok,
        status,
        isRefused: !ok && !isPassing,
        isSignedOut,
        problem: ok ? null : problemOf(status, data, isSignedOut),
        data,
    };
}

function problemOf(status, data, isSignedOut) {
    if (status === 0) return UNREACHABLE;
    if (isSignedOut) return SIGNED_OUT;
    if (data?.error && status < 500) return data.error;
    if (status === 422) return data?.message ?? SERVER_TROUBLE;
    if (data !== null && status === 404) return GONE;
    if (data !== null && status === 403) return NOT_ALLOWED;

    return SERVER_TROUBLE;
}

/**
 * The cookie always holds the newest token. The one inside a page is too old after signing in again.
 */
function formToken() {
    return decodeURIComponent(globalThis.document?.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');
}
