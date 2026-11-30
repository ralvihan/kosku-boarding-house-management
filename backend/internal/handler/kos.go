package handler

import (
	"fmt"
	"log"

	"github.com/gin-gonic/gin"
	"kosku/internal/store"
)

func (h *Handler) GetKos(c *gin.Context) {
	k, err := h.st.GetKos(c.Request.Context(), kosID(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, gin.H{"kos": k, "role": role(c)})
}

func (h *Handler) UpdateKos(c *gin.Context) {
	var in store.KosInput
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.UpdateKos(c.Request.Context(), kosID(c), in); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) Summary(c *gin.Context) {
	s, err := h.st.Summary(c.Request.Context(), kosID(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, s)
}

func (h *Handler) ListMembers(c *gin.Context) {
	list, err := h.st.ListMembers(c.Request.Context(), kosID(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) RemoveManager(c *gin.Context) {
	userID, ok := idParam(c, "userID")
	if !ok {
		h.notFound(c)
		return
	}
	if err := h.st.RemoveManager(c.Request.Context(), kosID(c), userID); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) CreateInvite(c *gin.Context) {
	code, err := h.st.CreateManagerInvite(c.Request.Context(), kosID(c), uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	c.JSON(201, gin.H{"data": gin.H{"code": code}})
}

// ---------- kamar ----------

func (h *Handler) ListRoomTypes(c *gin.Context) {
	list, err := h.st.ListRoomTypes(c.Request.Context(), kosID(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) CreateRoomType(c *gin.Context) {
	var in store.RoomTypeInput
	if !h.bind(c, &in) {
		return
	}
	id, err := h.st.CreateRoomType(c.Request.Context(), kosID(c), in)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.created(c, id)
}

func (h *Handler) UpdateRoomType(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in store.RoomTypeInput
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.UpdateRoomType(c.Request.Context(), kosID(c), id, in); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) DeleteRoomType(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	if err := h.st.DeleteRoomType(c.Request.Context(), kosID(c), id); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) ListRooms(c *gin.Context) {
	list, err := h.st.ListRooms(c.Request.Context(), kosID(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) CreateRoom(c *gin.Context) {
	var in store.RoomInput
	if !h.bind(c, &in) {
		return
	}
	id, err := h.st.CreateRoom(c.Request.Context(), kosID(c), in)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.created(c, id)
}

type roomStatusReq struct {
	Status string `json:"status" binding:"required"`
}

func (h *Handler) SetRoomStatus(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in roomStatusReq
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.SetRoomStatus(c.Request.Context(), kosID(c), id, in.Status); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

// ---------- penghuni / sewa ----------

func (h *Handler) ListTenancies(c *gin.Context) {
	list, err := h.st.ListTenancies(c.Request.Context(), kosID(c), c.Query("status"), 0)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) CreateTenancy(c *gin.Context) {
	var in store.TenancyInput
	if !h.bind(c, &in) {
		return
	}
	id, err := h.st.CreateTenancy(c.Request.Context(), kosID(c), in)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.created(c, id)
}

type endTenancyReq struct {
	DepositStatus string `json:"deposit_status"`
}

func (h *Handler) EndTenancy(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in endTenancyReq
	if !h.bind(c, &in) {
		return
	}
	outstanding, accessRevoked, err := h.st.EndTenancy(c.Request.Context(), kosID(c), id, in.DepositStatus)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, gin.H{"outstanding_invoices": outstanding, "access_revoked": accessRevoked})
}

func (h *Handler) RevokeResidentAccess(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	if err := h.st.RevokeResidentAccess(c.Request.Context(), kosID(c), id); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

// ---------- pengumuman ----------

func (h *Handler) ListAnnouncements(c *gin.Context) {
	list, err := h.st.ListAnnouncements(c.Request.Context(), kosID(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) CreateAnnouncement(c *gin.Context) {
	var in store.AnnouncementInput
	if !h.bind(c, &in) {
		return
	}
	id, err := h.st.CreateAnnouncement(c.Request.Context(), kosID(c), uid(c), in)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	// notifikasi ke semua anggota aktif kos ini (gagal kirim notif tidak membatalkan pengumuman)
	ds, nerr := h.st.NotifyKosMembers(c.Request.Context(), kosID(c), uid(c),
		"announcement", "Pengumuman baru", in.Title, fmt.Sprintf("/kos/%d/announcements", kosID(c)))
	if nerr != nil {
		log.Printf("WARN notifikasi pengumuman: %v", nerr)
	} else {
		h.publishDeliveries(ds)
	}
	h.created(c, id)
}

func (h *Handler) UpdateAnnouncement(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in store.AnnouncementInput
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.UpdateAnnouncement(c.Request.Context(), kosID(c), id, uid(c), in); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) DeleteAnnouncement(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	if err := h.st.DeleteAnnouncement(c.Request.Context(), kosID(c), id); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}
