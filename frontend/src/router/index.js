import { createRouter, createWebHistory } from 'vue-router'
import { tokens } from '@/services/api'

const routes = [
  { path: '/login', component: () => import('@/views/LoginView.vue'), meta: { guest: true } },
  { path: '/register', component: () => import('@/views/RegisterView.vue'), meta: { guest: true } },
  { path: '/', component: () => import('@/views/LandingView.vue') },
  { path: '/k/:slug', component: () => import('@/views/KosDetailView.vue') }, // detail kos: publik, tanpa login
  { path: '/app', component: () => import('@/views/KosPickerView.vue'), meta: { auth: true } },
  { path: '/profile', component: () => import('@/views/ProfileSettingsView.vue'), meta: { auth: true } },
  { path: '/admin', component: () => import('@/views/AdminView.vue'), meta: { auth: true } },
  { path: '/notifications', component: () => import('@/views/NotificationsView.vue'), meta: { auth: true } },
  {
    path: '/kos/:kosId',
    component: () => import('@/layouts/KosLayout.vue'),
    meta: { auth: true },
    children: [
      { path: '', component: { render: () => null } },
      { path: 'dashboard', component: () => import('@/views/DashboardView.vue') },
      { path: 'rooms', component: () => import('@/views/RoomsView.vue') },
      { path: 'tenants', component: () => import('@/views/TenantsView.vue') },
      { path: 'invoices', component: () => import('@/views/InvoicesView.vue') },
      { path: 'payments', component: () => import('@/views/PaymentsView.vue') },
      { path: 'approvals', component: () => import('@/views/ApprovalsView.vue') },
      { path: 'announcements', component: () => import('@/views/AnnouncementsView.vue') },
      { path: 'members', component: () => import('@/views/MembersView.vue') },
      { path: 'promotion', component: () => import('@/views/PromotionView.vue') },
      { path: 'me', component: () => import('@/views/MyView.vue') },
      { path: 'residents', component: () => import('@/views/ResidentsView.vue') },
      { path: 'chat', component: () => import('@/views/ChatView.vue') },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior(to, _from, saved) {
    if (saved) return saved
    if (to.hash) return { el: to.hash, behavior: 'smooth' }
    return { top: 0 }
  },
})

router.beforeEach((to) => {
  const loggedIn = !!tokens.access
  if (to.meta.auth && !loggedIn) return `/login?redirect=${encodeURIComponent(to.fullPath)}`
  if (to.meta.guest && loggedIn) return '/app'
})

export default router

