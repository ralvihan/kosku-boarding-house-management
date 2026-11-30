package handler

import (
	"strconv"

	"github.com/gin-gonic/gin"
	"kosku/internal/realtime"
)

// chatGuard: KosScope sudah memastikan user anggota kos INI saja.
// Di sini tambahan: penghuni yang sewanya sudah berakhir tidak ikut obrolan.
func (h *Handler) chatGuard(c *gin.Context) bool {
	ok, err := h.st.CanChat(c.Request.Context(), kosID(c), uid(c), role(c))
	if err != nil {
		h.respondErr(c, err)
		return false
	}
	if !ok {
		h.fail(c, 403, "obrolan hanya untuk pemilik, pengelola, dan penghuni aktif kos ini")
		return false
	}
	return true
}

func queryInt(c *gin.Context, key string, def int64) int64 {
	if v := c.Query(key); v != "" {
		if n, err := strconv.ParseInt(v, 10, 64); err == nil && n > 0 {
			return n
		}
	}
	return def
}

func (h *Handler) ListChat(c *gin.Context) {
	if !h.chatGuard(c) {
		return
	}
	limit := int(queryInt(c, "limit", 50))
	if limit > 100 {
		limit = 100
	}
	list, err := h.st.ListChat(c.Request.Context(), kosID(c), queryInt(c, "before_id", 0), queryInt(c, "after_id", 0), limit)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

type chatReq struct {
	Body string `json:"body" binding:"required,max=4000"`
}

func (h *Handler) PostChat(c *gin.Context) {
	if !h.chatGuard(c) {
		return
	}
	var in chatReq
	if !h.bind(c, &in) {
		return
	}
	msg, deliveries, err := h.st.PostChat(c.Request.Context(), kosID(c), uid(c), in.Body)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	ev := realtime.Event{Name: "chat", Data: gin.H{"message": msg}}
	h.hub.Publish(uid(c), ev) // tab lain milik pengirim (klien membuang duplikat by id)
	for _, d := range deliveries {
		h.hub.Publish(d.UserID, ev)
	}
	h.publishDeliveries(deliveries)
	c.JSON(201, gin.H{"data": msg})
}

// MarkChatRead dipanggil klien saat obrolan kos ini sedang dibuka.
func (h *Handler) MarkChatRead(c *gin.Context) {
	if err := h.st.MarkChatRead(c.Request.Context(), uid(c), kosID(c)); err != nil {
		h.respondErr(c, err)
		return
	}
	h.pushUnread(c)
	c.Status(204)
}
