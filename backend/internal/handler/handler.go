package handler

import (
	"errors"
	"log"
	"net/http"
	"strconv"

	"github.com/gin-gonic/gin"
	"kosku/internal/auth"
	"kosku/internal/config"
	"kosku/internal/realtime"
	"kosku/internal/store"
)

// Handler = lapisan HTTP: parsing input, cek role (lewat middleware), panggil store, kirim JSON.
type Handler struct {
	cfg       *config.Config
	st        *store.Store
	secret    []byte
	dummyHash string
	hub       *realtime.Hub
}

func NewHandler(cfg *config.Config, st *store.Store) *Handler {
	dummy, _ := auth.HashPassword("password-dummy-untuk-menyamakan-waktu")
	return &Handler{cfg: cfg, st: st, secret: []byte(cfg.JWTSecret), dummyHash: dummy, hub: realtime.NewHub()}
}

func uid(c *gin.Context) int64   { return c.GetInt64("uid") }
func kosID(c *gin.Context) int64 { return c.GetInt64("kosID") }
func role(c *gin.Context) string { return c.GetString("role") }

func idParam(c *gin.Context, name string) (int64, bool) {
	n, err := strconv.ParseInt(c.Param(name), 10, 64)
	return n, err == nil && n > 0
}

func (h *Handler) ok(c *gin.Context, v any) { c.JSON(200, gin.H{"data": v}) }

func (h *Handler) created(c *gin.Context, id int64) {
	c.JSON(201, gin.H{"data": gin.H{"id": id}})
}

func (h *Handler) fail(c *gin.Context, status int, msg string) {
	c.AbortWithStatusJSON(status, gin.H{"error": msg})
}

func (h *Handler) notFound(c *gin.Context) { h.fail(c, 404, "data tidak ditemukan") }

func (h *Handler) bind(c *gin.Context, v any) bool {
	c.Request.Body = http.MaxBytesReader(c.Writer, c.Request.Body, 1<<20)
	if err := c.ShouldBindJSON(v); err != nil {
		h.fail(c, 400, "input tidak valid, periksa kembali isian")
		return false
	}
	return true
}

// respondErr mengubah error store menjadi status HTTP. Error lain = 500 (detail hanya di log).
func (h *Handler) respondErr(c *gin.Context, err error) {
	var se *store.Error
	if errors.As(err, &se) {
		status := 500
		switch se.Kind {
		case store.KindNotFound:
			status = 404
		case store.KindConflict:
			status = 409
		case store.KindInvalid:
			status = 400
		case store.KindForbidden:
			status = 403
		case store.KindUnauthorized:
			status = 401
		}
		h.fail(c, status, se.Msg)
		return
	}
	log.Printf("ERROR %s %s: %v", c.Request.Method, c.Request.URL.Path, err)
	h.fail(c, 500, "terjadi kesalahan di server")
}

