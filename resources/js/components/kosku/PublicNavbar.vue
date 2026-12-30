<script setup>
import { Link } from '@inertiajs/vue3'
import AppLogoIcon from '@/components/AppLogoIcon.vue'

const props = defineProps({
  links: { type: Array, default: () => [] },
})
</script>

<template>
  <header class="site-header">
    <Link href="/" class="brand">
      <AppLogoIcon class="size-8 text-[#e9764c]" />
      <span>Kos<span class="brand-accent">Ku</span></span>
    </Link>
    <nav aria-label="Navigasi utama">
      <Link v-for="item in props.links" :key="item.to" :href="item.to" :preserve-state="$page.component === 'Welcome'" :preserve-scroll="$page.component === 'Welcome'">{{ item.label }}</Link>
    </nav>
    <div class="site-actions">
      <template v-if="$page.props.auth.user">
        <Link href="/dashboard" class="site-dashboard">Dashboard</Link>
      </template>
      <template v-else>
        <Link href="/login" class="site-login">Masuk</Link>
        <Link href="/register" class="site-register">Daftar</Link>
      </template>
    </div>
  </header>
</template>

<style scoped>
.site-header {
  --accent: #d9623b;
  --ink: #1d1b19;
  --muted: #7a7570;
  --line: #ece9e5;
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: center;
  gap: 16px;
  min-height: 60px;
  margin-bottom: 16px;
  padding: 8px 12px;
  border-radius: 20px;
  background: #fff; padding-inline: 0; }
.site-header nav, .site-actions { display: flex; align-items: center; }
.site-header nav { gap: 26px; }
.site-header nav a, .site-login, .site-register, .site-dashboard {
  color: var(--ink);
  font-size: .76rem;
  font-weight: 650;
  letter-spacing: .05em;
  text-decoration: none;
  text-transform: uppercase;
  white-space: nowrap;
}
.site-actions { justify-self: end; gap: 14px; }
.site-login, .site-register, .site-dashboard {
  display: inline-flex;
  min-height: 42px;
  align-items: center;
  justify-content: center;
  padding: 0 18px;
  border-radius: 999px;
}
.site-login { position: relative; z-index: 1; margin-right: -18px; padding-right: 32px; background: #e4e1dd; }
.site-register { position: relative; z-index: 2; background: var(--accent); color: #fff; box-shadow: 0 0 0 3px #fff; }
.site-dashboard { background: var(--ink); color: #fff; }
.site-header nav a:hover, .site-login:hover { color: var(--accent); }
.site-register:hover, .site-dashboard:hover { filter: brightness(1.06); }
@media (max-width: 900px) {
  .site-header { grid-template-columns: minmax(0, 1fr) auto; }
  .site-header nav { display: none; }
}
@media (max-width: 620px) {
  .site-header { gap: 8px; padding: 6px 0; }
  .site-actions { gap: 8px; }
  .site-login, .site-register, .site-dashboard { min-height: 40px; padding: 0 12px; font-size: .68rem; }
  .site-login { margin-right: -12px; padding-right: 24px; }
}
</style>
