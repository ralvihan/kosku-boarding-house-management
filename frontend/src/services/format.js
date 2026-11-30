const rp = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 })

export const rupiah = (n) => rp.format(n ?? 0)

export const tanggal = (s) =>
  s ? new Date(s.slice(0, 10) + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-'

export const bulan = (period) =>
  period ? new Date(period + '-01T00:00:00').toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }) : '-'

export const hariIni = () => new Date().toISOString().slice(0, 10)

const invoiceLabels = {
  unpaid: 'Belum bayar',
  pending_verification: 'Menunggu verifikasi',
  partial: 'Sebagian',
  paid: 'Lunas',
  waived: 'Diputihkan',
  cancelled: 'Dibatalkan',
}

// Mengembalikan { text, tone } untuk badge tagihan. "Telat" dan "Ditunda" dihitung dari data, bukan disimpan.
export function invoiceBadge(inv) {
  if (inv.has_pending_payment || inv.status === 'pending_verification') {
    return { text: 'Menunggu verifikasi', tone: 'warn' }
  }
  if (inv.overdue) return { text: inv.promised_date ? 'Ingkar janji' : 'Telat', tone: 'bad' }
  if (inv.promised_date && inv.remaining > 0) return { text: `Ditunda s/d ${tanggal(inv.promised_date)}`, tone: 'warn' }
  const tone = { paid: 'good', waived: 'good', cancelled: 'muted', partial: 'warn', pending_verification: 'warn' }[inv.status] || ''
  return { text: invoiceLabels[inv.status] || inv.status, tone }
}

export const roleLabel = { owner: 'Pemilik', manager: 'Pengelola', resident: 'Penghuni' }
export const roomStatusLabel = { available: 'Kosong', occupied: 'Terisi', maintenance: 'Perbaikan' }


// Waktu dari server bisa "2026-11-29 10:15:00" (tanpa zona) atau ISO; dua-duanya aman diparse di sini.
const toDate = (s) => new Date(String(s).replace(' ', 'T'))

export const jam = (s) => (s ? toDate(s).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }).replace('.', ':') : '')

export function hariLabel(s) {
  const d = toDate(s)
  const today = new Date()
  const same = (a, b) => a.toDateString() === b.toDateString()
  if (same(d, today)) return 'Hari ini'
  const y = new Date(today)
  y.setDate(today.getDate() - 1)
  if (same(d, y)) return 'Kemarin'
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })
}

export function waktuRelatif(s) {
  if (!s) return ''
  const diff = Math.max(0, Math.floor((Date.now() - toDate(s).getTime()) / 1000))
  if (diff < 60) return 'baru saja'
  if (diff < 3600) return `${Math.floor(diff / 60)} mnt lalu`
  if (diff < 86400) return `${Math.floor(diff / 3600)} jam lalu`
  if (diff < 604800) return `${Math.floor(diff / 86400)} hari lalu`
  return toDate(s).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })
}

export const genderLabel = { putra: 'Putra', putri: 'Putri', campur: 'Campur' }

// 08123... -> 628123... untuk tautan WhatsApp
export function waLink(phone, text = '') {
  const digits = String(phone || '').replace(/\D/g, '')
  if (!digits) return ''
  const intl = digits.startsWith('0') ? `62${digits.slice(1)}` : digits.startsWith('62') ? digits : `62${digits}`
  return `https://wa.me/${intl}${text ? `?text=${encodeURIComponent(text)}` : ''}`
}
