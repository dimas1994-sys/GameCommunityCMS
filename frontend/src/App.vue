<script setup lang="ts">
import { onMounted, ref } from 'vue'
import ForumPage from './ForumPage.vue'
import ModerationPage from './ModerationPage.vue'
import StatisticsPage from './StatisticsPage.vue'
import StatisticsAdminPage from './StatisticsAdminPage.vue'

interface User {
  id: number
  email: string
  displayName: string
  roles: string[]
}
interface PageData {
  title: string
  slug: string
  content: string
  metaTitle: string | null
  metaDescription: string | null
}
interface NewsPost {
  id: number
  title: string
  slug: string
  excerpt: string
  content: string
  image: string | null
  category: string | null
  publishedAt: string | null
  author: User | null
}
interface NavigationItem {
  id: number
  label: string
  url: string
  position: number
  active: boolean
}
interface Extension {
  id: number
  key: string
  name: string
  version: string
  type: string
  description: string
  author: string
  active: boolean
  permissions: string[]
}
interface Manifest {
  id: string
  name: string
  version: string
  type: string
  description: string
  author: string
  entrypoint: string
  required_api_version: string
  permissions: string[]
}
interface StudioComponent {
  type: string
  label: string
  category: string
}
interface StudioDocument {
  id: number
  title: string
  slug: string
  status: 'draft' | 'published'
  document: {
    schemaVersion: number
    metadata: Record<string, string>
    components: Array<{ id: string; type: string; properties: Record<string, unknown> }>
    layout: Record<string, unknown>
    responsive: Record<string, unknown>
    globalStyles: Record<string, unknown>
    code: { html: string; css: string; javascript: string }
  }
  updatedAt: string
}
interface PageRevision {
  id: number
  revisionNumber: number
  action: string
  createdAt: string
}
interface GameAdapter {
  game: string
  capabilities: string[]
}
interface GameServer {
  id: number
  name: string
  game: string
  address: string
  port: number
  map: string | null
  playerCount: number | null
  maxPlayers: number | null
  active: boolean
  status: string
  lastSuccessAt: string | null
  lastQueryAt: string | null
  adapterCapabilities: string[]
}
interface ShopProduct {
  id: number
  name: string
  category: string
  description: string
  image: string | null
  price: string
  currency: string
  available: boolean
  durationDays: number | null
  deliveryRules: Record<string, unknown>
}
interface ShopOrder {
  id: number
  orderNumber: string
  status: string
  total: string
  currency: string
  createdAt: string
  items: Array<{productId:number; productName:string; quantity:number; unitPrice:string}>
}
interface Entitlement {
  id: number
  productName: string
  status: string
  expiresAt: string | null
  deliveryAttempts: number
  lastError: string | null
}

const pathname = ref(window.location.pathname)
const isAdmin = ref(pathname.value === '/admin' || pathname.value.startsWith('/admin/'))
const isStudio = ref(pathname.value.startsWith('/admin/studio'))
const isIntegrations = ref(pathname.value.startsWith('/admin/integrations'))
const apiStatus = ref<'checking' | 'online' | 'offline'>('checking')
const navigation = ref<NavigationItem[]>([])
const page = ref<PageData | null>(null)
const news = ref<NewsPost[]>([])
const selectedNews = ref<NewsPost | null>(null)

const user = ref<User | null>(null)
const email = ref('')
const password = ref('')
const loginError = ref('')
const actionError = ref('')
const busy = ref(false)
const installed = ref<Extension[]>([])
const available = ref<Manifest[]>([])
const studioComponents = ref<StudioComponent[]>([])
const studioDocuments = ref<StudioDocument[]>([])
const activeStudioDocument = ref<StudioDocument | null>(null)
const revisions = ref<PageRevision[]>([])
const studioTitle = ref('Untitled Page')
const studioSlug = ref('untitled')
const studioMode = ref<'desktop' | 'tablet' | 'mobile'>('desktop')
const studioHtml = ref('')
const studioCss = ref('')
const studioJavascript = ref('')
const previewHtml = ref('')
const adapters = ref<GameAdapter[]>([])
const gameServers = ref<GameServer[]>([])
const bridgeOperations = ref<Array<{id:number; operation:string; status:string; attemptCount:number; serverId:number|null; lastError:string|null; createdAt:string}>>([])
const serverName = ref('')
const serverGame = ref('cs2')
const serverAddress = ref('127.0.0.1')
const serverPort = ref(27015)
const shopProducts = ref<ShopProduct[]>([])
const shopOrders = ref<ShopOrder[]>([])
const entitlements = ref<Entitlement[]>([])
const productName = ref('')
const productCategory = ref('digital')
const productPrice = ref('9.99')
const productDescription = ref('')

