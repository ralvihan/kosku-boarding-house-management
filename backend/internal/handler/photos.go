package handler

import (
	"crypto/rand"
	"encoding/hex"
	"errors"
	"io"
	"mime/multipart"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strings"

	"github.com/gin-gonic/gin"
)

var photoTypes = map[string]string{
	"image/jpeg": ".jpg",
	"image/png":  ".png",
	"image/webp": ".webp",
}

var photoName = regexp.MustCompile(`^[a-f0-9]{32}\.(jpg|png|webp)$`)

func (h *Handler) photoDir() string { return filepath.Join(h.cfg.UploadDir, "kos") }

// storeImage: sama seperti storeUpload, tapi khusus gambar dan disimpan di UPLOAD_DIR/kos/.
func (h *Handler) storeImage(size int64, open func() (multipart.File, error)) (string, error) {
	return h.storeImageAt(h.photoDir(), size, open)
}

func (h *Handler) storeImageAt(dir string, size int64, open func() (multipart.File, error)) (string, error) {
	if size <= 0 || size > maxUpload {
		return "", errors.New("ukuran foto maksimal 5 MB")
	}
	f, err := open()
	if err != nil {
		return "", errors.New("file tidak bisa dibaca")
	}
	defer f.Close()

	head := make([]byte, 512)
	n, _ := io.ReadFull(f, head)
	ext, ok := photoTypes[strings.Split(http.DetectContentType(head[:n]), ";")[0]]
	if !ok {
		return "", errors.New("format foto harus JPG, PNG, atau WEBP")
	}
	if _, err := f.Seek(0, io.SeekStart); err != nil {
		return "", errors.New("file tidak bisa dibaca")
	}
	if err := os.MkdirAll(dir, 0o750); err != nil {
		return "", err
	}
	buf := make([]byte, 16)
	_, _ = rand.Read(buf)
	name := hex.EncodeToString(buf) + ext
	out, err := os.OpenFile(filepath.Join(dir, name), os.O_WRONLY|os.O_CREATE|os.O_EXCL, 0o640)
	if err != nil {
		return "", err
	}
	defer out.Close()
	if _, err := io.Copy(out, io.LimitReader(f, maxUpload)); err != nil {
		_ = os.Remove(filepath.Join(dir, name))
		return "", err
	}
	return name, nil
}

func (h *Handler) saveKosPhoto(c *gin.Context, kosID int64) {
	c.Request.Body = http.MaxBytesReader(c.Writer, c.Request.Body, maxUpload+(1<<20))
	fh, err := c.FormFile("photo")
	if err != nil {
		h.fail(c, 400, "pilih file foto dulu")
		return
	}
	name, err := h.storeImage(fh.Size, fh.Open)
	if err != nil {
		h.fail(c, 400, err.Error())
		return
	}
	p, err := h.st.AddPhoto(c.Request.Context(), kosID, name)
	if err != nil {
		_ = os.Remove(filepath.Join(h.photoDir(), name))
		h.respondErr(c, err)
		return
	}
	c.JSON(201, gin.H{"data": p})
}

// Dipakai pemilik/pengelola dari dashboard kos.
func (h *Handler) UploadKosPhoto(c *gin.Context) { h.saveKosPhoto(c, kosID(c)) }

// Dipakai pemohon saat mendaftarkan kos (kos masih pending, belum ada akses pemilik).
func (h *Handler) UploadPendingKosPhoto(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	allowed, err := h.st.CanManagePhotos(c.Request.Context(), id, uid(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	if !allowed {
		h.fail(c, 403, "kamu tidak bisa mengunggah foto untuk kos ini")
		return
	}
	h.saveKosPhoto(c, id)
}

func (h *Handler) ListKosPhotos(c *gin.Context) {
	list, err := h.st.ListPhotos(c.Request.Context(), kosID(c))
	if err != nil {
		h.respondErr(c, err)
		return
	}
	h.ok(c, list)
}

func (h *Handler) DeleteKosPhoto(c *gin.Context) {
	id, ok := idParam(c, "id")
	if !ok {
		h.notFound(c)
		return
	}
	file, err := h.st.DeletePhoto(c.Request.Context(), kosID(c), id)
	if err != nil {
		h.respondErr(c, err)
		return
	}
	if photoName.MatchString(file) {
		_ = os.Remove(filepath.Join(h.photoDir(), file))
	}
	c.Status(204)
}

// PublicKosPhoto: foto kos memang publik (tampil di landing), nama file acak 32 hex.
func (h *Handler) PublicKosPhoto(c *gin.Context) {
	name := c.Param("file")
	if !photoName.MatchString(name) {
		h.notFound(c)
		return
	}
	c.Header("X-Content-Type-Options", "nosniff")
	c.Header("Cache-Control", "public, max-age=604800, immutable")
	c.File(filepath.Join(h.photoDir(), name))
}
