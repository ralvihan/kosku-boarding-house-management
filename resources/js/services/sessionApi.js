const BASE = '/api';

// Pesan bawaan server berbahasa Inggris diganti berdasarkan kode status.
const statusMessages = {
    401: 'Sesi Anda telah berakhir. Silakan masuk kembali.',
    403: 'Anda tidak memiliki akses untuk tindakan ini.',
    404: 'Data tidak ditemukan.',
    413: 'Ukuran berkas terlalu besar.',
    419: 'Halaman telah kedaluwarsa. Silakan muat ulang halaman.',
    429: 'Terlalu banyak permintaan. Silakan coba beberapa saat lagi.',
    500: 'Terjadi kesalahan pada server. Silakan coba lagi.',
};
const englishDefaults = /^(Unauthenticated|This action is unauthorized|Forbidden|Not Found|No query results|The route |Server Error|CSRF token|Too Many|The POST data)/i;

function csrfToken() {
    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? ''
    );
}

async function request(method, path, body) {
    const headers = {
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrfToken(),
    };
    const isFormData =
        typeof FormData !== 'undefined' && body instanceof FormData;

    if (body !== undefined && !isFormData)
        headers['Content-Type'] = 'application/json';

    const response = await fetch(BASE + path, {
        method,
        credentials: 'same-origin',
        headers,
        body:
            body === undefined
                ? undefined
                : isFormData
                  ? body
                  : JSON.stringify(body),
    });

    if (response.status === 204) return null;

    let payload;
    try {
        payload = await response.json();
    } catch {
        throw new Error('Server mengirim respons yang tidak valid.');
    }

    if (!response.ok) {
        const validationMessage = Object.values(payload.errors ?? {}).flat()[0];
        const serverMessage = payload.message ?? payload.error;
        const replace =
            !serverMessage ||
            englishDefaults.test(serverMessage) ||
            [401, 419, 429].includes(response.status) ||
            response.status >= 500;
        const error = new Error(
            validationMessage ??
                (replace
                    ? (statusMessages[response.status] ?? 'Terjadi kesalahan.')
                    : serverMessage),
        );
        error.status = response.status;
        throw error;
    }

    return payload.data ?? null;
}

export const sessionApi = {
    get: (path) => request('GET', path),
    post: (path, body = {}) => request('POST', path, body),
    put: (path, body) => request('PUT', path, body),
    patch: (path, body) => request('PATCH', path, body),
    delete: (path) => request('DELETE', path),
    upload: (path, form) => request('POST', path, form),
};