async function api<T>(path: string, options: RequestInit = {}): Promise<T> {
  const response = await fetch(path, {
    ...options,
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', ...options.headers },
  })
  const body = await response.json().catch(() => ({ error: { message: 'Invalid server response.' } }))
  if (!response.ok) throw new Error(body.error?.message ?? 'Request failed.')
  return body as T
}

async function loadPublic() {
  try {
    const health = await fetch('/api/healthz')
    apiStatus.value = health.ok ? 'online' : 'offline'
  } catch {
    apiStatus.value = 'offline'
  }
  try {
    const navResponse = await api<{ data: NavigationItem[] }>('/api/v1/public/navigation')
    navigation.value = navResponse.data
  } catch {
    navigation.value = []
  }
  try {
    const newsResponse = await api<{ data: NewsPost[] }>('/api/v1/public/news?limit=20')
    news.value = newsResponse.data
  } catch {
    news.value = []
  }
  const requestedPath = pathname.value
  const newsMatch = requestedPath.match(/^\/news\/(.+)$/)
  if (newsMatch) {
    try {
      const response = await api<{ data: NewsPost }>(`/api/v1/public/news/${encodeURIComponent(newsMatch[1])}`)
      if (pathname.value !== requestedPath) return
      selectedNews.value = response.data
      document.title = `${response.data.title} - Game Community CMS`
    } catch {
      if (pathname.value === requestedPath) selectedNews.value = null
    }
  } else if (pathname.value !== '/' && pathname.value !== '/news' && pathname.value !== '/forum' && pathname.value !== '/statistics') {
    try {
      const slug = pathname.value.replace(/^\/+|\/+$/g, '')
      const response = await api<{ data: PageData }>(`/api/v1/public/pages/${encodeURIComponent(slug)}`)
      if (pathname.value !== requestedPath) return
      page.value = response.data
      document.title = `${response.data.metaTitle ?? response.data.title} - Game Community CMS`
    } catch {
      if (pathname.value === requestedPath) page.value = null
    }
  } else if (pathname.value !== '/forum' && pathname.value !== '/statistics') {
    try {
      const response = await api<{ data: PageData }>('/api/v1/public/pages/home')
      if (pathname.value !== requestedPath) return
      page.value = response.data
      document.title = `${response.data.metaTitle ?? response.data.title} - Game Community CMS`
    } catch {
      if (pathname.value === requestedPath) page.value = null
    }
  }
}

async function refreshExtensions() {
  const response = await api<{ data: { installed: Extension[]; available: Manifest[] } }>('/api/v1/admin/extensions')
  installed.value = response.data.installed
  available.value = response.data.available
}

async function checkAdminSession() {
  try {
    const response = await api<{ data: User }>('/api/v1/auth/me')
    user.value = response.data
    await refreshExtensions()
    if (isStudio.value) await loadStudio()
    if (isIntegrations.value) await loadIntegrations()
    if (pathname.value.startsWith('/admin/shop')) await loadShop()
  } catch {
    user.value = null
  }
}

async function login() {
  loginError.value = ''
  busy.value = true
  try {
    const response = await api<{ data: User }>('/api/v1/auth/login', {
      method: 'POST',
      body: JSON.stringify({ email: email.value, password: password.value }),
    })
    user.value = response.data
    await refreshExtensions()
    if (isStudio.value) await loadStudio()
    if (isIntegrations.value) await loadIntegrations()
  } catch (error) {
    loginError.value = error instanceof Error ? error.message : 'Login failed.'
  } finally {
    busy.value = false
  }
}

async function logout() {
  await api('/api/v1/auth/logout', { method: 'POST', body: '{}' })
  user.value = null
}

async function installManifest(manifest: Manifest) {
  actionError.value = ''
  busy.value = true
  try {
    await api('/api/v1/admin/extensions/install', { method: 'POST', body: JSON.stringify(manifest) })
    await refreshExtensions()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Installation failed.'
  } finally {
    busy.value = false
  }
}

