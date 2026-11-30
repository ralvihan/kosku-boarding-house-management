package jobs

import (
	"context"
	"log"
	"time"

	"kosku/internal/store"
)

// StartJobs menjalankan penjadwal sederhana di background: tiap 6 jam membuat tagihan
// bulan ini dan bulan depan (kalau 7 hari lagi sudah masuk bulan baru) untuk semua kos.
// Aman dijalankan berulang karena tagihan duplikat dilewati oleh UNIQUE constraint.
func StartJobs(ctx context.Context, st *store.Store) {
	run := func() {
		now := time.Now()
		seen := map[string]bool{}
		for _, t := range []time.Time{now, now.AddDate(0, 0, 7)} {
			p := store.MonthOf(t)
			if seen[p] {
				continue
			}
			seen[p] = true
			n, err := st.GenerateInvoices(ctx, 0, p)
			if err != nil {
				log.Printf("jobs: gagal membuat tagihan %s: %v", p, err)
				continue
			}
			if n > 0 {
				log.Printf("jobs: %d tagihan baru untuk %s", n, p)
			}
		}
	}
	go func() {
		run()
		tk := time.NewTicker(6 * time.Hour)
		defer tk.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-tk.C:
				run()
			}
		}
	}()
}
