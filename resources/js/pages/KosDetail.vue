<script setup>
import { Star } from '@lucide/vue';
import DataKosong from '@/components/kosku/DataKosong.vue';
import Bintang from '@/components/kosku/Bintang.vue';
import { konfirmasi } from '@/services/konfirmasi';
import { tanggal } from '@/lib/waktu';
import { ThumbsUp, ArrowUpRight, ChevronLeft } from '@lucide/vue';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { sessionApi as api } from '@/services/sessionApi';
import PhotoCarousel from '@/components/kosku/PhotoCarousel.vue';
import { jarakDariKamu, mintaLokasi, posisi } from '@/services/lokasi';
import PublicNavbar from '@/components/kosku/PublicNavbar.vue';
import { genderLabel, rupiah, waLink } from '@/services/format';

const props = defineProps({
    slug: { type: String, required: true },
    kos: { type: Object, required: true },
    onlyReviews: { type: Boolean, default: false },
});

const publicNavLinks = [
    { to: '/about', label: 'Tentang' },
    { to: '/recommendations', label: 'Kos' },
    { to: '/how-it-works', label: 'Cara kerja' },
];
const kos = ref(props.kos);
const loading = ref(true);
const error = ref('');
const reviews = ref([]);
const reviewDistribution = ref([]);
const reviewCount = ref(0);
const reviewAverage = ref(0);
const reviewAccess = reactive({
    can_review: false,
    can_like: false,
    can_reply: false,
});
const reviewLoading = ref(false);
const reviewError = ref('');
const reviewSaving = ref(false);
const reviewRatingFilter = ref(0);
const reviewHasMore = ref(false);
const replySaving = ref(false);
const reviewForm = reactive({ rating: 5, comment: '', author_hidden: true, avatar_hidden: false });
const replyDrafts = reactive({});

const u = (id) =>
    `https://images.unsplash.com/photo-${id}?auto=format&fit=crop&w=1400&q=80`;
const STOCK = [
    u('1522708323590-d24dbb6b0267'),
    u('1502672260266-1c1ef2d93688'),
    u('1560448204-e02f11c3d0e2'),
    u('1493809842364-78817add7ffb'),
    u('1555854877-bab0e564b8d5'),
    u('1540518614846-7eded433c457'),
];

const images = computed(() => {
    if (!kos.value) return [];
    if (kos.value.photos?.length) return kos.value.photos;
    const i = kos.value.id;
    return [0, 1, 2].map((j) => STOCK[(i + j) % STOCK.length]);
});
const wa = computed(() =>
    waLink(
        kos.value?.contact_phone,
        `Halo, saya tertarik dengan ${kos.value?.name} di KosKu. Apakah masih ada kamar kosong?`,
    ),
);
const mapUrl = computed(() => {
    const k = kos.value;
    if (!k) return '';
    if (k.latitude != null && k.longitude != null)
        return `https://www.google.com/maps?q=${k.latitude},${k.longitude}`;
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${k.name}, ${k.address}, ${k.city}`)}`;
});
const rules = computed(() =>
    (kos.value?.rules || '')
        .split(/\n+|(?<=\.)\s+/)
        .map((r) => r.trim())
        .filter(Boolean),
);

async function load() {
    loading.value = true;
    error.value = '';
    kos.value = null;
    reviews.value = [];
    reviewDistribution.value = [];
    reviewCount.value = 0;
    reviewAverage.value = 0;
    reviewError.value = '';
    Object.assign(reviewAccess, {
        can_review: false,
        can_like: false,
        can_reply: false,
    });
    try {
        kos.value = props.kos;
        await loadReviews();
        if (!props.onlyReviews) {
            api.post(
                `/public/kos/${encodeURIComponent(props.slug)}/promotion/view`,
            ).catch(() => {});
        }
    } catch (e) {
        error.value = e.message;
    } finally {
        loading.value = false;
    }
}

async function loadReviews(reset = true) {
    reviewLoading.value = true;
    reviewError.value = '';
    Object.assign(reviewAccess, {
        can_review: false,
        can_like: false,
        can_reply: false,
    });
    try {
        const params = new URLSearchParams();
        if (reviewRatingFilter.value)
            params.set('rating', String(reviewRatingFilter.value));
        if (!reset && reviews.value.length)
            params.set('before_id', String(reviews.value.at(-1).id));
        const query = params.toString();
        const result = await api.get(
            `/public/kos/${encodeURIComponent(props.slug)}/reviews${query ? `?${query}` : ''}`,
        );
        const items = result.items || [];
        reviews.value = reset ? items : [...reviews.value, ...items];
        reviewHasMore.value = items.length === 3;
        reviewDistribution.value = result.rating_distribution || [];
        reviewCount.value = result.review_count || 0;
        reviewAverage.value = result.average_rating || 0;
        reviewAccess.can_review = result.can_review;
        reviewAccess.can_like = result.can_like;
        reviewAccess.can_reply = result.can_reply;
    } catch (e) {
        reviewError.value = e.message;
    } finally {
        reviewLoading.value = false;
    }
}

