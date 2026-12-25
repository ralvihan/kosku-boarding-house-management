const BASE = '/api';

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
        const error = new Error(
            validationMessage ??
                payload.message ??
                payload.error ??
                'Terjadi kesalahan.',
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
