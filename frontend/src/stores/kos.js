import { defineStore } from 'pinia'
import { api } from '@/services/api'

export const useKos = defineStore('kos', {
  state: () => ({ id: null, kos: null, role: null, summary: null, summaryError: '' }),
  getters: {
    isOwner: (s) => s.role === 'owner',
    isStaff: (s) => s.role === 'owner' || s.role === 'manager',
    isResident: (s) => s.role === 'resident',
  },
  actions: {
    async open(id) {
      if (this.id === id && this.kos) return
      const d = await api.get(`/kos/${id}`)
      this.id = id
      this.kos = d.kos
      this.role = d.role
    },
    async loadSummary() {
      if (!this.id || !this.isStaff) return
      this.summaryError = ''
      try {
        this.summary = await api.get(this.url('/summary'))
        if (this.summary.pending_invoices === undefined || this.summary.pending_invoices === null) {
          const [invoices, pendingPayments] = await Promise.all([
            api.get(this.url('/invoices')),
            api.get(this.url('/payments?status=pending')),
          ])
          const pendingInvoiceIDs = new Set(pendingPayments.map((payment) => Number(payment.invoice_id)))
          this.summary.pending_invoices = invoices.filter((invoice) =>
            invoice.remaining > 0 &&
            !invoice.has_pending_payment &&
            !pendingInvoiceIDs.has(Number(invoice.id)) &&
            (invoice.overdue || invoice.status === 'partial')
          ).length
        }
      } catch (e) {
        this.summaryError = e.message
      }
    },
    reset() {
      this.id = null
      this.kos = null
      this.role = null
      this.summary = null
      this.summaryError = ''
    },
    // semua pemanggilan API per-kos lewat sini supaya kosId tidak pernah salah ketik
    url(path) { return `/kos/${this.id}${path}` },
  },
})
