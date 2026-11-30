const BASE = '/api'

export const tokens = {
  get access() { return localStorage.getItem('access_token') },
  get refresh() { return localStorage.getItem('refresh_token') },
  set(t) {
    localStorage.setItem('access_token', t.access_token)
    localStorage.setItem('refresh_token', t.refresh_token)
  },
  clear() {
    localStorage.removeItem('access_token')
    localStorage.removeItem('refresh_token')
  },
}

export class ApiError extends Error {
  constructor(status, message) {
    super(message)
    this.status = status
  }
}

let refreshing = null

// Refresh token sekali pakai, jadi request paralel harus berbagi satu proses refresh.
function refreshTokens() {
  if (!tokens.refresh) return Promise.resolve(false)
  if (!refreshing) {
    refreshing = fetch(`${BASE}/auth/refresh`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ refresh_token: tokens.refresh }),
    })
      .then(async (r) => {
        if (!r.ok) return false
        const j = await r.json()
        tokens.set(j.data.tokens)
        return true
      })
      .catch(() => false)
      .finally(() => { refreshing = null })
  }
  return refreshing
}

async function request(method, path, { body, form, retry = true } = {}) {
  const headers = {}
  if (tokens.access) headers.Authorization = `Bearer ${tokens.access}`
  let payload
  if (form) {
    payload = form
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    payload = JSON.stringify(body)
  }

  const res = await fetch(BASE + path, { method, headers, body: payload })
  const isAuthRoute = path.startsWith('/auth/')

  if (res.status === 401 && retry && !isAuthRoute && (await refreshTokens())) {
    return request(method, path, { body, form, retry: false })
  }
  if (res.status === 204) return null

  let json
  try {
    json = await res.json()
  } catch {
    if (!res.ok && res.status === 401 && !isAuthRoute) {
      tokens.clear()
      window.dispatchEvent(new Event('auth:expired'))
    }
    throw new ApiError(
      res.status,
      res.ok
        ? 'Server mengirim respons yang tidak valid. Pastikan backend sudah dibangun ulang dan dijalankan kembali.'
        : 'Server mengirim respons yang tidak valid.',
    )
  }
  if (!res.ok) {
    if (res.status === 401 && !isAuthRoute) {
      tokens.clear()
      window.dispatchEvent(new Event('auth:expired'))
    }
    const message = json.error || 'Terjadi kesalahan'
    const kosMatch = path.match(/^\/kos\/(\d+)(?:\/|$)/)
    if (res.status === 403 && message === 'kamu bukan anggota kos ini' && kosMatch) {
      window.dispatchEvent(new CustomEvent('kos:access-revoked', { detail: { kosId: Number(kosMatch[1]) } }))
    }
    throw new ApiError(res.status, message)
  }
  return json.data ?? null
}

export const api = {
  get: (path) => request('GET', path),
  post: (path, body = {}) => request('POST', path, { body }),
  put: (path, body = {}) => request('PUT', path, { body }),
  patch: (path, body = {}) => request('PATCH', path, { body }),
  upload: (path, form) => request('POST', path, { form }),
  delete: (path) => request('DELETE', path),
}

export async function openPrivateFile(path) {
  const fetchFile = () => fetch(`${BASE}${path}`, {
    headers: { Authorization: `Bearer ${tokens.access}` },
  })
  let res = await fetchFile()
  if (res.status === 401 && (await refreshTokens())) res = await fetchFile()
  if (!res.ok) {
    if (res.status === 401) {
      tokens.clear()
      window.dispatchEvent(new Event('auth:expired'))
    }
    throw new ApiError(res.status, 'File tidak bisa dibuka')
  }
  const blob = await res.blob()
  window.open(URL.createObjectURL(blob), '_blank')
}

// Bukti bayar disajikan lewat endpoint ber-auth, jadi diambil sebagai blob lalu dibuka.
export async function openProof(kosId, paymentId) {
  return openPrivateFile(`/kos/${kosId}/payments/${paymentId}/proof`)
}