async function setExtensionState(extension: Extension, activate: boolean) {
  actionError.value = ''
  busy.value = true
  try {
    await api(`/api/v1/admin/extensions/${extension.id}/${activate ? 'activate' : 'deactivate'}`, { method: 'POST', body: '{}' })
    await refreshExtensions()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'State change failed.'
  } finally {
    busy.value = false
  }
}

async function removeExtension(extension: Extension) {
  actionError.value = ''
  busy.value = true
  try {
    await api(`/api/v1/admin/extensions/${extension.id}`, { method: 'DELETE' })
    await refreshExtensions()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Removal failed.'
  } finally {
    busy.value = false
  }
}

async function loadStudio() {
  const componentsResponse = await api<{ data: StudioComponent[] }>('/api/v1/admin/studio/components')
  studioComponents.value = componentsResponse.data
  const documentsResponse = await api<{ data: StudioDocument[] }>('/api/v1/admin/studio/documents')
  studioDocuments.value = documentsResponse.data
  if (documentsResponse.data.length && !activeStudioDocument.value) {
    selectStudioDocument(documentsResponse.data[0])
  }
  updatePreview()
}

function currentDocumentStructure(): StudioDocument['document'] {
  const active = activeStudioDocument.value
  return active?.document ?? {
    schemaVersion: 1,
    metadata: { title: studioTitle.value, description: '', slug: studioSlug.value },
    components: [],
    layout: { preset: 'full' },
    responsive: { desktop: {}, tablet: {}, mobile: {} },
    globalStyles: { colors: {}, typography: {}, spacing: {} },
    code: { html: studioHtml.value, css: studioCss.value, javascript: studioJavascript.value },
  }
}

function selectStudioDocument(document: StudioDocument) {
  activeStudioDocument.value = document
  studioTitle.value = document.title
  studioSlug.value = document.slug
  studioHtml.value = document.document.code?.html ?? ''
  studioCss.value = document.document.code?.css ?? ''
  studioJavascript.value = document.document.code?.javascript ?? ''
  void refreshRevisions()
  updatePreview()
}

async function createStudioDocument() {
  actionError.value = ''
  busy.value = true
  try {
    const response = await api<{ data: StudioDocument }>('/api/v1/admin/studio/documents', {
      method: 'POST',
      body: JSON.stringify({
        title: studioTitle.value,
        slug: studioSlug.value,
        metaDescription: '',
        document: currentDocumentStructure(),
      }),
    })
    await loadStudio()
    selectStudioDocument(response.data)
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Document creation failed.'
  } finally {
    busy.value = false
  }
}

async function saveStudioDocument(publish = false) {
  if (!activeStudioDocument.value) {
    await createStudioDocument()
    if (!activeStudioDocument.value) return
  }
  actionError.value = ''
  busy.value = true
  try {
    const document = activeStudioDocument.value
    document.document.metadata = { title: studioTitle.value, description: document.document.metadata.description ?? '', slug: studioSlug.value }
    document.document.code = { html: studioHtml.value, css: studioCss.value, javascript: studioJavascript.value }
    const response = await api<{ data: StudioDocument }>(`/api/v1/admin/studio/documents/${document.id}`, {
      method: 'PUT',
      body: JSON.stringify({ title: studioTitle.value, slug: studioSlug.value, document: document.document }),
    })
    activeStudioDocument.value = response.data
    if (publish) {
      const published = await api<{ data: StudioDocument }>(`/api/v1/admin/studio/documents/${document.id}/publish`, { method: 'POST', body: '{}' })
      activeStudioDocument.value = published.data
    }
    await refreshStudioDocuments()
    await refreshRevisions()
    updatePreview()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Save failed.'
  } finally {
    busy.value = false
  }
}

async function refreshStudioDocuments() {
  const response = await api<{ data: StudioDocument[] }>('/api/v1/admin/studio/documents')
  studioDocuments.value = response.data
}

async function refreshRevisions() {
  if (!activeStudioDocument.value) return
  const response = await api<{ data: PageRevision[] }>(`/api/v1/admin/studio/documents/${activeStudioDocument.value.id}/revisions`)
  revisions.value = response.data
}

async function rollbackRevision(revision: PageRevision) {
  if (!activeStudioDocument.value) return
  busy.value = true
  try {
    const response = await api<{ data: StudioDocument }>(`/api/v1/admin/studio/documents/${activeStudioDocument.value.id}/revisions/${revision.id}/rollback`, { method: 'POST', body: '{}' })
    selectStudioDocument(response.data)
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Rollback failed.'
  } finally {
    busy.value = false
  }
}

