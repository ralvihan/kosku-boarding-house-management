const BASE = '/api';

async function get(path) {
    const response = await fetch(BASE + path, {
        headers: { Accept: 'application/json' },
    });

    let json;
    try {
        json = await response.json();
    } catch {
        throw new Error('Server mengirim respons yang tidak valid.');
    }

    if (!response.ok) {
        throw new Error(
            json.error || 'Terjadi kesalahan saat memuat data kos.',
        );
    }

    return json.data ?? null;
}

export const api = { get };
