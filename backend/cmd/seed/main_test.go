package main

import (
	"image/png"
	"os"
	"path/filepath"
	"testing"
)

func TestEnsureDemoProofCreatesReadablePNG(t *testing.T) {
	dir := t.TempDir()
	if err := ensureDemoProof(dir); err != nil {
		t.Fatal(err)
	}

	f, err := os.Open(filepath.Join(dir, "demo-proof.png"))
	if err != nil {
		t.Fatal(err)
	}
	defer f.Close()

	img, err := png.Decode(f)
	if err != nil {
		t.Fatalf("decode generated proof: %v", err)
	}
	if got := img.Bounds().Size(); got.X != 720 || got.Y != 480 {
		t.Fatalf("unexpected demo proof dimensions: %v", got)
	}
}
