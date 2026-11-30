package store

import (
	"context"
	"errors"
	"testing"
)

func TestMaskedReviewAuthorName(t *testing.T) {
	got := maskedName("Budi Santoso")
	want := "B*** S******"
	if got != want {
		t.Fatalf("maskedName() = %q, want %q", got, want)
	}
}

func TestCreateReviewRejectsRatingsOutsideOneToFive(t *testing.T) {
	st := &Store{}
	for _, rating := range []int{0, 6} {
		_, err := st.CreateReview(context.Background(), 1, 1, rating, "", true)
		var storeErr *Error
		if !errors.As(err, &storeErr) || storeErr.Kind != KindInvalid {
			t.Errorf("CreateReview(%d) error = %v, want invalid rating error", rating, err)
		}
	}
}
