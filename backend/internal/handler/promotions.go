package handler

import (
	"log"
	"net/http"
	"os"
	"path/filepath"

	"github.com/gin-gonic/gin"
	"kosku/internal/store"
)

func (h *Handler) KosPromotionOverview(c *gin.Context) {
	overview, err := h.st.KosPromotionOverview(c.Request.Context(), kosID(c), uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, overview)
}

func (h *Handler) SubmitKosPromotion(c *gin.Context) {
	c.Request.Body = http.MaxBytesReader(c.Writer, c.Request.Body, maxUpload+(1<<20))
	file, err := c.FormFile("proof")
	if err != nil {
		h.fail(c, 400, "bukti transfer wajib diunggah")
		return
	}
	name, err := h.storeUpload(file.Size, file.Open)
	if err != nil {
		h.fail(c, 400, err.Error())
		return
	}
	id, err := h.st.SubmitKosPromotion(c.Request.Context(), kosID(c), uid(c), name)
	if err != nil {
		_ = os.Remove(filepath.Join(h.cfg.UploadDir, filepath.Base(name)))
		h.respondErr(c, err)
		return
	}

	deliveries, err := h.st.NotifySuperAdmins(c.Request.Context(),
		"Bukti pembayaran promosi baru", "Ada bukti pembayaran Pilihan KosKu yang menunggu verifikasi.", "/admin")
	if err != nil {
		log.Printf("WARN notifikasi promosi platform: %v", err)
	} else {
		h.publishDeliveries(deliveries)
	}
	h.created(c, id)
}

func (h *Handler) ListKosPromotions(c *gin.Context) {
	list, err := h.st.PendingKosPromotions(c.Request.Context())
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) GetPromotionAnalytics(c *gin.Context) {
	metrics, err := h.st.PromotionAnalytics(c.Request.Context(), 0)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, metrics)
}

func (h *Handler) KosPromotionProof(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	file, err := h.st.KosPromotionProof(c.Request.Context(), id)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	c.Header("X-Content-Type-Options", "nosniff")
	c.Header("Cache-Control", "private, max-age=3600")
	c.File(filepath.Join(h.cfg.UploadDir, filepath.Base(file)))
}

type promotionDecisionRequest struct {
	Approve *bool  `json:"approve" binding:"required"`
	Note    string `json:"note" binding:"max=500"`
}

func (h *Handler) DecideKosPromotion(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in promotionDecisionRequest
	if !h.bind(c, &in) {
		return
	}
	delivery, err := h.st.DecideKosPromotion(c.Request.Context(), id, uid(c), *in.Approve, in.Note)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	if delivery != nil {
		h.publishDeliveries([]store.Delivery{*delivery})
	}
	c.Status(204)
}

func (h *Handler) GetPromotionSettings(c *gin.Context) {
	settings, err := h.st.GetPromotionSettings(c.Request.Context())
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, settings)
}

type promotionSettingsRequest struct {
	PaymentInstructions string `json:"payment_instructions" binding:"required,max=2000"`
}

func (h *Handler) UpdatePromotionSettings(c *gin.Context) {
	var in promotionSettingsRequest
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.UpdatePromotionPaymentInstructions(c.Request.Context(), in.PaymentInstructions); err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, gin.H{"message": "Instruksi pembayaran promosi berhasil disimpan."})
}

func (h *Handler) RecordPromotionEvent(c *gin.Context) {
	slug := c.Param("slug")
	eventType := c.Param("event")
	if slug == "" || eventType == "" {
		h.notFound(c)
		return
	}
	if err := h.st.RecordPromotionEventBySlug(c.Request.Context(), slug, eventType); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(http.StatusNoContent)
}