async function duplicateDocument(document: StudioDocument) {
  busy.value = true
  try {
    const response = await api<{ data: StudioDocument }>(`/api/v1/admin/studio/documents/${document.id}/duplicate`, { method: 'POST', body: '{}' })
    await refreshStudioDocuments()
    selectStudioDocument(response.data)
  } finally {
    busy.value = false
  }
}

function addComponent(component: StudioComponent) {
  const document = currentDocumentStructure()
  document.components.push({
    id: `${component.type}-${Date.now()}`,
    type: component.type,
    properties: component.type === 'text'
      ? { text: 'Add your text', align: 'left' }
      : component.type === 'button'
        ? { label: 'Button', url: '#' }
        : { title: component.label },
  })
  if (activeStudioDocument.value) activeStudioDocument.value.document = document
  updatePreview()
}

function handleComponentDrop(event: DragEvent) {
  event.preventDefault()
  const type = event.dataTransfer?.getData('text/plain')
  const component = studioComponents.value.find((item) => item.type === type)
  if (component) addComponent(component)
}

function updatePreview() {
  const visualHtml = currentDocumentStructure().components.map((component) => {
    if (component.type === 'text') return `<section class="studio-block"><p>${String(component.properties.text ?? '')}</p></section>`
    if (component.type === 'button') return `<section class="studio-block"><a class="studio-button" href="${String(component.properties.url ?? '#')}">${String(component.properties.label ?? 'Button')}</a></section>`
    if (component.type === 'image') return '<section class="studio-block studio-placeholder">Image</section>'
    if (component.type === 'server-list') return '<section class="studio-block"><strong>Server List</strong><p>CMS server integration will populate this block.</p></section>'
    if (component.type === 'news-list') return '<section class="studio-block"><strong>News List</strong><p>Published CMS news will appear here.</p></section>'
    if (component.type === 'navigation') return '<section class="studio-block"><strong>Navigation</strong></section>'
    return `<section class="studio-block"><strong>${String(component.properties.title ?? component.type)}</strong></section>`
  }).join('')
  const width = studioMode.value === 'desktop' ? '100%' : studioMode.value === 'tablet' ? '768px' : '390px'
  previewHtml.value = `<!doctype html><html><head><style>body{margin:0;font-family:system-ui;background:#fff;color:#172033}.preview-root{max-width:${width};margin:0 auto}.studio-block{margin:12px;padding:18px;border:1px solid #dfe5ef;border-radius:10px}.studio-button{display:inline-block;padding:10px 14px;border-radius:7px;background:#3978df;color:white;text-decoration:none}.studio-placeholder{height:140px;display:grid;place-items:center;background:#edf2f8}${studioCss.value}</style></head><body><main class="preview-root">${studioHtml.value}${visualHtml}</main></body></html>`
}

async function loadIntegrations() {
  try {
    const adapterResponse = await api<{ data: GameAdapter[] }>('/api/v1/admin/integrations/adapters')
    adapters.value = adapterResponse.data
    await refreshGameServers()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Could not load integrations.'
  }
}

async function refreshGameServers() {
  const serverResponse = await api<{ data: GameServer[] }>('/api/v1/admin/integrations/servers')
  gameServers.value = serverResponse.data
  const operationResponse = await api<{ data: typeof bridgeOperations.value }>('/api/v1/admin/integrations/operations')
  bridgeOperations.value = operationResponse.data
}

async function createGameServer() {
  actionError.value = ''
  busy.value = true
  try {
    await api('/api/v1/admin/integrations/servers', {
      method: 'POST',
      body: JSON.stringify({
        name: serverName.value,
        game: serverGame.value,
        address: serverAddress.value,
        port: Number(serverPort.value),
      }),
    })
    serverName.value = ''
    await refreshGameServers()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Could not add server.'
  } finally {
    busy.value = false
  }
}

async function queryGameServer(server: GameServer) {
  actionError.value = ''
  busy.value = true
  try {
    await api(`/api/v1/admin/integrations/servers/${server.id}/query`, { method: 'POST', body: '{}' })
    await refreshGameServers()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Server query failed.'
    await refreshGameServers()
  } finally {
    busy.value = false
  }
}

async function removeGameServer(server: GameServer) {
  busy.value = true
  try {
    await api(`/api/v1/admin/integrations/servers/${server.id}`, { method: 'DELETE' })
    await refreshGameServers()
  } finally {
    busy.value = false
  }
}