function ratingPercent(count) {
    return reviewCount.value
        ? Math.round((count / reviewCount.value) * 100)
        : 0;
}

function recordPromotionClick() {
    api.post(
        `/public/kos/${encodeURIComponent(props.slug)}/promotion/click`,
    ).catch(() => {});
}

async function submitReview() {
    if (!kos.value) return;
    reviewSaving.value = true;
    reviewError.value = '';
    try {
        await api.post(`/kos/${kos.value.id}/reviews`, reviewForm);
        reviewForm.rating = 5;
        reviewForm.comment = '';
        reviewForm.author_hidden = true;
        reviewForm.avatar_hidden = false;
        await loadReviews();
    } catch (e) {
        reviewError.value = e.message;
    } finally {
        reviewSaving.value = false;
    }
}

async function toggleLike(review) {
    if (!kos.value) return;
    reviewError.value = '';
    try {
        const path = `/kos/${kos.value.id}/reviews/${review.id}/like`;
        if (review.liked_by_me) await api.delete(path);
        else await api.post(path);
        await loadReviews();
    } catch (e) {
        reviewError.value = e.message;
    }
}

async function deleteReview(review) {
    if (
        !kos.value ||
        !await konfirmasi(
            'Hapus ulasan ini? Kamu bisa membuat ulasan baru selama masih menjadi penghuni aktif.',
        )
    )
        return;
    reviewError.value = '';
    try {
        await api.delete(`/kos/${kos.value.id}/reviews/${review.id}`);
        await loadReviews();
    } catch (e) {
        reviewError.value = e.message;
    }
}

async function submitReply(review) {
    if (!kos.value) return;
    replySaving.value = true;
    reviewError.value = '';
    try {
        await api.post(`/kos/${kos.value.id}/reviews/${review.id}/reply`, {
            reply: replyDrafts[review.id] || '',
        });
        replyDrafts[review.id] = '';
        await loadReviews();
    } catch (e) {
        reviewError.value = e.message;
    } finally {
        replySaving.value = false;
    }
}

async function deleteReply(review) {
    if (!kos.value || !await konfirmasi('Hapus balasan pemilik?')) return;
    reviewError.value = '';
    try {
        await api.delete(`/kos/${kos.value.id}/reviews/${review.id}/reply`);
        await loadReviews();
    } catch (e) {
        reviewError.value = e.message;
    }
}
function kembali() {
    if (window.history.length > 1) window.history.back();
    else router.visit('/find');
}

onMounted(async () => {
    if (!props.onlyReviews) mintaLokasi();
    await load();
    if (window.location.hash === '#reviews') {
        await nextTick();
        document.getElementById('reviews')?.scrollIntoView({ behavior: 'smooth' });
    }
});
watch(() => props.slug, load);
</script>

