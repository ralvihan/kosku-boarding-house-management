<script setup>
import { useAuth } from '@/stores/auth'
import { roleLabel } from '@/services/format'
import NotificationBell from '@/components/NotificationBell.vue'
import AccountMenu from '@/components/AccountMenu.vue'
import PlatformAdminLink from '@/components/PlatformAdminLink.vue'

const props = defineProps({
  title: { type: String, default: 'KosKu' },
  role: { type: String, default: '' },
  backTo: { type: String, default: '' },
  backLabel: { type: String, default: '← Kembali' },
  links: { type: Array, default: () => [] },
})

const auth = useAuth()
</script>

<template>
  <header class="workspace-header">
    <div class="header-top">
      <RouterLink to="/" class="header-brand">
        <span class="brand-mark">K</span>
        <span class="header-title">KosKu</span>
      </RouterLink>
      <div class="header-user">
        <PlatformAdminLink />
        <NotificationBell />
        <AccountMenu v-if="auth.user" />
      </div>
    </div>
    <div v-if="props.title !== 'KosKu' || props.role || props.backTo" class="header-context">
      <RouterLink v-if="props.backTo" :to="props.backTo" class="header-back">{{ props.backLabel }}</RouterLink>
      <div class="header-context-title">
        <strong>{{ props.title }}</strong>
        <span v-if="props.role" class="badge">{{ roleLabel[props.role] }}</span>
      </div>
    </div>
    <nav v-if="props.links.length" class="header-nav">
      <template v-for="item in props.links" :key="item.to || item.label">
        <button
          v-if="item.onClick"
          type="button"
          :class="{ active: item.active }"
          :aria-current="item.active ? 'page' : undefined"
          @click="item.onClick"
        >
          {{ item.label }}
          <span v-if="item.count > 0" class="header-nav-count">{{ item.count > 99 ? '99+' : item.count }}</span>
        </button>
        <RouterLink v-else :to="item.to">
          {{ item.label }}
          <span v-if="item.count > 0" class="header-nav-count">{{ item.count > 99 ? '99+' : item.count }}</span>
        </RouterLink>
      </template>
    </nav>
  </header>
</template>

<style scoped>
.workspace-header { display: grid; grid-template-columns: minmax(0, 1fr); width: 100%; max-width: 1240px; gap: 9px; margin: 0 auto 18px; }
.header-top, .header-context, .header-user, .header-nav { display: flex; align-items: center; }
.header-top { width: 100%; min-width: 0; min-height: 60px; justify-content: space-between; gap: 16px; padding: 8px 12px; border-radius: 18px; background: #fff; }
.header-brand { display: inline-flex; flex: 0 0 auto; align-items: center; gap: 10px; padding: 7px 14px 7px 8px; border-radius: 999px; background: #fff; color: var(--ink); font-weight: 700; text-decoration: none; }
.header-title { white-space: nowrap; }
.header-nav-count { display: inline-grid; min-width: 19px; height: 19px; place-items: center; padding: 0 5px; border-radius: 999px; background: #e5393f; color: #fff; font-size: .65rem; font-weight: 700; line-height: 1; }
.header-context { flex-direction: column; align-items: flex-start; justify-content: center; gap: 3px; }
.header-context-title { display: flex; min-width: 0; align-items: center; gap: 8px; }
.header-context-title strong { overflow: hidden; font-size: 1rem; text-overflow: ellipsis; white-space: nowrap; }
.header-back { color: var(--muted); font-size: .8rem; font-weight: 600; text-decoration: none; white-space: nowrap; }
.header-back:hover { color: var(--primary); }
.header-nav { width: 100%; min-width: 0; gap: 4px; padding: 7px; overflow-x: auto; border-radius: 999px; background: #fff; }
.header-nav a, .header-nav button { display: inline-flex; align-items: center; gap: 7px; padding: 9px 13px; border: 0; border-radius: 999px; background: transparent; color: var(--muted); font: inherit; font-size: .82rem; font-weight: 600; text-decoration: none; white-space: nowrap; cursor: pointer; }
.header-nav a:hover, .header-nav button:hover { color: var(--ink); }
.header-nav a.router-link-active, .header-nav button.active { background: var(--ink); color: #fff; }
.header-nav button.active .header-nav-count { background: rgba(255,255,255,.2); }
.header-user { flex-shrink: 0; gap: 22px; margin-left: auto; }
@media (max-width: 940px) {
  .header-nav { width: 100%; }
}
@media (max-width: 620px) {
  .workspace-header { gap: 8px; }
  .header-top { min-height: 52px; padding: 6px 9px; }
  .header-user { gap: 12px; }
  .header-context-title strong { max-width: 65vw; }
  .header-nav a, .header-nav button { padding: 9px 10px; }
}
</style>
