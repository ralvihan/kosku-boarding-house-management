package store

import (
	"math"
	"testing"
)

func TestDistanceKMUsesGeographicCoordinates(t *testing.T) {
	if got := distanceKM(0, 0, 0, 0); got != 0 {
		t.Fatalf("jarak koordinat yang sama = %v, ingin 0", got)
	}
	got := distanceKM(0, 0, 0, 1)
	if math.Abs(got-111.2) > 0.2 {
		t.Fatalf("jarak satu derajat bujur di ekuator = %.2f km, ingin sekitar 111.2 km", got)
	}
}