async function loadShop() {
  if (pathname.value === '/shop') {
    const response = await api<{ data: ShopProduct[] }>('/api/v1/public/products')
    shopProducts.value = response.data
  } else {
    const [products, orders, delivery] = await Promise.all([
      api<{ data: ShopProduct[] }>('/api/v1/admin/shop/products'),
      api<{ data: ShopOrder[] }>('/api/v1/admin/shop/orders'),
      api<{ data: Entitlement[] }>('/api/v1/admin/shop/entitlements'),
    ])
    shopProducts.value = products.data
    shopOrders.value = orders.data
    entitlements.value = delivery.data
  }
}

async function createProduct() {
  actionError.value = ''
  busy.value = true
  try {
    await api('/api/v1/admin/shop/products', {
      method: 'POST',
      body: JSON.stringify({
        name: productName.value,
        category: productCategory.value,
        price: Number(productPrice.value),
        description: productDescription.value,
        available: true,
        durationDays: null,
        deliveryRules: {},
      }),
    })
    productName.value = ''
    productDescription.value = ''
    await loadShop()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Could not create product.'
  } finally {
    busy.value = false
  }
}

async function reconcileEntitlements() {
  busy.value = true
  try {
    await api('/api/v1/admin/shop/entitlements/reconcile', { method: 'POST', body: '{}' })
    await loadShop()
  } catch (error) {
    actionError.value = error instanceof Error ? error.message : 'Reconciliation failed.'
  } finally {
    busy.value = false
  }
}

function navigate(url: string) {
  window.history.pushState({}, '', url)
  pathname.value = url
  selectedNews.value = null
  page.value = null
  void loadPublic()
}

onMounted(() => {
  if (isAdmin.value) {
    void checkAdminSession()
  }
  else {
    void loadPublic()
    if (pathname.value === '/shop') void loadShop()
  }
})
</script>

