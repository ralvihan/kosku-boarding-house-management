package handler

import (
	"math"
	"strconv"

	"github.com/gin-gonic/gin"
)

func (h *Handler) ListCampuses(c *gin.Context) {
	list, err := h.st.ListCampuses(c.Request.Context())
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) ListPublicKos(c *gin.Context) {
	var lat, lng *float64
	latValue, lngValue := c.Query("lat"), c.Query("lng")
	if (latValue == "") != (lngValue == "") {
		h.fail(c, 400, "latitude dan longitude harus diisi bersamaan")
		return
	}
	if latValue != "" {
		parsedLat, err := strconv.ParseFloat(latValue, 64)
		if err != nil || math.IsNaN(parsedLat) || math.IsInf(parsedLat, 0) || parsedLat < -90 || parsedLat > 90 {
			h.fail(c, 400, "latitude tidak valid")
			return
		}
		parsedLng, err := strconv.ParseFloat(lngValue, 64)
		if err != nil || math.IsNaN(parsedLng) || math.IsInf(parsedLng, 0) || parsedLng < -180 || parsedLng > 180 {
			h.fail(c, 400, "longitude tidak valid")
			return
		}
		lat, lng = &parsedLat, &parsedLng
	}
	var campusID int64
	if rawCampusID := c.Query("campus_id"); rawCampusID != "" {
		id, err := strconv.ParseInt(rawCampusID, 10, 64)
		if err != nil || id < 1 {
			h.fail(c, 400, "kampus tidak valid")
			return
		}
		campusID = id
	}
	search := c.Query("q")
	if len(search) > 100 {
		h.fail(c, 400, "kata pencarian terlalu panjang")
		return
	}
	list, err := h.st.PublicKos(c.Request.Context(), search, lat, lng, campusID)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) ListFeaturedPublicKos(c *gin.Context) {
	search := c.Query("q")
	if len(search) > 100 {
		h.fail(c, 400, "kata pencarian terlalu panjang")
		return
	}
	var campusID int64
	if rawCampusID := c.Query("campus_id"); rawCampusID != "" {
		id, err := strconv.ParseInt(rawCampusID, 10, 64)
		if err != nil || id < 1 {
			h.fail(c, 400, "kampus tidak valid")
			return
		}
		campusID = id
	}
	list, err := h.st.FeaturedPublicKos(c.Request.Context(), search, campusID)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

type decideKosRegistrationRequest struct {
	Approve *bool  `json:"approve"`
	Note    string `json:"note" binding:"max=255"`
}

func (h *Handler) ListKosRegistrationRequests(c *gin.Context) {
	list, err := h.st.KosRegistrationRequests(c.Request.Context())
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) KosRegistrationRequestCount(c *gin.Context) {
	count, err := h.st.KosRegistrationRequestCount(c.Request.Context())
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, gin.H{"count": count})
}

func (h *Handler) ListPlatformKos(c *gin.Context) {
	list, err := h.st.PlatformKosList(c.Request.Context())
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) MyKosRequests(c *gin.Context) {
	list, err := h.st.MyKosRequests(c.Request.Context(), uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) DecideKosRegistration(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in decideKosRegistrationRequest
	if !h.bind(c, &in) {
		return
	}
	if in.Approve == nil {
		h.fail(c, 400, "pilih setujui atau tolak")
		return
	}
	if err := h.st.DecideKosRegistration(c.Request.Context(), id, uid(c), *in.Approve, in.Note); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) PublicKosDetail(c *gin.Context) {
	slug := c.Param("slug")
	if slug == "" || len(slug) > 160 {
		h.notFound(c)
		return
	}
	d, err := h.st.PublicKosBySlug(c.Request.Context(), slug)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, d)
}
