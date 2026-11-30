import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { useAuth } from './stores/auth'
import { useNotifications } from './stores/notifications'
import './assets/style.css'

const app = createApp(App)
app.use(createPinia())
app.use(router)

const auth = useAuth()
window.addEventListener('auth:expired', () => {
  useNotifications().stop()
  auth.user = null
  router.push('/login')
})

auth.init().finally(() => app.mount('#app'))
