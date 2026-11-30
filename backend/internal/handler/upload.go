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
	"strings"
)

var proofTypes = map[string]string{
	"image/jpeg":      ".jpg",
	"image/png":       ".png",
	"image/webp":      ".webp",
	"application/pdf": ".pdf",
}

// storeUpload memvalidasi ukuran + tipe ASLI file (dari isi, bukan nama/ekstensi dari klien),
// lalu menyimpannya dengan nama acak. Mengembalikan nama file yang disimpan.
func (h *Handler) storeUpload(size int64, open func() (multipart.File, error)) (string, error) {
	if size <= 0 || size > maxUpload {
		return "", errors.New("ukuran file maksimal 5 MB")
	}
	f, err := open()
	if err != nil {
		return "", errors.New("file tidak bisa dibaca")
	}
	defer f.Close()

	head := make([]byte, 512)
	n, _ := io.ReadFull(f, head)
	ext, ok := proofTypes[strings.Split(http.DetectContentType(head[:n]), ";")[0]]
	if !ok {
		return "", errors.New("format file harus JPG, PNG, WEBP, atau PDF")
	}
	if _, err := f.Seek(0, io.SeekStart); err != nil {
		return "", errors.New("file tidak bisa dibaca")
	}

	if err := os.MkdirAll(h.cfg.UploadDir, 0o750); err != nil {
		return "", err
	}
	buf := make([]byte, 16)
	_, _ = rand.Read(buf)
	name := hex.EncodeToString(buf) + ext
	out, err := os.OpenFile(filepath.Join(h.cfg.UploadDir, name), os.O_WRONLY|os.O_CREATE|os.O_EXCL, 0o640)
	if err != nil {
		return "", err
	}
	defer out.Close()
	if _, err := io.Copy(out, io.LimitReader(f, maxUpload)); err != nil {
		_ = os.Remove(filepath.Join(h.cfg.UploadDir, name))
		return "", err
	}
	return name, nil
}
