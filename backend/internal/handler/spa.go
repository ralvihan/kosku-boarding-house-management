package handler

import (
	"io/fs"
	"net/http"
	"path"
	"strings"

	"github.com/gin-gonic/gin"
)

// SpaHandler melayani frontend hasil build:
//   - /api/... yang tidak ada  -> 404 JSON (bukan halaman HTML)
//   - file nyata (assets/...)  -> disajikan apa adanya (assets di-cache lama, nama file ber-hash)
//   - file yang tidak ada (ada ekstensi) -> 404
//   - selain itu (mis. /kos/1/rooms saat halaman di-refresh) -> index.html, Vue Router yang melanjutkan
func SpaHandler(fsys fs.FS) gin.HandlerFunc {
	files := http.FileServer(http.FS(fsys))
	return func(c *gin.Context) {
		p := c.Request.URL.Path
		if strings.HasPrefix(p, "/api/") || (c.Request.Method != http.MethodGet && c.Request.Method != http.MethodHead) {
			c.JSON(404, gin.H{"error": "endpoint tidak ditemukan"})
			return
		}
		c.Header("X-Content-Type-Options", "nosniff")

		name := strings.TrimPrefix(path.Clean(p), "/")
		if name != "" && name != "index.html" {
			if f, err := fsys.Open(name); err == nil {
				st, statErr := f.Stat()
				f.Close()
				if statErr == nil && !st.IsDir() {
					if strings.HasPrefix(name, "assets/") {
						c.Header("Cache-Control", "public, max-age=31536000, immutable")
					}
					files.ServeHTTP(c.Writer, c.Request)
					return
				}
			}
		}
		// Path yang punya ekstensi (.js, .css, .ico, ...) tapi file-nya tidak ada = 404 sungguhan,
		// supaya browser tidak menerima HTML dengan status 200 saat menunggu sebuah script.
		if path.Ext(name) != "" {
			c.JSON(404, gin.H{"error": "file tidak ditemukan"})
			return
		}
		c.Header("Cache-Control", "no-cache")
		c.Request.URL.Path = "/"
		files.ServeHTTP(c.Writer, c.Request)
	}
}
