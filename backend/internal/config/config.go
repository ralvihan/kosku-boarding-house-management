package config

import (
	"fmt"
	"os"
	"strconv"
	"strings"
	"time"

	"github.com/joho/godotenv"
)

type Config struct {
	Port        string
	DSN         string
	JWTSecret   string
	AccessTTL   time.Duration
	RefreshTTL  time.Duration
	UploadDir   string
	CORSOrigins []string
}

func LoadConfig() (*Config, error) {
	for _, p := range []string{".env", "../.env"} {
		if _, err := os.Stat(p); err == nil {
			_ = godotenv.Load(p)
			break
		}
	}

	cfg := &Config{
		Port:       envStr("PORT", "8080"),
		DSN:        os.Getenv("DB_DSN"),
		JWTSecret:  os.Getenv("JWT_SECRET"),
		AccessTTL:  time.Duration(envInt("ACCESS_TTL_MINUTES", 15)) * time.Minute,
		RefreshTTL: time.Duration(envInt("REFRESH_TTL_DAYS", 30)) * 24 * time.Hour,
		UploadDir:  envStr("UPLOAD_DIR", "./uploads"),
	}
	for _, o := range strings.Split(envStr("CORS_ORIGINS", "http://localhost:5173"), ",") {
		if o = strings.TrimSpace(o); o != "" {
			cfg.CORSOrigins = append(cfg.CORSOrigins, o)
		}
	}
	if cfg.DSN == "" {
		return nil, fmt.Errorf("DB_DSN wajib diisi")
	}
	if len(cfg.JWTSecret) < 32 {
		return nil, fmt.Errorf("JWT_SECRET minimal 32 karakter")
	}
	if strings.HasPrefix(cfg.JWTSecret, "ganti-dengan") {
		return nil, fmt.Errorf("JWT_SECRET masih nilai contoh, ganti dengan string acak")
	}
	return cfg, nil
}

func envStr(key, def string) string {
	if v := os.Getenv(key); v != "" {
		return v
	}
	return def
}

func envInt(key string, def int) int {
	if v := os.Getenv(key); v != "" {
		if n, err := strconv.Atoi(v); err == nil && n > 0 {
			return n
		}
	}
	return def
}