<template>
    <Head :title="onlyReviews ? 'Ulasan' : `${kos.name} · KosKu`" />
    <component :is="onlyReviews ? 'div' : 'main'" class="kd" :class="{ 'kd-embed': onlyReviews }">
        <PublicNavbar v-if="!onlyReviews" :links="publicNavLinks" />

        <a v-if="!onlyReviews" href="/find" class="kd-back back-link" @click.prevent="kembali"><ChevronLeft class="size-4" aria-hidden="true" />Kembali</a>

        <p v-if="loading" class="kd-state">Memuat detail kos...</p>
        <div v-else-if="error" class="kd-state">
            <p>{{ error }}</p>
            <Link href="/" class="kd-pill dark">Ke beranda</Link>
        </div>

        <template v-else-if="kos">
            <template v-if="!onlyReviews">
            <div class="kd-head">
                <h2>Detail kos</h2>
                <p>Lihat foto, harga, fasilitas, dan ulasan penghuni sebelum menghubungi pemilik.</p>
            </div>
            <section class="kd-top">
                <div class="kd-gallery">
                    <PhotoCarousel
                        :images="images"
                        :alt="kos.name"
                        arrows
                        style="--pc-dots-bottom: 18px"
                    />
                </div>

                <aside class="kd-side">
                    <div class="kd-badges">
                        <span class="kd-badge">{{
                            genderLabel[kos.gender_type] || 'Campur'
                        }}</span>
                        <span class="kd-badge hot"
                            ><Bintang class="inline size-[1em] align-[-0.125em]" aria-hidden="true" fill="currentColor" /> {{ Number(kos.rating).toFixed(1) }}
                            <small v-if="kos.review_count"
                                >({{ kos.review_count }})</small
                            ></span
                        >
                    </div>
                    <h1>{{ kos.name }}</h1>
                    <p class="kd-addr">
                        <svg
                            width="15"
                            height="15"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            aria-hidden="true"
                        >
                            <path
                                d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"
                            />
                            <circle cx="12" cy="10" r="3" />
                        </svg>
                        <span
                            >{{ kos.address
                            }}<template v-if="kos.district"
                                >, {{ kos.district }}</template
                            >, {{ kos.city }}</span
                        >
                    </p>
                    <p v-if="jarakDariKamu(kos)" class="kd-addr"><strong>{{ jarakDariKamu(kos) }}</strong></p>
                    <button v-else-if="!posisi && kos.latitude != null" type="button" class="kd-jarak" @click="mintaLokasi">Aktifkan lokasi untuk lihat jarak</button>
                    <div class="kd-price">
                        <small>Mulai dari</small
                        ><strong>{{ rupiah(kos.min_price) }}</strong
                        ><small>/ bulan</small>
                    </div>
                    <dl class="kd-facts">
                        <div>
                            <dt>Kamar kosong</dt>
                            <dd>{{ kos.available_rooms }}</dd>
                        </div>
                        <div>
                            <dt>Total kamar</dt>
                            <dd>{{ kos.room_count }}</dd>
                        </div>
                        <div v-if="kos.min_size > 0">
                            <dt>Luas mulai</dt>
                            <dd>{{ Math.round(kos.min_size) }} m²</dd>
                        </div>
                    </dl>
                    <a
                        v-if="wa"
                        :href="wa"
                        target="_blank"
                        rel="noopener"
                        class="kd-cta"
                        @click="recordPromotionClick"
                        >Hubungi pemilik via WhatsApp</a
                    >
                    <a
                        v-if="kos.contact_phone"
                        :href="`tel:${kos.contact_phone}`"
                        class="kd-cta ghost"
                        >Telepon {{ kos.contact_phone }}</a
                    >
                    <a
                        :href="mapUrl"
                        target="_blank"
                        rel="noopener"
                        class="kd-cta ghost"
                        @click="recordPromotionClick"
                        >Buka di Google Maps <ArrowUpRight class="inline size-[1em] align-[-0.125em]" aria-hidden="true" /></a
                    >
                </aside>
            </section>

            <section v-if="kos.description" class="kd-block">
                <h2>Tentang kos ini</h2>
                <p class="kd-desc">{{ kos.description }}</p>
            </section>

            <section v-if="kos.facilities.length" class="kd-block">
                <h2>Fasilitas</h2>
                <ul class="kd-chips">
                    <li v-for="f in kos.facilities" :key="f">{{ f }}</li>
                </ul>
            </section>

            <section class="kd-block">
                <h2>Tipe kamar</h2>
                <p v-if="!kos.room_types.length" class="kd-muted">
                    Pemilik belum menambahkan tipe kamar.
                </p>
                <div class="kd-rooms">
                    <article
                        v-for="t in kos.room_types"
                        :key="t.id"
                        class="kd-room"
                    >
                        <div class="kd-room-top">
                            <h3>{{ t.name }}</h3>
                            <span
                                class="kd-avail"
                                :class="{ none: !t.available_rooms }"
                                >{{
                                    t.available_rooms
                                        ? `${t.available_rooms} kamar kosong`
                                        : 'Penuh'
                                }}</span
                            >
                        </div>
                        <p v-if="t.description" class="kd-muted">
                            {{ t.description }}
                        </p>
                        <div class="kd-room-foot">
                            <span v-if="t.size_m2">{{ t.size_m2 }} m²</span>
                            <strong
                                >{{ rupiah(t.price_monthly)
                                }}<small> / bulan</small></strong
                            >
                        </div>
                    </article>
                </div>
            </section>

            <section v-if="rules.length" class="kd-block">
                <h2>Peraturan kos</h2>
                <ul class="kd-rules">
                    <li v-for="(r, i) in rules" :key="i">{{ r }}</li>
                </ul>
            </section>

            </template>

            <section id="reviews" class="kd-block kd-reviews">
                <div class="kd-review-heading">
                    <div>
                        <h2>Ulasan penghuni</h2>
                        <p class="kd-muted">
                            {{ reviewCount }} ulasan dari penghuni kos
                        </p>
                    </div>
                </div>

                <div class="kd-review-overview">
                    <div class="kd-review-score">
                        <strong>{{ reviewAverage.toFixed(1) }}</strong>
                        <span
                            class="kd-review-stars"
                            aria-label="Rata-rata rating"
                        >
                            <span
                                v-for="star in 5"
                                :key="star"
                                :class="{
                                    active: star <= Math.round(reviewAverage),
                                }"
                                ><Bintang class="inline size-[1em] align-[-0.125em]" aria-hidden="true" fill="currentColor" /></span
                            >
                        </span>
                        <small>{{ reviewCount }} ulasan</small>
                    </div>

                    <div class="kd-rating-summary">
                        <div
                            v-for="bucket in reviewDistribution"
                            :key="bucket.rating"
                            class="kd-rating-row"
                        >
                            <span>{{ bucket.rating }} <Bintang class="inline size-[1em] align-[-0.125em]" aria-hidden="true" fill="currentColor" /></span>
                            <span class="kd-rating-track"
                                ><i
                                    :style="{
                                        width: `${ratingPercent(bucket.count)}%`,
                                    }"
                                ></i
                            ></span>
                            <small>{{ bucket.count }}</small>
                        </div>
                    </div>
                </div>
                <div
                    class="kd-review-filters"
                    role="group"
                    aria-label="Filter ulasan berdasarkan bintang"
                >
                    <button
                        type="button"
                        :class="{ active: reviewRatingFilter === 0 }"
                        @click="
                            reviewRatingFilter = 0;
                            loadReviews(true);
                        "
                    >
                        Semua
                    </button>
                    <button
                        v-for="star in [5, 4, 3, 2, 1]"
                        :key="star"
                        type="button"
                        :class="{ active: reviewRatingFilter === star }"
                        @click="
                            reviewRatingFilter = star;
                            loadReviews(true);
                        "
                    >
                        {{ star }} <Bintang class="inline size-[1em] align-[-0.125em]" aria-hidden="true" fill="currentColor" />
                    </button>
                </div>

                <p v-if="reviewError" class="kd-review-error">
                    {{ reviewError }}
                </p>
                <p v-if="reviewLoading" class="kd-muted">Memuat ulasan...</p>

                <form
                    v-if="reviewAccess.can_review"
                    class="kd-review-form"
                    @submit.prevent="submitReview"
                >
                    <h3>Tulis ulasan</h3>
                    <div
                        class="kd-review-picker"
                        role="group"
                        aria-label="Pilih rating 1 sampai 5"
                    >
                        <button
                            v-for="star in 5"
                            :key="star"
                            type="button"
                            :aria-label="`${star} bintang`"
                            :aria-pressed="reviewForm.rating === star"
                            :class="{ active: star <= reviewForm.rating }"
                            @click="reviewForm.rating = star"
                        >
                            <Bintang class="inline size-[1em] align-[-0.125em]" aria-hidden="true" fill="currentColor" />
                        </button>
                    </div>
                    <label
                        >Pengalamanmu
                        <textarea
                            v-model.trim="reviewForm.comment"
                            maxlength="2000"
                            rows="3"
                            placeholder="Ceritakan pengalaman tinggal di kos ini (opsional)"
                        ></textarea>
                    </label>
                    <label class="kd-review-checkbox"
                        ><input
                            v-model="reviewForm.author_hidden"
                            type="checkbox"
                        />
                        Samarkan nama saya</label
                    >
                    <label class="kd-review-checkbox"
                        ><input v-model="reviewForm.avatar_hidden" type="checkbox" />
                        Blur foto saya</label
                    >
                    <small class="kd-muted">Pilihan nama dan foto tidak bisa diubah setelah ulasan dikirim.</small>
                    <button class="kd-cta" :disabled="reviewSaving">
                        {{ reviewSaving ? 'Mengirim...' : 'Kirim ulasan' }}
                    </button>
                </form>
                <div
                    v-if="!reviewLoading && !reviews.length"
                    class="kd-review-empty"
                ><DataKosong :ikon="Star">Belum ada ulasan untuk kos ini.</DataKosong></div>
                <div class="kd-review-list">
                    <article
                        v-for="review in reviews"
                        :key="review.id"
                        class="kd-review"
                    >
                        <div class="kd-review-top">
                            <div class="kd-review-author">
                                <div
                                    class="kd-review-avatar"
                                    :class="{ blurred: review.avatar_hidden }"
                                >
                                    <img
                                        v-if="review.author_avatar_url"
                                        :src="review.author_avatar_url"
                                        alt=""
                                    />
                                    <span v-else>{{
                                        review.author_name
                                            .trim()
                                            .split(/\s+/)
                                            .slice(0, 2)
                                            .map((part) => part[0])
                                            .join('')
                                            .toUpperCase()
                                    }}</span>
                                </div>
                                <div>
                                    <strong>{{ review.author_name }}</strong>
                                    <small v-if="review.created_at">{{ tanggal(review.created_at) }}</small>
                                </div>
                            </div>
                            <div
                                class="kd-review-stars"
                                :aria-label="`${review.rating} dari 5 bintang`"
                            >
                                <span
                                    v-for="star in 5"
                                    :key="star"
                                    :class="{ active: star <= review.rating }"
                                    ><Bintang class="inline size-[1em] align-[-0.125em]" aria-hidden="true" fill="currentColor" /></span
                                >
                            </div>
                        </div>
                        <p v-if="review.comment" class="kd-review-comment">
                            {{ review.comment }}
                        </p>
                        <div class="kd-review-actions">
                            <button
                                v-if="reviewAccess.can_like"
                                type="button"
                                :class="{ liked: review.liked_by_me }"
                                @click="toggleLike(review)"
                            >
                                <ThumbsUp class="inline size-[1em] align-[-0.125em]" aria-hidden="true" :fill="review.liked_by_me ? 'currentColor' : 'none'" />
                                {{ review.liked_by_me ? 'Disukai' : 'Suka' }}
                                · {{ review.like_count }}
                            </button>
                            <button
                                v-if="review.is_mine"
                                type="button"
                                class="kd-review-delete"
                                @click="deleteReview(review)"
                            >
                                Hapus ulasan
                            </button>
                        </div>
                        <div v-if="review.owner_reply" class="kd-owner-reply">
                            <div class="kd-owner-reply-heading">
                                <strong>Balasan pemilik</strong
                                ><small v-if="review.owner_reply_at">{{
                                    tanggal(review.owner_reply_at)
                                }}</small>
                            </div>
                            <p>{{ review.owner_reply }}</p>
                            <button
                                v-if="reviewAccess.can_reply"
                                type="button"
                                @click="deleteReply(review)"
                            >
                                Hapus balasan
                            </button>
                        </div>
                        <form
                            v-else-if="reviewAccess.can_reply"
                            class="kd-reply-form"
                            @submit.prevent="submitReply(review)"
                        >
                            <label
                                >Balas ulasan
                                <textarea
                                    v-model.trim="replyDrafts[review.id]"
                                    maxlength="2000"
                                    rows="2"
                                    placeholder="Tulis balasan sebagai pemilik"
                                ></textarea>
                            </label>
                            <button
                                class="btn btn-sm btn-primary btn-send"
                                :disabled="
                                    replySaving ||
                                    !(replyDrafts[review.id] || '').trim()
                                "
                            >
                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="m22 2-7 20-4-9-9-4Z" />
                                    <path d="M22 2 11 13" />
                                </svg>
                                <span>{{
                                    replySaving
                                        ? 'Mengirim...'
                                        : 'Kirim balasan'
                                }}</span>
                            </button>
                        </form>
                    </article>
                </div>
                <button
                    v-if="reviewHasMore"
                    type="button"
                    class="kd-review-more"
                    :disabled="reviewLoading"
                    @click="loadReviews(false)"
                >
                    {{ reviewLoading ? 'Memuat...' : 'Lihat ulasan lain' }}
                </button>
            </section>

            <section v-if="!onlyReviews" class="kd-block kd-cta-band">
                <div>
                    <h2>Tertarik tinggal di sini?</h2>
                    <p class="kd-muted">
                        Hubungi pemilik untuk survei lokasi atau tanya
                        ketersediaan kamar.
                    </p>
                </div>
                <a
                    v-if="wa"
                    :href="wa"
                    target="_blank"
                    rel="noopener"
                    class="kd-cta"
                    @click="recordPromotionClick"
                    >Hubungi pemilik</a
                >
            </section>
        </template>
    </component>
