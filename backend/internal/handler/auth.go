package handler

import (
	"errors"
	"fmt"
	"log"

	"github.com/gin-gonic/gin"
	"kosku/internal/auth"
	"kosku/internal/store"
)

type tokenPair struct {
	AccessToken  string `json:"access_token"`
	RefreshToken string `json:"refresh_token"`
	ExpiresIn    int    `json:"expires_in"`
}

func (h *Handler) issueTokens(c *gin.Context, userID int64) (tokenPair, error) {
	access, err := auth.NewAccessToken(h.secret, userID, h.cfg.AccessTTL)
	if err != nil {
		return tokenPair{}, err
	}
	raw, hash := auth.NewRefreshToken()
	if err := h.st.SaveRefreshToken(c.Request.Context(), userID, hash, int64(h.cfg.RefreshTTL.Seconds())); err != nil {
		return tokenPair{}, err
	}
	return tokenPair{AccessToken: access, RefreshToken: raw, ExpiresIn: int(h.cfg.AccessTTL.Seconds())}, nil
}

type registerReq struct {
	Name     string `json:"name" binding:"required,max=100"`
	Email    string `json:"email" binding:"required,email,max=191"`
	Phone    string `json:"phone" binding:"max=20"`
	Password string `json:"password" binding:"required,min=8,max=72"`
}

func (h *Handler) Register(c *gin.Context) {
	var in registerReq
	if !h.bind(c, &in) {
		return
	}
	hash, err := auth.HashPassword(in.Password)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	ctx := c.Request.Context()
	id, err := h.st.CreateUser(ctx, in.Name, in.Email, in.Phone, hash)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	user, err := h.st.UserByID(ctx, id)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	tokens, err := h.issueTokens(c, id)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	c.JSON(201, gin.H{"data": gin.H{"user": user, "tokens": tokens}})
}

type loginReq struct {
	Email    string `json:"email" binding:"required"`
	Password string `json:"password" binding:"required"`
}

func (h *Handler) Login(c *gin.Context) {
	var in loginReq
	if !h.bind(c, &in) {
		return
	}
	user, hash, err := h.st.UserByEmail(c.Request.Context(), in.Email)
	if err != nil {
		var se *store.Error
		if errors.As(err, &se) && se.Kind == store.KindNotFound {
			auth.CheckPassword(h.dummyHash, in.Password) // samakan waktu respons
			h.fail(c, 401, "email atau password salah")
			return
		}
		h.respondErr(c, err)
		return
	}
	if !auth.CheckPassword(hash, in.Password) {
		h.fail(c, 401, "email atau password salah")
		return
	}
	tokens, err := h.issueTokens(c, user.ID)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	c.JSON(200, gin.H{"data": gin.H{"user": user, "tokens": tokens}})
}

type refreshReq struct {
	RefreshToken string `json:"refresh_token" binding:"required"`
}

func (h *Handler) Refresh(c *gin.Context) {
	var in refreshReq
	if !h.bind(c, &in) {
		return
	}
	userID, err := h.st.ConsumeRefreshToken(c.Request.Context(), auth.HashToken(in.RefreshToken))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	tokens, err := h.issueTokens(c, userID)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	c.JSON(200, gin.H{"data": gin.H{"tokens": tokens}})
}

func (h *Handler) Logout(c *gin.Context) {
	var in refreshReq
	if !h.bind(c, &in) {
		return
	}
	if err := h.st.RevokeRefreshToken(c.Request.Context(), auth.HashToken(in.RefreshToken)); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) Me(c *gin.Context) {
	user, err := h.st.UserByID(c.Request.Context(), uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, user)
}

func (h *Handler) MyKos(c *gin.Context) {
	list, err := h.st.MyKos(c.Request.Context(), uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) CreateKos(c *gin.Context) {
	var in store.KosInput
	if !h.bind(c, &in) {
		return
	}
	id, err := h.st.CreateKos(c.Request.Context(), uid(c), in)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	deliveries, notifyErr := h.st.NotifySuperAdmins(c.Request.Context(), "Pengajuan kos baru",
		fmt.Sprintf("Kos #%d menunggu verifikasi.", id), "/admin")
	if notifyErr != nil {
		log.Printf("WARN notifikasi pengajuan kos: %v", notifyErr)
	} else {
		h.publishDeliveries(deliveries)
	}
	h.created(c, id)
}

type acceptInviteReq struct {
	Code string `json:"code" binding:"required,max=32"`
}

func (h *Handler) AcceptInvite(c *gin.Context) {
	var in acceptInviteReq
	if !h.bind(c, &in) {
		return
	}
	id, err := h.st.AcceptInvite(c.Request.Context(), uid(c), in.Code)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.created(c, id)
}
