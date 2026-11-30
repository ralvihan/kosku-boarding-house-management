package handler

import (
	"fmt"
	"log"
	"net/http"
	"os"
	"path/filepath"
	"strconv"

	"github.com/gin-gonic/gin"
	"kosku/internal/store"
)

const maxUpload = 5 << 20 // 5 MB

// ---------- tagihan ----------

type generateReq struct {
	Period string `json:"period" binding:"required"` // YYYY-MM
}

func (h *Handler) GenerateInvoices(c *gin.Context) {
	var in generateReq
	if !h.bind(c, &in) {
		return
	}
	n, err := h.st.GenerateInvoices(c.Request.Context(), kosID(c), in.Period)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, gin.H{"created": n})
}

func (h *Handler) ListInvoices(c *gin.Context) {
	list, err := h.st.ListInvoices(c.Request.Context(), kosID(c), store.InvoiceFilter{
		Status:        c.Query("status"),
		TenancyStatus: c.Query("tenancy_status"),
	})
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) AdjustInvoice(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in store.AdjustInput
	if !h.bind(c, &in) {
		return
	}
	status, err := h.st.AdjustInvoice(c.Request.Context(), kosID(c), id, uid(c), role(c), in)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, gin.H{"status": status})
}

func (h *Handler) ListAdjustments(c *gin.Context) {
	list, err := h.st.ListAdjustments(c.Request.Context(), kosID(c), c.Query("status"))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

type decideReq struct {
	Approve bool `json:"approve"`
}

func (h *Handler) DecideAdjustment(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in decideReq
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.DecideAdjustment(c.Request.Context(), kosID(c), id, uid(c), in.Approve); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

// ---------- pembayaran ----------

func (h *Handler) ListPayments(c *gin.Context) {
	list, err := h.st.ListPayments(c.Request.Context(), kosID(c), c.Query("status"))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

type cashReq struct {
	Amount int64  `json:"amount" binding:"required,min=1"`
	Note   string `json:"note" binding:"max=255"`
}

func (h *Handler) RecordCash(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in cashReq
	if !h.bind(c, &in) {
		return
	}
	pid, err := h.st.RecordCashPayment(c.Request.Context(), kosID(c), id, uid(c), in.Amount, in.Note)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.created(c, pid)
}

type paymentDecisionReq struct {
	Note string `json:"note" binding:"max=255"`
}

func (h *Handler) decidePayment(c *gin.Context, confirm bool) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in paymentDecisionReq
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.DecidePayment(c.Request.Context(), kosID(c), id, uid(c), confirm, in.Note); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) ConfirmPayment(c *gin.Context) { h.decidePayment(c, true) }
func (h *Handler) RejectPayment(c *gin.Context)  { h.decidePayment(c, false) }

// ProofFile: bukti bayar disajikan lewat endpoint ber-auth (bukan folder publik).
// Pengelola/owner boleh semua; penghuni hanya bukti miliknya sendiri.
func (h *Handler) ProofFile(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	file, owner, err := h.st.PaymentProof(c.Request.Context(), kosID(c), id)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	if role(c) == "resident" && owner != uid(c) {
		h.fail(c, 403, "ini bukan bukti bayar kamu")
		return
	}
	c.Header("X-Content-Type-Options", "nosniff")
	c.Header("Cache-Control", "private, max-age=3600")
	c.File(filepath.Join(h.cfg.UploadDir, filepath.Base(file)))
}

// ---------- sisi penghuni ----------

func (h *Handler) MyTenancy(c *gin.Context) {
	list, err := h.st.ListTenancies(c.Request.Context(), kosID(c), "active", uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

type directoryVisibilityRequest struct {
	Hidden *bool `json:"hidden"`
}

func (h *Handler) SetDirectoryVisibility(c *gin.Context) {
	var in directoryVisibilityRequest
	if !h.bind(c, &in) {
		return
	}
	if in.Hidden == nil {
		h.fail(c, 400, "status privasi wajib dipilih")
		return
	}
	if err := h.st.SetDirectoryHidden(c.Request.Context(), kosID(c), uid(c), *in.Hidden); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) ListResidentDirectory(c *gin.Context) {
	currentRole := role(c)
	if currentRole != "owner" && currentRole != "resident" {
		h.fail(c, 403, "direktori penghuni hanya untuk pemilik dan penghuni kos ini")
		return
	}
	list, err := h.st.ResidentDirectory(c.Request.Context(), kosID(c), currentRole == "owner")
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) MyInvoices(c *gin.Context) {
	list, err := h.st.ListInvoices(c.Request.Context(), kosID(c), store.InvoiceFilter{UserID: uid(c)})
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) PayInvoice(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	c.Request.Body = http.MaxBytesReader(c.Writer, c.Request.Body, maxUpload+(1<<20))
	amount, err := strconv.ParseInt(c.PostForm("amount"), 10, 64)
	if err != nil || amount <= 0 {
		h.fail(c, 400, "nominal tidak valid")
		return
	}
	fh, err := c.FormFile("proof")
	if err != nil {
		h.fail(c, 400, "bukti transfer wajib diunggah")
		return
	}
	name, err := h.storeUpload(fh.Size, fh.Open)
	if err != nil {
		h.fail(c, 400, err.Error())
		return
	}
	pid, err := h.st.CreateResidentPayment(c.Request.Context(), kosID(c), uid(c), id, amount, name)
	if err != nil {
		_ = os.Remove(filepath.Join(h.cfg.UploadDir, name))
		h.respondErr(c, err)
		return
	}
	ds, nerr := h.st.NotifyKosStaff(c.Request.Context(), kosID(c), uid(c),
		"payment", "Pembayaran menunggu konfirmasi", "Ada pembayaran baru yang menunggu konfirmasi.",
		fmt.Sprintf("/kos/%d/payments", kosID(c)))
	if nerr != nil {
		log.Printf("WARN notifikasi pembayaran: %v", nerr)
	} else {
		h.publishDeliveries(ds)
	}
	h.created(c, pid)
}

func (h *Handler) MyRequests(c *gin.Context) {
	list, err := h.st.ListRequests(c.Request.Context(), kosID(c), "", uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) CreateRequest(c *gin.Context) {
	var in store.RequestInput
	if !h.bind(c, &in) {
		return
	}
	id, err := h.st.CreateRequest(c.Request.Context(), kosID(c), uid(c), in)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	ds, nerr := h.st.NotifyKosStaff(c.Request.Context(), kosID(c), uid(c),
		"request", "Pengajuan menunggu persetujuan", "Ada pengajuan sewa baru yang menunggu keputusan.",
		fmt.Sprintf("/kos/%d/approvals", kosID(c)))
	if nerr != nil {
		log.Printf("WARN notifikasi pengajuan: %v", nerr)
	} else {
		h.publishDeliveries(ds)
	}
	h.created(c, id)
}

// ---------- pengajuan perpanjang/keluar (sisi pengelola) ----------

func (h *Handler) ListRequests(c *gin.Context) {
	list, err := h.st.ListRequests(c.Request.Context(), kosID(c), c.Query("status"), 0)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) DecideRequest(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in store.DecideRequestInput
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.DecideRequest(c.Request.Context(), kosID(c), id, uid(c), in); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}