</template>

<style scoped>
.kd {
    --accent: #d9623b;
    --ink: #1d1b19;
    --muted: #7a7570;
    --soft: #f6f5f3;
    --line: #ece9e5;
    max-width: none;
    margin: 0;
    padding: 22px clamp(16px, 2.4vw, 36px) 52px;
    background: #fff;
    color: var(--ink);
    box-shadow: 0 0 0 100vmax #fff;
    clip-path: inset(0 -100vmax);
    font-family: var(--font-sans);
}
.kd a {
    text-decoration: none;
}
.kd-pill {
    display: inline-flex;
    height: 42px;
    align-items: center;
    padding: 0 1.25rem;
    border-radius: 999px;
    background: #e4e1dd;
    color: var(--ink);
    font-size: 0.76rem;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.kd-pill.dark {
    background: var(--ink);
    color: #fff;
}
.kd-back {
    display: inline-block;
    margin-bottom: 16px;
    color: var(--muted);
    font-size: 0.84rem;
    font-weight: 600;
}
.kd-back:hover {
    color: var(--accent);
}
.kd-state {
    display: grid;
    justify-items: center;
    gap: 14px;
    padding: 90px 0;
    color: var(--muted);
    text-align: center;
}

.kd-head {
    margin-bottom: 18px;
}
.kd-head h2 {
    margin: 0;
    font-size: 1.5rem;
    font-weight: 700;
    letter-spacing: -0.02em;
}
.kd-head p {
    margin: 4px 0 0;
    color: var(--muted);
    font-size: 0.86rem;
}
.kd-top {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr);
    gap: 22px;
    align-items: start;
}
.kd-gallery {
    aspect-ratio: 4 / 3;
    overflow: hidden;
    border-radius: 24px;
}
.kd-side {
    display: grid;
    gap: 11px;
    padding: 22px;
    border-radius: 24px;
    background: var(--soft);
}
.kd-badges {
    display: flex;
    gap: 8px;
}
.kd-badge {
    padding: 5px 13px;
    border-radius: 999px;
    background: #fff;
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}
.kd-badge.hot {
    background: var(--accent);
    color: #fff;
}
.kd-badge small {
    opacity: 0.85;
}
.kd h1 {
    margin: 4px 0 0;
    font-size: clamp(1.6rem, 3vw, 2.2rem);
    font-weight: 600;
    letter-spacing: -0.035em;
    line-height: 1.15;
}
.kd-addr {
    display: flex;
    gap: 7px;
    margin: 0;
    color: var(--muted);
    font-size: 0.86rem;
    line-height: 1.45;
}
.kd-addr svg {
    flex-shrink: 0;
    margin-top: 2px;
    color: var(--accent);
}
.kd-jarak {
    justify-self: start;
    padding: 0;
    border: 0;
    background: none;
    color: var(--accent);
    font: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    text-decoration: underline;
    cursor: pointer;
}
.kd-price {
    display: flex;
    align-items: baseline;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 6px;
}
.kd-price strong {
    font-size: 1.7rem;
    font-weight: 700;
    letter-spacing: -0.02em;
}
.kd-price small,
.kd-muted {
    color: var(--muted);
    font-size: 0.8rem;
}
.kd-facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(90px, 1fr));
    gap: 10px;
    margin: 0;
    padding: 14px 0;
    border-block: 1px solid var(--line);
}
.kd-facts dt {
    color: var(--muted);
    font-size: 0.72rem;
}
.kd-facts dd {
    margin: 2px 0 0;
    font-size: 1.05rem;
    font-weight: 700;
}
.kd-cta {
    display: flex;
    height: 50px;
    align-items: center;
    justify-content: center;
    padding: 0 1.4rem;
    border-radius: 999px;
    background: var(--accent);
    color: #fff;
    font-size: 0.88rem;
    font-weight: 700;
    transition:
        filter 0.15s,
        transform 0.15s;
}
.kd-cta:hover {
    filter: brightness(1.06);
    transform: translateY(-1px);
}
.kd-cta.ghost {
    background: #fff;
    color: var(--ink);
    border: 1px solid var(--line);
}

