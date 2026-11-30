package handler

import (
	"encoding/json"
	"fmt"
	"net/http"
	"time"

	"github.com/gin-gonic/gin"
	"kosku/internal/realtime"
	"kosku/internal/store"
)

func (h *Handler) ListNotifications(c *gin.Context) {
	limit := int(queryInt(c, "limit", 30))
	if limit > 100 {
		limit = 100
	}
	items, unread, hasMore, err := h.st.ListNotifications(
		c.Request.Context(), uid(c), limit, c.Query("before_created_at"), queryInt(c, "before_id", 0))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	unreadByKos, err := h.st.UnreadCountsByKos(c.Request.Context(), uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, gin.H{"items": items, "unread": unread, "unread_by_kos": unreadByKos, "has_more": hasMore})
}

func (h *Handler) ReadNotification(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	if err := h.st.MarkNotificationRead(c.Request.Context(), uid(c), id); err != nil {
		h.respondErr(c, err)
		return
	}
	h.pushUnread(c)
	c.Status(204)
}

func (h *Handler) ReadAllNotifications(c *gin.Context) {
	if err := h.st.MarkAllNotificationsRead(c.Request.Context(), uid(c)); err != nil {
		h.respondErr(c, err)
		return
	}
	h.pushUnread(c)
	c.Status(204)
}

type readKosNotificationsReq struct {
	Types []string `json:"types" binding:"required,min=1,dive,oneof=chat announcement payment request adjustment"`
}

func (h *Handler) ReadKosNotifications(c *gin.Context) {
	var in readKosNotificationsReq
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.MarkKosNotificationsRead(c.Request.Context(), uid(c), kosID(c), in.Types); err != nil {
		h.respondErr(c, err)
		return
	}
	h.pushUnread(c)
	c.Status(204)
}

// pushUnread mengabari semua tab milik user bahwa angka belum dibaca berubah.
func (h *Handler) pushUnread(c *gin.Context) {
	n, err := h.st.UnreadCount(c.Request.Context(), uid(c))
	if err != nil {
		return
	}
	h.hub.Publish(uid(c), realtime.Event{Name: "unread", Data: gin.H{"unread": n}})
}

func (h *Handler) publishDeliveries(ds []store.Delivery) {
	for _, d := range ds {
		h.hub.Publish(d.UserID, realtime.Event{
			Name: "notification",
			Data: gin.H{"notification": d.Notification, "unread": d.Unread},
		})
	}
}

// Stream = Server-Sent Events: satu koneksi per tab, membawa chat baru dan notifikasi baru.
// Klien memakai fetch (bukan EventSource) supaya bisa mengirim header Authorization.
func (h *Handler) Stream(c *gin.Context) {
	// Server punya WriteTimeout 30 detik; untuk stream dimatikan per-koneksi.
	// Kalau versi gin kamu belum meneruskan ini, stream putus tiap ~30 detik dan klien reconnect otomatis.
	_ = http.NewResponseController(c.Writer).SetWriteDeadline(time.Time{})

	hd := c.Writer.Header()
	hd.Set("Content-Type", "text/event-stream")
	hd.Set("Cache-Control", "no-cache")
	hd.Set("X-Accel-Buffering", "no") // Nginx: jangan di-buffer
	c.Status(http.StatusOK)
	c.Writer.WriteHeaderNow()

	ch, cancel := h.hub.Subscribe(uid(c))
	defer cancel()

	send := func(name string, data any) bool {
		b, err := json.Marshal(data)
		if err != nil {
			return true
		}
		if _, err := fmt.Fprintf(c.Writer, "event: %s\ndata: %s\n\n", name, b); err != nil {
			return false
		}
		c.Writer.Flush()
		return true
	}

	if n, err := h.st.UnreadCount(c.Request.Context(), uid(c)); err == nil {
		if !send("unread", gin.H{"unread": n}) {
			return
		}
	}

	tick := time.NewTicker(20 * time.Second)
	defer tick.Stop()
	for {
		select {
		case <-c.Request.Context().Done():
			return
		case ev := <-ch:
			if !send(ev.Name, ev.Data) {
				return
			}
		case <-tick.C:
			if _, err := fmt.Fprint(c.Writer, ": ping\n\n"); err != nil {
				return
			}
			c.Writer.Flush()
		}
	}
}
