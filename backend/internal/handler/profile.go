package handler

import (
	"net/http"
	"os"
	"path/filepath"
	"strings"

	"github.com/gin-gonic/gin"
	"kosku/internal/auth"
)

const maxAvatarUpload = 2 << 20

func (h *Handler) avatarDir() string { return filepath.Join(h.cfg.UploadDir, "avatars") }

type updateProfileReq struct {
	Name  string `json:"name" binding:"required,max=100"`
	Phone string `json:"phone" binding:"max=20"`
}

func (h *Handler) UpdateProfile(c *gin.Context) {
	var in updateProfileReq
	if !h.bind(c, &in) {
		return
	}
	in.Name = strings.TrimSpace(in.Name)
	if in.Name == "" {
		h.fail(c, 400, "nama wajib diisi")
		return
	}
	if err := h.st.UpdateUserProfile(c.Request.Context(), uid(c), in.Name, in.Phone); err != nil {
		h.respondErr(c, err)
		return
	}
	user, err := h.st.UserByID(c.Request.Context(), uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, user)
}

type changePasswordReq struct {
	CurrentPassword string `json:"current_password" binding:"required,max=72"`
	NewPassword     string `json:"new_password" binding:"required,min=8,max=72"`
}

func (h *Handler) ChangePassword(c *gin.Context) {
	var in changePasswordReq
	if !h.bind(c, &in) {
		return
	}
	userID := uid(c)
	hash, err := h.st.PasswordHashByID(c.Request.Context(), userID)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	if !auth.CheckPassword(hash, in.CurrentPassword) {
		h.fail(c, 400, "kata sandi saat ini tidak sesuai")
		return
	}
	newHash, err := auth.HashPassword(in.NewPassword)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	if err := h.st.UpdateUserPassword(c.Request.Context(), userID, newHash); err != nil {
		h.respondErr(c, err)
		return
	}
	c.Status(204)
}

func (h *Handler) UploadAvatar(c *gin.Context) {
	c.Request.Body = http.MaxBytesReader(c.Writer, c.Request.Body, maxAvatarUpload+(1<<20))
	file, err := c.FormFile("photo")
	if err != nil {
		h.fail(c, 400, "pilih file foto dulu")
		return
	}
	if file.Size <= 0 || file.Size > maxAvatarUpload {
		h.fail(c, 400, "ukuran foto maksimal 2 MB")
		return
	}
	name, err := h.storeImageAt(h.avatarDir(), file.Size, file.Open)
	if err != nil {
		h.fail(c, 400, err.Error())
		return
	}
	previous, err := h.st.SetUserAvatar(c.Request.Context(), uid(c), name)
	if err != nil {
		_ = os.Remove(filepath.Join(h.avatarDir(), name))
		h.respondErr(c, err)
		return
	}
	if previous != "" && previous != name && photoName.MatchString(previous) {
		_ = os.Remove(filepath.Join(h.avatarDir(), previous))
	}
	h.ok(c, gin.H{"avatar_url": "/api/public/avatars/" + name})
}

func (h *Handler) PublicAvatar(c *gin.Context) {
	name := c.Param("file")
	if !photoName.MatchString(name) {
		h.notFound(c)
		return
	}
	c.Header("X-Content-Type-Options", "nosniff")
	c.Header("Cache-Control", "public, max-age=604800, immutable")
	c.File(filepath.Join(h.avatarDir(), name))
}