.kd-block {
    margin-top: 36px;
}
.kd-block h2 {
    margin: 0 0 12px;
    font-size: 1.25rem;
    font-weight: 600;
    letter-spacing: -0.03em;
}
.kd-desc {
    max-width: 760px;
    margin: 0;
    color: #4a4642;
    font-size: 0.95rem;
    line-height: 1.7;
    white-space: pre-line;
}
.kd-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin: 0;
    padding: 0;
    list-style: none;
}
.kd-chips li {
    padding: 9px 18px;
    border-radius: 999px;
    background: var(--soft);
    font-size: 0.84rem;
    font-weight: 500;
}
.kd-rooms {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr));
    gap: 14px;
}
.kd-room {
    display: grid;
    gap: 9px;
    align-content: start;
    padding: 18px;
    border: 1px solid var(--line);
    border-radius: 18px;
}
.kd-room-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.kd-room h3 {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 600;
}
.kd-room p {
    margin: 0;
    line-height: 1.5;
}
.kd-avail {
    padding: 4px 11px;
    border-radius: 999px;
    background: #e6f6ec;
    color: #1f8a4c;
    font-size: 0.7rem;
    font-weight: 700;
    white-space: nowrap;
}
.kd-avail.none {
    background: #f0ede9;
    color: var(--muted);
}
.kd-room-foot {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    color: var(--muted);
    font-size: 0.82rem;
}
.kd-room-foot strong {
    color: var(--ink);
    font-size: 1.05rem;
}
.kd-room-foot small {
    color: var(--muted);
    font-weight: 400;
}
.kd-rules {
    display: grid;
    gap: 8px;
    margin: 0;
    padding-left: 1.2rem;
    color: #4a4642;
    font-size: 0.92rem;
    line-height: 1.55;
}
.kd-cta-band {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 14px;
    padding: 22px 26px;
    border-radius: 24px;
    background: var(--soft);
}
.kd-cta-band h2 {
    margin-bottom: 4px;
}
.kd-cta-band p {
    margin: 0;
}
.kd-cta-band .kd-cta {
    min-width: 220px;
}
.kd-review-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 20px;
}
.kd-review-heading h2 {
    margin-bottom: 4px;
}
.kd-review-heading p {
    margin: 0;
}
.kd-review-overview {
    display: grid;
    grid-template-columns: 140px minmax(0, 1fr);
    align-items: center;
    gap: 22px;
    margin: 16px 0 14px;
}
.kd-review-score {
    display: grid;
    justify-items: start;
    gap: 2px;
}
.kd-review-score > strong {
    font-size: 2.2rem;
    letter-spacing: -0.05em;
    line-height: 1.1;
}
.kd-review-score > small {
    color: var(--muted);
    font-size: 0.72rem;
}
.kd-review-stars {
    display: inline-flex;
    gap: 2px;
    color: #d7d2cc;
    white-space: nowrap;
}
.kd-review-stars .active {
    color: #e6a530;
}
.kd-rating-summary {
    display: grid;
    width: 100%;
    min-width: 0;
    gap: 7px;
}
.kd-rating-row {
    display: grid;
    grid-template-columns: 35px minmax(0, 1fr) 32px;
    align-items: center;
    gap: 9px;
    color: var(--muted);
    font-size: 0.75rem;
}
.kd-rating-row small {
    text-align: right;
}
.kd-rating-track {
    height: 8px;
    overflow: hidden;
    border-radius: 999px;
    background: #eeeae5;
}
.kd-rating-track i {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: #e6a530;
}
.kd-review-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    margin: 0 0 14px;
}
.kd-review-filters button {
    min-height: 34px;
    padding: 6px 12px;
    border: 1px solid var(--line);
    border-radius: 999px;
    background: #fff;
    color: var(--muted);
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
}
.kd-review-filters button.active {
    border-color: var(--ink);
    background: var(--ink);
    color: #fff;
}
.kd-review-more {
    display: block;
    min-height: 40px;
    margin: 16px auto 0;
    padding: 8px 16px;
    border: 1px solid var(--line);
    border-radius: 999px;
    background: #fff;
    color: var(--ink);
    font-weight: 700;
}
.kd-review-form {
    display: grid;
    gap: 10px;
    margin: 18px 0;
    padding: 16px;
    border: 1px solid var(--line);
    border-radius: 18px;
    background: var(--soft);
}
.kd-review-form h3 {
    margin: 0;
    font-size: 1rem;
}
.kd-review-form textarea,
.kd-reply-form textarea {
    width: 100%;
    padding: 11px 14px;
    border: 1px solid var(--line);
    border-radius: 14px;
    background: #fff;
    color: var(--ink);
    font: inherit;
    resize: vertical;
}
.kd-review-picker {
    display: flex;
    gap: 4px;
}
.kd-review-picker button {
    padding: 0 2px;
    border: 0;
    background: transparent;
    color: #d7d2cc;
    font-size: 1.65rem;
    cursor: pointer;
}
.kd-review-picker button.active {
    color: #e6a530;
}
.kd-review-checkbox {
    display: flex;
    width: fit-content;
    flex-direction: row;
    align-items: center;
    gap: 8px;
    color: var(--ink);
}
.kd-review-checkbox input {
    width: 16px;
    height: 16px;
    accent-color: var(--accent);
}
.kd-review-form .kd-cta {
    width: fit-content;
    height: 42px;
}
.kd-review-note {
    margin: 12px 0;
    font-size: 0.8rem;
}
.kd-review-empty {
    padding: 22px;
    border-radius: 18px;
    background: var(--soft);
    color: var(--muted);
    text-align: center;
}
.kd-review-list {
    display: grid;
    gap: 10px;
}
.kd-review {
    padding: 16px;
    border: 1px solid var(--line);
    border-radius: 18px;
}
.kd-review-top,
.kd-owner-reply-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.kd-review-top > div:first-child,
.kd-owner-reply-heading {
    min-width: 0;
}
.kd-review-author {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 10px;
}
.kd-review-avatar {
    display: grid;
    width: 42px;
    height: 42px;
    flex: 0 0 auto;
    place-items: center;
    overflow: hidden;
    border-radius: 50%;
    background: var(--soft);
    color: var(--accent);
    font-size: 0.76rem;
    font-weight: 700;
}
.kd-review-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.kd-review-avatar.blurred img {
    filter: blur(5px);
    transform: scale(1.16);
}
.kd-review-avatar.blurred span {
    filter: blur(2px);
}
.kd-review-top strong,
.kd-review-top small {
    display: block;
}
.kd-review-top small,
.kd-owner-reply-heading small {
    margin-top: 2px;
    color: var(--muted);
    font-size: 0.72rem;
}
.kd-review-comment,
.kd-owner-reply p {
    margin: 12px 0 0;
    color: #4a4642;
    font-size: 0.9rem;
    line-height: 1.65;
    white-space: pre-line;
}
.kd-review-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
    margin-top: 12px;
}
.kd-review-actions button,
.kd-owner-reply button {
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--muted);
    font: inherit;
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
}
.kd-review-actions button.liked {
    color: #2563eb;
}
:global(.dark .kd-embed .kd-review-actions button.liked) {
    color: #60a5fa;
}
.kd-review-actions .kd-review-delete {
    color: var(--bad, #c23b3b);
}
.kd-review-actions a {
    font-size: 0.76rem;
    font-weight: 600;
}
.kd-owner-reply {
    margin-top: 14px;
    padding: 13px 15px;
    border-radius: 16px;
    background: var(--soft);
}
.kd-owner-reply-heading {
    justify-content: flex-start;
}
.kd-owner-reply button {
    margin-top: 8px;
}
.kd-reply-form {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    justify-items: stretch;
    gap: 10px;
    margin-top: 14px;
    padding-top: 13px;
    border-top: 1px solid var(--line);
}
.kd-reply-form label {
    width: 100%;
}
.kd-reply-form textarea {
    min-height: 120px;
}
.kd-reply-form button {
    justify-self: end;
}
.kd-review-error {
    margin: 14px 0;
    padding: 10px 14px;
    border-radius: 14px;
    background: #fde7e4;
    color: #c23b3b;
    font-size: 0.82rem;
}

@media (max-width: 900px) {
    .kd-top {
        grid-template-columns: 1fr;
    }
    .kd-side {
        padding: 20px;
    }
}
@media (max-width: 520px) {
    .kd-review-heading {
        align-items: flex-start;
        flex-direction: column;
    }
    .kd-review-overview {
        grid-template-columns: minmax(90px, 0.45fr) minmax(0, 1fr);
        gap: 14px;
    }
    .kd-review {
        padding: 14px;
    }
}
.kd.kd-embed {
    --ink: var(--foreground);
    --muted: var(--muted-foreground);
    --soft: var(--muted);
    --line: var(--border);
    max-width: none;
    padding: 16px clamp(16px, 2.4vw, 32px) 40px;
    background: transparent;
    box-shadow: none;
    clip-path: none;
}
.kd-embed .kd-block {
    margin-top: 0;
}
:global(.dark .kd-embed input),
:global(.dark .kd-embed textarea),
:global(.dark .kd-embed button:not(.kd-cta):not(.active)) {
    background: var(--card);
    color: var(--foreground);
}
.kd {
    padding-inline: 16px;
}
@media (min-width: 768px) {
    .kd {
        padding-inline: 32px;
    }
}
</style>