<template>
  <main v-if="!isAdmin" class="public-site">
    <header class="public-header">
      <button class="brand" type="button" @click="navigate('/')">
        <span>GC</span>
        <strong>Game Community</strong>
      </button>
      <nav>
        <button v-for="item in navigation" :key="item.id" type="button" @click="navigate(item.url)">{{ item.label }}</button>
        <button type="button" @click="navigate('/shop')">Shop</button>
        <button type="button" @click="navigate('/forum')">Forum</button>
        <button type="button" @click="navigate('/statistics')">Statistics</button>
      </nav>
      <a class="admin-link" href="/admin">Administration</a>
    </header>

    <section v-if="pathname === '/' || page" class="hero">
      <div>
        <p class="eyebrow">Gaming community platform</p>
        <h1>{{ page?.title ?? 'Game Community' }}</h1>
        <div v-if="page" class="cms-content" v-html="page.content"></div>
        <button type="button" @click="navigate('/forum')">Explore the community</button>
      </div>
    </section>

    <section v-if="pathname === '/shop'" class="public-section shop-public">
      <div class="section-heading"><div><p class="eyebrow">Community store</p><h2>Available products</h2></div></div>
      <div class="shop-grid">
        <article v-for="product in shopProducts" :key="product.id" class="news-card shop-card">
          <span class="category">{{ product.category }}</span>
          <h3>{{ product.name }}</h3>
          <p>{{ product.description }}</p>
          <strong>{{ product.currency }} {{ product.price }}</strong>
          <button type="button" @click="navigate('/admin')">Sign in to purchase</button>
        </article>
        <p v-if="!shopProducts.length" class="empty">No products are available.</p>
      </div>
    </section>

    <section v-if="pathname === '/' || pathname === '/news'" class="public-section">
      <div class="section-heading">
        <div><p class="eyebrow">Latest updates</p><h2>Community news</h2></div>
      </div>
      <div class="news-grid">
        <article v-for="post in news" :key="post.id" class="news-card">
          <span v-if="post.category" class="category">{{ post.category }}</span>
          <h3>{{ post.title }}</h3>
          <p>{{ post.excerpt }}</p>
          <button class="text-button" type="button" @click="navigate(`/news/${post.slug}`)">Read article</button>
        </article>
        <p v-if="!news.length" class="empty">No published news yet.</p>
      </div>
    </section>

    <article v-if="selectedNews" class="article">
      <p class="eyebrow">{{ selectedNews.category ?? 'Community news' }}</p>
      <h1>{{ selectedNews.title }}</h1>
      <div class="cms-content" v-html="selectedNews.content"></div>
    </article>

    <ForumPage v-if="pathname === '/forum'" />
    <StatisticsPage v-if="pathname === '/statistics'" />

    <article v-if="pathname !== '/' && pathname !== '/news' && pathname !== '/shop' && pathname !== '/forum' && pathname !== '/statistics' && !page && !selectedNews" class="article not-found">
      <p class="eyebrow">404</p>
      <h1>Page not found</h1>
      <button type="button" @click="navigate('/')">Return home</button>
    </article>

    <footer>
      <span>Game Community CMS</span>
      <span :class="['api-dot', apiStatus]">System {{ apiStatus }}</span>
    </footer>
  </main>

  <main v-else class="admin-shell">
    <header class="admin-topbar">
      <a class="brand" href="/">← Public website</a>
      <span>Administration</span>
      <button v-if="user" class="secondary" type="button" @click="logout">Sign out {{ user.displayName }}</button>
    </header>

    <StatisticsAdminPage v-if="pathname === '/admin/statistics' && user" />

    <ModerationPage v-else-if="pathname === '/admin/community' && user" />

    <section v-else-if="pathname.startsWith('/admin/shop') && user" class="shop-admin">
      <div class="integrations-heading">
        <div><p class="eyebrow">Monetization</p><h1>Community shop</h1></div>
        <div class="admin-heading-actions"><a class="secondary" href="/admin">Administration</a><a class="secondary" href="/shop">View shop</a></div>
      </div>
      <p v-if="actionError" class="error panel-error">{{ actionError }}</p>
      <div class="integration-layout">
        <article class="card server-form-card">
          <h2>Add product</h2>
          <form @submit.prevent="createProduct">
            <label>Name<input v-model="productName" required /></label>
            <label>Category<input v-model="productCategory" required /></label>
            <label>Price<input v-model="productPrice" type="number" min="0" step="0.01" required /></label>
            <label>Description<textarea v-model="productDescription" rows="5"></textarea></label>
            <button type="submit" :disabled="busy">Create product</button>
          </form>
        </article>
        <article class="card server-list-card">
          <div class="card-heading"><h2>Products</h2><span>{{ shopProducts.length }}</span></div>
          <p v-if="!shopProducts.length" class="empty">No products configured.</p>
          <div v-for="product in shopProducts" :key="product.id" class="server-row">
            <div><strong>{{ product.name }}</strong><p>{{ product.category }} · {{ product.currency }} {{ product.price }}</p><small>{{ product.description }}</small></div>
            <span :class="['server-state', product.available ? 'online' : 'offline']">{{ product.available ? 'available' : 'hidden' }}</span>
          </div>
        </article>
      </div>
      <div class="integration-secondary">
        <article class="card">
          <div class="card-heading"><h2>Orders</h2><span>{{ shopOrders.length }}</span></div>
          <p v-if="!shopOrders.length" class="empty">No orders created.</p>
          <div v-for="order in shopOrders" :key="order.id" class="operation-row">
            <strong>{{ order.orderNumber }}</strong>
            <span :class="['server-state', order.status]">{{ order.status }}</span>
            <small>{{ order.currency }} {{ order.total }} · {{ order.items.length }} item(s)</small>
          </div>
        </article>
        <article class="card">
          <div class="card-heading"><h2>Entitlements</h2><button type="button" :disabled="busy" @click="reconcileEntitlements">Reconcile</button></div>
          <p v-if="!entitlements.length" class="empty">No entitlements created.</p>
          <div v-for="entitlement in entitlements" :key="entitlement.id" class="operation-row">
            <strong>{{ entitlement.productName }}</strong>
            <span :class="['server-state', entitlement.status]">{{ entitlement.status }}</span>
            <small>Attempts: {{ entitlement.deliveryAttempts }} · {{ entitlement.lastError ?? 'No error' }}</small>
          </div>
        </article>
      </div>
    </section>

    <section v-else-if="isIntegrations && user" class="integrations-admin">
      <div class="integrations-heading">
        <div><p class="eyebrow">Game infrastructure</p><h1>Servers & bridges</h1></div>
        <div class="admin-heading-actions">
          <a class="secondary" href="/admin/shop">Community shop</a>
          <a class="secondary" href="/admin">Administration</a>
          <a class="secondary" href="/admin/studio">Website Studio</a>
        </div>
      </div>
      <p v-if="actionError" class="error panel-error">{{ actionError }}</p>
      <div class="integration-layout">
        <article class="card server-form-card">
          <h2>Add server</h2>
          <form @submit.prevent="createGameServer">
            <label>Name<input v-model="serverName" required /></label>
            <label>Game<select v-model="serverGame"><option v-for="adapter in adapters" :key="adapter.game" :value="adapter.game">{{ adapter.game }}</option></select></label>
            <label>Address<input v-model="serverAddress" required /></label>
            <label>Port<input v-model.number="serverPort" type="number" min="1" max="65535" required /></label>
            <button type="submit" :disabled="busy">Add server</button>
          </form>
        </article>
        <article class="card server-list-card">
          <div class="card-heading"><h2>Servers</h2><span>{{ gameServers.length }}</span></div>
          <p v-if="!gameServers.length" class="empty">No game servers configured.</p>
          <div v-for="server in gameServers" :key="server.id" class="server-row">
            <div>
              <div class="title-row"><strong>{{ server.name }}</strong><span :class="['server-state', server.status]">{{ server.status }}</span></div>
              <p>{{ server.game }} · {{ server.address }}:{{ server.port }}</p>
              <small v-if="server.map">Map: {{ server.map }} · Players: {{ server.playerCount ?? '-' }}/{{ server.maxPlayers ?? '-' }}</small>
            </div>
            <div class="actions">
              <button type="button" :disabled="busy" @click="queryGameServer(server)">Query</button>
              <button class="danger" type="button" :disabled="busy" @click="removeGameServer(server)">Remove</button>
            </div>
          </div>
        </article>
      </div>
      <div class="integration-secondary">
        <article class="card">
          <h2>Adapters</h2>
          <div v-for="adapter in adapters" :key="adapter.game" class="adapter-row">
            <strong>{{ adapter.game }}</strong>
            <small>{{ adapter.capabilities.join(', ') }}</small>
          </div>
        </article>
        <article class="card">
          <h2>Bridge operations</h2>
          <p v-if="!bridgeOperations.length" class="empty">No operations recorded.</p>
          <div v-for="operation in bridgeOperations" :key="operation.id" class="operation-row">
            <strong>{{ operation.operation }}</strong>
            <span :class="['server-state', operation.status]">{{ operation.status }}</span>
            <small>Attempts: {{ operation.attemptCount }} · {{ operation.lastError ?? 'No error' }}</small>
          </div>
        </article>
      </div>
    </section>

    <section v-else-if="isStudio && user" class="studio">
      <aside class="studio-sidebar">
        <div class="studio-heading">
          <p class="eyebrow">Website Studio</p>
          <h1>Page builder</h1>
        </div>
        <div class="studio-document-form">
          <label>Title<input v-model="studioTitle" @input="updatePreview" /></label>
          <label>Slug<input v-model="studioSlug" @input="updatePreview" /></label>
          <button type="button" :disabled="busy" @click="saveStudioDocument(false)">Save draft</button>
          <button type="button" :disabled="busy" @click="saveStudioDocument(true)">Publish</button>
        </div>
        <div class="studio-document-list">
          <h3>Pages</h3>
          <div v-for="document in studioDocuments" :key="document.id" class="studio-document-row">
            <button type="button" @click="selectStudioDocument(document)">
              <strong>{{ document.title }}</strong>
              <small>{{ document.status }} · /{{ document.slug }}</small>
            </button>
            <button class="duplicate-button" type="button" :disabled="busy" @click="duplicateDocument(document)">Duplicate</button>
          </div>
        </div>
        <div class="component-list">
          <button
            v-for="component in studioComponents"
            :key="component.type"
            class="component-item"
            type="button"
            draggable="true"
            @dragstart="($event as DragEvent).dataTransfer?.setData('text/plain', component.type)"
            @click="addComponent(component)"
          >
            <strong>{{ component.label }}</strong>
            <small>{{ component.category }}</small>
          </button>
        </div>
      </aside>

      <section class="studio-workbench">
        <header class="studio-toolbar">
          <div class="device-buttons">
            <button :class="{ active: studioMode === 'desktop' }" type="button" @click="studioMode = 'desktop'; updatePreview()">Desktop</button>
            <button :class="{ active: studioMode === 'tablet' }" type="button" @click="studioMode = 'tablet'; updatePreview()">Tablet</button>
            <button :class="{ active: studioMode === 'mobile' }" type="button" @click="studioMode = 'mobile'; updatePreview()">Mobile</button>
          </div>
          <div class="studio-actions">
            <button class="secondary" type="button" @click="updatePreview()">Preview</button>
            <a class="secondary" href="/admin">Exit Studio</a>
          </div>
        </header>
        <div class="studio-canvas" @dragover.prevent @drop="handleComponentDrop">
          <iframe
            title="Website preview"
            sandbox=""
            :srcdoc="previewHtml"
            :class="['preview-frame', studioMode]"
          ></iframe>
        </div>
      </section>

      <aside class="studio-inspector">
        <div class="code-tabs">
          <label>HTML<textarea v-model="studioHtml" rows="8" @input="updatePreview"></textarea></label>
          <label>CSS<textarea v-model="studioCss" rows="8" @input="updatePreview"></textarea></label>
          <label>JavaScript<textarea v-model="studioJavascript" rows="8" @input="updatePreview"></textarea></label>
          <p class="sandbox-note">JavaScript is not executed in this isolated preview.</p>
        </div>
        <div class="revision-list">
          <h3>Revisions</h3>
          <button
            v-for="revision in revisions"
            :key="revision.id"
            type="button"
            class="revision"
            @click="rollbackRevision(revision)"
          >
            <strong>#{{ revision.revisionNumber }} {{ revision.action }}</strong>
            <small>{{ revision.createdAt }}</small>
          </button>
        </div>
      </aside>
    </section>

    <section v-else-if="!user" class="login-card card">
      <p class="eyebrow">Administrator access</p>
      <h1>Sign in</h1>
      <form @submit.prevent="login">
        <label>Email<input v-model="email" type="email" autocomplete="username" required /></label>
        <label>Password<input v-model="password" type="password" autocomplete="current-password" required /></label>
        <button type="submit" :disabled="busy">{{ busy ? 'Signing in...' : 'Sign in' }}</button>
        <a class="steam-button" href="/api/v1/auth/steam/start">Sign in with Steam</a>
        <p v-if="loginError" class="error">{{ loginError }}</p>
      </form>
    </section>

    <section v-else class="extension-admin">
      <div class="admin-heading">
        <div><p class="eyebrow">Extension manager</p><h1>Modules & themes</h1></div>
        <div class="admin-heading-actions">
          <a class="secondary" href="/admin/community">Moderation records</a>
          <a class="secondary" href="/admin/statistics">Statistics observations</a>
          <a class="secondary" href="/admin/integrations">Servers & Steam</a>
          <a class="secondary" href="/admin/studio">Website Studio</a>
          <a class="secondary" href="/">View public website</a>
        </div>
      </div>
      <p v-if="actionError" class="error panel-error">{{ actionError }}</p>
      <div class="grid">
        <article class="card">
          <div class="card-heading"><h2>Installed</h2><span>{{ installed.length }}</span></div>
          <p v-if="!installed.length" class="empty">No extensions installed.</p>
          <div v-for="extension in installed" :key="extension.id" class="extension-row">
            <div><div class="title-row"><strong>{{ extension.name }}</strong><span class="badge">{{ extension.type }}</span></div><p>{{ extension.description }}</p><small>{{ extension.key }} · {{ extension.version }}</small></div>
            <div class="actions">
              <button v-if="!extension.active" type="button" :disabled="busy" @click="setExtensionState(extension, true)">Activate</button>
              <button v-else class="secondary" type="button" :disabled="busy" @click="setExtensionState(extension, false)">Deactivate</button>
              <button class="danger" type="button" :disabled="busy" @click="removeExtension(extension)">Remove</button>
            </div>
          </div>
        </article>
        <article class="card">
          <div class="card-heading"><h2>Available</h2><span>{{ available.length }}</span></div>
          <p v-if="!available.length" class="empty">No more manifests are available.</p>
          <div v-for="manifest in available" :key="manifest.id" class="manifest-row">
            <div class="title-row"><strong>{{ manifest.name }}</strong><span class="badge">{{ manifest.type }}</span></div>
            <p>{{ manifest.description }}</p><small>{{ manifest.id }} · {{ manifest.version }}</small>
            <button type="button" :disabled="busy" @click="installManifest(manifest)">Install</button>
          </div>
        </article>
      </div>
    </section>
  </main>
</template>
