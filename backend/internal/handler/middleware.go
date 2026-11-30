package handler

import (
	"strconv"
	"strings"
	"sync"
	"time"

	"github.com/gin-gonic/gin"
	"kosku/internal/auth"
)

// AuthRequired: validasi access token, simpan user id di context.
func (h *Handler) AuthRequired() gin.HandlerFunc {
	return func(c *gin.Context) {
		header := c.GetHeader("Authorization")
		token, found := strings.CutPrefix(header, "Bearer ")
		if !found || token == "" {
			h.fail(c, 401, "belum login")
			return
		}
		id, err := auth.ParseAccessToken(h.secret, token)
		if err != nil {
			h.fail(c, 401, "sesi berakhir, silakan login ulang")
			return
		}
		c.Set("uid", id)
		c.Next()
	}
}

func (h *Handler) OptionalAuth() gin.HandlerFunc {
	return func(c *gin.Context) {
		header := c.GetHeader("Authorization")
		if header == "" {
			c.Next()
			return
		}
		token, found := strings.CutPrefix(header, "Bearer ")
		if !found || token == "" {
			h.fail(c, 401, "token login tidak valid")
			return
		}
		id, err := auth.ParseAccessToken(h.secret, token)
		if err != nil {
			h.fail(c, 401, "sesi berakhir, silakan login ulang")
			return
		}
		c.Set("uid", id)
		c.Next()
	}
}

// KosScope: INI PENJAGA ISOLASI TENANT. Setiap route /kos/:kosID/... wajib lewat sini.
// Role diambil dari database (bukan dari token / input klien), jadi bukan anggota = ditolak.
func (h *Handler) KosScope() gin.HandlerFunc {
	return func(c *gin.Context) {
		id, ok := idParam(c, "kosID")
		if !ok {
			h.notFound(c)
			return
		}
		r, err := h.st.MemberRole(c.Request.Context(), id, uid(c))
		if err != nil {
			h.respondErr(c, err)
			return
		}
		if r == "" {
			h.fail(c, 403, "kamu bukan anggota kos ini")
			return
		}
		c.Set("kosID", id)
		c.Set("role", r)
		c.Next()
	}
}

// Require: batasi route ke role tertentu di kos yang sedang dibuka.
func (h *Handler) Require(roles ...string) gin.HandlerFunc {
	allowed := make(map[string]bool, len(roles))
	for _, r := range roles {
		allowed[r] = true
	}
	return func(c *gin.Context) {
		if !allowed[role(c)] {
			h.fail(c, 403, "role kamu tidak punya akses ke fitur ini")
			return
		}
		c.Next()
	}
}

func (h *Handler) RequireSuperAdmin() gin.HandlerFunc {
	return func(c *gin.Context) {
		allowed, err := h.st.IsSuperAdmin(c.Request.Context(), uid(c))
		if err != nil {
			h.respondErr(c, err)
			return
		}
		if !allowed {
			h.fail(c, 403, "akses khusus admin platform")
			return
		}
		c.Next()
	}
}

func corsMiddleware(origins []string) gin.HandlerFunc {
	allowed := make(map[string]bool, len(origins))
	for _, o := range origins {
		allowed[o] = true
	}

	return func(c *gin.Context) {
		origin := c.GetHeader("Origin")
		if origin != "" && allowed[origin] {
			c.Header("Access-Control-Allow-Origin", origin)
			c.Header("Vary", "Origin")
			c.Header("Access-Control-Allow-Headers", "Authorization, Content-Type")
			c.Header("Access-Control-Allow-Methods", "GET, POST, PUT, PATCH, DELETE, OPTIONS")
		}
		if c.Request.Method == "OPTIONS" {
			c.AbortWithStatus(204)
			return
		}
		c.Next()
	}
}

func securityHeaders() gin.HandlerFunc {
	return func(c *gin.Context) {
		c.Header("X-Content-Type-Options", "nosniff")
		c.Header("X-Frame-Options", "DENY")
		c.Header("Referrer-Policy", "strict-origin-when-cross-origin")
		c.Header("Permissions-Policy", "geolocation=(self)")
		c.Next()
	}
}

// ---------- rate limiter sederhana (per IP, jendela tetap) ----------

type hit struct {
	count int
	reset time.Time
}

type limiter struct {
	mu     sync.Mutex
	hits   map[string]*hit
	max    int
	window time.Duration
}

func newLimiter(max int, window time.Duration) *limiter {
	return &limiter{hits: map[string]*hit{}, max: max, window: window}
}

func (l *limiter) middleware() gin.HandlerFunc {
	return l.by(func(c *gin.Context) string { return c.ClientIP() })
}

// perUser membatasi per akun (dipakai chat), supaya pengguna di balik proxy/NAT yang sama tidak saling memblokir.
func (l *limiter) perUser() gin.HandlerFunc {
	return l.by(func(c *gin.Context) string { return strconv.FormatInt(uid(c), 10) })
}

func (l *limiter) by(key func(*gin.Context) string) gin.HandlerFunc {
	return func(c *gin.Context) {
		ip := key(c)
		now := time.Now()
		l.mu.Lock()
		if len(l.hits) > 5000 {
			for k, v := range l.hits {
				if now.After(v.reset) {
					delete(l.hits, k)
				}
			}
		}
		h, ok := l.hits[ip]
		if !ok || now.After(h.reset) {
			h = &hit{reset: now.Add(l.window)}
			l.hits[ip] = h
		}
		h.count++
		blocked := h.count > l.max
		l.mu.Unlock()
		if blocked {
			c.AbortWithStatusJSON(429, gin.H{"error": "terlalu banyak percobaan, coba lagi sebentar"})
			return
		}
		c.Next()
	}
}
