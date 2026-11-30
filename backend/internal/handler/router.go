package handler

import (
	"io/fs"
	"time"

	"github.com/gin-gonic/gin"
	"kosku/internal/config"
	"kosku/internal/store"
)

func NewRouter(cfg *config.Config, st *store.Store, fsys fs.FS) *gin.Engine {
	r := gin.New()
	r.Use(gin.Logger(), gin.Recovery(), corsMiddleware(cfg.CORSOrigins), securityHeaders())
	// Di production di belakang reverse proxy (Nginx/Caddy), ganti dengan IP proxy-nya.
	_ = r.SetTrustedProxies(nil)

	h := NewHandler(cfg, st)
	limit := newLimiter(20, time.Minute).middleware()

	api := r.Group("/api")
	api.GET("/health", func(c *gin.Context) { c.JSON(200, gin.H{"status": "ok"}) })

	public := api.Group("/public", newLimiter(60, time.Minute).middleware())
	public.GET("/campuses", h.ListCampuses)
	public.GET("/kos/featured", h.ListFeaturedPublicKos)
	public.GET("/kos", h.ListPublicKos)
	public.GET("/kos/:slug", h.PublicKosDetail)
	public.GET("/kos/:slug/reviews", h.OptionalAuth(), h.PublicKosReviews)
	public.POST("/kos/:slug/promotion/:event", h.RecordPromotionEvent)
	// foto di luar limiter 60/menit: satu halaman landing bisa memuat puluhan gambar
	api.GET("/public/kos-photos/:file", newLimiter(600, time.Minute).middleware(), h.PublicKosPhoto)
	api.GET("/public/avatars/:file", newLimiter(600, time.Minute).middleware(), h.PublicAvatar)

	a := api.Group("/auth", limit)
	a.POST("/register", h.Register)
	a.POST("/login", h.Login)
	a.POST("/refresh", h.Refresh)
	a.POST("/logout", h.Logout)

	authed := api.Group("", h.AuthRequired())
	authed.GET("/me", h.Me)
	authed.PUT("/me/profile", h.UpdateProfile)
	authed.PUT("/me/password", h.ChangePassword)
	authed.POST("/me/avatar", h.UploadAvatar)
	authed.GET("/me/kos", h.MyKos)
	authed.POST("/kos", h.CreateKos)
	authed.POST("/invites/accept", h.AcceptInvite)
	authed.GET("/me/kos/requests", h.MyKosRequests)
	authed.POST("/me/kos/:id/photos", h.UploadPendingKosPhoto)

	authed.GET("/me/notifications", h.ListNotifications)
	authed.POST("/me/notifications-read-all", h.ReadAllNotifications)
	authed.POST("/me/notifications/:id/read", h.ReadNotification)
	authed.GET("/me/stream", h.Stream)

	owner := h.Require("owner")
	staff := h.Require("owner", "manager")
	resident := h.Require("resident")
	platformAdmin := h.RequireSuperAdmin()

	admin := authed.Group("/admin", platformAdmin)
	admin.GET("/kos", h.ListPlatformKos)
	admin.GET("/promotions", h.ListKosPromotions)
	admin.GET("/promotion-metrics", h.GetPromotionAnalytics)
	admin.GET("/promotions/:id/proof", h.KosPromotionProof)
	admin.POST("/promotions/:id/decide", h.DecideKosPromotion)
	admin.GET("/promotion-settings", h.GetPromotionSettings)
	admin.PUT("/promotion-settings", h.UpdatePromotionSettings)
	admin.GET("/kos-requests/count", h.KosRegistrationRequestCount)
	admin.GET("/kos-requests", h.ListKosRegistrationRequests)
	admin.POST("/kos-requests/:id/decide", h.DecideKosRegistration)

	// Semua route di bawah ini wajib lewat KosScope = isolasi per kos.
	k := authed.Group("/kos/:kosID", h.KosScope())
	k.GET("", h.GetKos)
	k.PUT("", owner, h.UpdateKos)
	k.GET("/summary", staff, h.Summary)
	k.POST("/notifications/read", h.ReadKosNotifications)
	k.GET("/promotion", owner, h.KosPromotionOverview)
	k.POST("/promotion", owner, h.SubmitKosPromotion)

	k.GET("/members", owner, h.ListMembers)
	k.DELETE("/members/:userID", owner, h.RemoveManager)
	k.POST("/invites", owner, h.CreateInvite)

	k.GET("/room-types", staff, h.ListRoomTypes)
	k.POST("/room-types", owner, h.CreateRoomType)
	k.PUT("/room-types/:id", owner, h.UpdateRoomType)
	k.DELETE("/room-types/:id", owner, h.DeleteRoomType)
	k.GET("/rooms", staff, h.ListRooms)
	k.POST("/rooms", staff, h.CreateRoom)
	k.PATCH("/rooms/:id", staff, h.SetRoomStatus)

	k.GET("/tenancies", staff, h.ListTenancies)
	k.POST("/tenancies", staff, h.CreateTenancy)
	k.POST("/tenancies/:id/end", staff, h.EndTenancy)
	k.DELETE("/tenancies/:id/access", staff, h.RevokeResidentAccess)

	k.POST("/billing/generate", staff, h.GenerateInvoices)
	k.GET("/invoices", staff, h.ListInvoices)
	k.POST("/invoices/:id/adjust", staff, h.AdjustInvoice)
	k.POST("/invoices/:id/cash", staff, h.RecordCash)
	k.GET("/adjustments", staff, h.ListAdjustments)
	k.POST("/adjustments/:id/decide", owner, h.DecideAdjustment)

	k.GET("/payments", staff, h.ListPayments)
	k.POST("/payments/:id/confirm", staff, h.ConfirmPayment)
	k.POST("/payments/:id/reject", staff, h.RejectPayment)
	k.GET("/payments/:id/proof", h.ProofFile) // cek akses di dalam handler

	k.GET("/requests", staff, h.ListRequests)
	k.POST("/requests/:id/decide", staff, h.DecideRequest)

	k.GET("/photos", staff, h.ListKosPhotos)
	k.POST("/photos", staff, h.UploadKosPhoto)
	k.DELETE("/photos/:id", staff, h.DeleteKosPhoto)

	// obrolan live per kos: KosScope = hanya anggota kos ini; chatGuard = penghuni aktif
	k.GET("/chat", h.ListChat)
	k.POST("/chat", newLimiter(30, time.Minute).perUser(), h.PostChat)
	k.POST("/chat/read", h.MarkChatRead)

	k.GET("/announcements", h.ListAnnouncements)
	k.POST("/announcements", staff, h.CreateAnnouncement)
	k.PUT("/announcements/:id", staff, h.UpdateAnnouncement)
	k.DELETE("/announcements/:id", staff, h.DeleteAnnouncement)

	k.POST("/reviews", resident, h.CreateReview)
	k.PATCH("/reviews/:id/name", h.SetReviewNameVisibility)
	k.PATCH("/reviews/:id/avatar", h.SetReviewAvatarVisibility)
	k.DELETE("/reviews/:id", h.DeleteReview)
	k.POST("/reviews/:id/like", h.LikeReview)
	k.DELETE("/reviews/:id/like", h.UnlikeReview)
	k.POST("/reviews/:id/reply", owner, h.CreateReviewReply)
	k.DELETE("/reviews/:id/reply", owner, h.DeleteReviewReply)

	k.GET("/my/tenancy", resident, h.MyTenancy)
	k.PATCH("/my/directory-visibility", resident, h.SetDirectoryVisibility)
	k.GET("/residents", h.ListResidentDirectory)
	k.GET("/my/invoices", resident, h.MyInvoices)
	k.POST("/my/invoices/:id/pay", resident, h.PayInvoice)
	k.GET("/my/requests", resident, h.MyRequests)
	k.POST("/my/requests", resident, h.CreateRequest)

	// Frontend hasil build ikut dilayani dari binary yang sama (kalau sudah di-build).
	if fsys != nil {
		r.NoRoute(SpaHandler(fsys))
	}

	return r
}
