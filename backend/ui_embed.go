// Package web membawa hasil build frontend (Vue) di dalam binary Go.
//
// Folder dist/ diisi oleh skrip build (build.bat / build.sh). Saat development folder ini
// cuma berisi .gitkeep, jadi FS() mengembalikan nil dan server hanya melayani API
// (frontend dijalankan terpisah lewat `npm run dev`).
package main

import (
	"embed"
	"io/fs"
)

//go:embed all:dist
var embeddedUI embed.FS

// FS mengembalikan isi hasil build frontend, atau nil kalau belum di-build.
func uiFS() fs.FS {
	sub, err := fs.Sub(embeddedUI, "dist")
	if err != nil {
		return nil
	}
	if _, err := fs.Stat(sub, "index.html"); err != nil {
		return nil
	}
	return sub
}
