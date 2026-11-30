package handler

import (
	"github.com/gin-gonic/gin"
	"strconv"
)

type createReviewRequest struct {
	Rating       int    `json:"rating" binding:"required,min=1,max=5"`
	Comment      string `json:"comment" binding:"max=2000"`
	AuthorHidden bool   `json:"author_hidden"`
}

type reviewPrivacyRequest struct {
	Hidden *bool `json:"hidden" binding:"required"`
}

type reviewReplyRequest struct {
	Reply string `json:"reply" binding:"required,max=2000"`
}

func (h *Handler) PublicKosReviews(c *gin.Context) {
	slug := c.Param("slug")
	if slug == "" || len(slug) > 160 {
		h.notFound(c)
		return
	}
	rating, _ := strconv.Atoi(c.Query("rating"))
	beforeID, _ := strconv.ParseInt(c.Query("before_id"), 10, 64)
	list, err := h.st.PublicReviewsBySlug(c.Request.Context(), slug, uid(c), rating, beforeID)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) CreateReview(c *gin.Context) {
	var in createReviewRequest
	if !h.bind(c, &in) {
		return
	}
	id, err := h.st.CreateReview(c.Request.Context(), kosID(c), uid(c), in.Rating, in.Comment, in.AuthorHidden)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.created(c, id)
}

func (h *Handler) SetReviewNameVisibility(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in reviewPrivacyRequest
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.SetReviewAuthorHidden(c.Request.Context(), kosID(c), uid(c), id, *in.Hidden); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) SetReviewAvatarVisibility(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in reviewPrivacyRequest
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.SetReviewAvatarHidden(c.Request.Context(), kosID(c), uid(c), id, *in.Hidden); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) DeleteReview(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	if err := h.st.DeleteReview(c.Request.Context(), kosID(c), uid(c), id); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) LikeReview(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	if err := h.st.CreateReviewLike(c.Request.Context(), kosID(c), uid(c), id); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) UnlikeReview(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	if err := h.st.DeleteReviewLike(c.Request.Context(), kosID(c), uid(c), id); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) CreateReviewReply(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	var in reviewReplyRequest
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.CreateReviewReply(c.Request.Context(), kosID(c), id, in.Reply); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) DeleteReviewReply(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	if err := h.st.DeleteReviewReply(c.Request.Context(), kosID(c), id); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}
