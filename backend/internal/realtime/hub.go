// Package realtime = hub pesan in-memory untuk push ke browser (SSE).
// Satu proses server saja. Kalau nanti jalan di banyak instance, ganti isi Hub
// dengan Redis pub/sub tanpa mengubah pemanggilnya.
package realtime

import "sync"

type Event struct {
	Name string
	Data any
}

type Hub struct {
	mu   sync.RWMutex
	subs map[int64]map[chan Event]struct{}
}

func NewHub() *Hub { return &Hub{subs: map[int64]map[chan Event]struct{}{}} }

// Subscribe mendaftarkan satu koneksi milik userID (user bisa punya banyak tab).
func (h *Hub) Subscribe(userID int64) (<-chan Event, func()) {
	ch := make(chan Event, 32)
	h.mu.Lock()
	if h.subs[userID] == nil {
		h.subs[userID] = map[chan Event]struct{}{}
	}
	h.subs[userID][ch] = struct{}{}
	h.mu.Unlock()
	return ch, func() {
		h.mu.Lock()
		if set := h.subs[userID]; set != nil {
			delete(set, ch)
			if len(set) == 0 {
				delete(h.subs, userID)
			}
		}
		h.mu.Unlock()
	}
}

// Publish tidak pernah memblokir: koneksi yang lambat melewatkan event,
// klien akan sinkron lagi lewat load ulang saat reconnect.
func (h *Hub) Publish(userID int64, ev Event) {
	h.mu.RLock()
	defer h.mu.RUnlock()
	for ch := range h.subs[userID] {
		select {
		case ch <- ev:
		default:
		}
	}
}
