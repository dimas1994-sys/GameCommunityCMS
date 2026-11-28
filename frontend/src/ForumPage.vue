<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

type ReadAccess = 'public' | 'members' | 'administrators'
type WriteAccess = 'members' | 'administrators'
interface Category { id: number; name: string }
interface Section { id: number; name: string; description: string; categoryId: number | null; readAccess: ReadAccess; writeAccess: WriteAccess; canWrite: boolean }
interface Member { id: number; displayName: string; admin: boolean }
interface Topic { id: number; sectionId: number; title: string; author: { id: number; displayName: string }; locked: boolean; createdAt: string }
interface Post { id: number; author: { id: number; displayName: string }; body: string | null; hidden: boolean; createdAt: string }
interface Notice { id: number; message: string; url: string; readAt: string | null }

const enabled = ref(false)
const sections = ref<Section[]>([])
const categories = ref<Category[]>([])
const groups = computed(() => {
  const result = categories.value.map(category => ({
    id: category.id, name: category.name, sections: sections.value.filter(item => item.categoryId === category.id),
  }))
  const uncategorized = sections.value.filter(item => item.categoryId === null)
  if (uncategorized.length) result.push({ id: 0, name: 'Uncategorized', sections: uncategorized })
  return result
})
const section = ref<Section | null>(null)
const topics = ref<Topic[]>([])
const topic = ref<Topic | null>(null)
const posts = ref<Post[]>([])
const page = ref(1)
const hasMore = ref(false)
const member = ref<Member | null>(null)
const token = ref('')
const notices = ref<Notice[]>([])
const error = ref('')
const busy = ref(false)
const email = ref('')
const password = ref('')
const sectionName = ref('')
const sectionDescription = ref('')
const categoryName = ref('')
const editingCategoryId = ref<number | null>(null)
const editingCategoryName = ref('')
const deletingCategoryId = ref<number | null>(null)
const editingSection = ref<Section | null>(null)
const title = ref('')
const body = ref('')
const search = ref('')

async function api<T>(url: string, method = 'GET', payload?: unknown): Promise<T> {
  const response = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', ...(method !== 'GET' ? { 'X-Forum-CSRF': token.value } : {}) },
    body: payload === undefined ? undefined : JSON.stringify(payload),
  })
  const result = await response.json()
  if (!response.ok) throw new Error(result.error?.message ?? 'Request failed.')
  return result.data as T
}

async function run(action: () => Promise<void>) {
  error.value = ''
  busy.value = true
  try { await action() }
  catch (e) { error.value = e instanceof Error ? e.message : 'Request failed.' }
  finally { busy.value = false }
}

async function loadSections() {
  const data = await api<{ enabled: boolean; categories: Category[]; sections: Section[] }>('/api/v1/public/forum')
  enabled.value = data.enabled
  sections.value = data.sections
  categories.value = data.categories
  if (section.value) {
    section.value = data.sections.find(item => item.id === section.value?.id) ?? null
    if (!section.value) {
      topic.value = null
      posts.value = []
    }
  }
}

async function loadSession() {
  const response = await fetch('/api/v1/forum/token', { credentials: 'same-origin' })
  if (response.status === 401 || response.status === 403) {
    member.value = null
    token.value = ''
    return
  }
  const result = await response.json()
  if (!response.ok) throw new Error(result.error?.message ?? 'Could not load session.')
  token.value = result.data.token
  member.value = result.data.user
  await loadNotices()
}

async function loadNotices() {
  notices.value = await api<Notice[]>('/api/v1/forum/notifications')
}

async function signIn() {
  await run(async () => {
    await api('/api/v1/auth/login', 'POST', { email: email.value, password: password.value })
    password.value = ''
    await loadSession()
    await loadSections()
  })
}

async function openSection(value: Section) {
  section.value = value
  topic.value = null
  window.history.replaceState({}, '', '/forum')
  topics.value = await api<Topic[]>(`/api/v1/public/forum/sections/${value.id}/topics?q=${encodeURIComponent(search.value)}`)
}

function showSections() {
  section.value = null
  topic.value = null
  search.value = ''
  window.history.replaceState({}, '', '/forum')
}

async function openTopic(id: number, requestedPage = 1) {
  const response = await fetch(`/api/v1/public/forum/topics/${id}?page=${requestedPage}`)
  const result = await response.json()
  if (!response.ok) throw new Error(result.error?.message ?? 'Could not load topic.')
  topic.value = result.data.topic
  posts.value = result.data.posts
  page.value = result.meta.page
  hasMore.value = result.meta.hasMore
  section.value = sections.value.find(s => s.id === topic.value?.sectionId) ?? null
  window.history.replaceState({}, '', `/forum?topic=${id}`)
}

async function setEnabled(value: boolean) {
  await run(async () => {
    await api('/api/v1/admin/forum/settings', 'POST', { enabled: value })
    section.value = null
    topic.value = null
    await loadSections()
  })
}

async function addSection() {
  await run(async () => {
    await api('/api/v1/admin/forum/sections', 'POST', { name: sectionName.value, description: sectionDescription.value })
    sectionName.value = ''
    sectionDescription.value = ''
    await loadSections()
  })
}

async function addCategory() {
  await run(async () => {
    await api('/api/v1/admin/forum/categories', 'POST', { name: categoryName.value })
    categoryName.value = ''
    await loadSections()
  })
}

async function renameCategory(id: number) {
  await run(async () => {
    await api(`/api/v1/admin/forum/categories/${id}`, 'PATCH', { name: editingCategoryName.value })
    editingCategoryId.value = null
    await loadSections()
  })
}

async function deleteCategory(id: number) {
  await run(async () => {
    await api(`/api/v1/admin/forum/categories/${id}`, 'DELETE')
    deletingCategoryId.value = null
    editingSection.value = null
    await loadSections()
  })
}

async function saveSection() {
  if (!editingSection.value) return
  await run(async () => {
    const item = editingSection.value!
    await api(`/api/v1/admin/forum/sections/${item.id}`, 'PATCH', {
      name: item.name, description: item.description, categoryId: item.categoryId,
      readAccess: item.readAccess, writeAccess: item.writeAccess,
    })
    editingSection.value = null
    await loadSections()
  })
}

async function addTopic() {
  if (!section.value) return
  await run(async () => {
    const result = await api<Topic>(`/api/v1/forum/sections/${section.value!.id}/topics`, 'POST', { title: title.value, body: body.value })
    title.value = ''
    body.value = ''
    await openTopic(result.id)
  })
}

async function reply() {
  if (!topic.value) return
  await run(async () => {
    const result = await api<{ page: number }>(`/api/v1/forum/topics/${topic.value!.id}/posts`, 'POST', { body: body.value })
    body.value = ''
    await openTopic(topic.value!.id, result.page)
  })
}

async function markRead(notice: Notice) {
  await run(async () => {
    await api(`/api/v1/forum/notifications/${notice.id}/read`, 'POST', {})
    await loadNotices()
    const id = Number(new URL(notice.url, window.location.origin).searchParams.get('topic'))
    if (id > 0) await openTopic(id)
  })
}

async function lockTopic() {
  if (!topic.value) return
  await run(async () => {
    await api(`/api/v1/admin/forum/topics/${topic.value!.id}/lock`, 'POST', { locked: !topic.value!.locked })
    await openTopic(topic.value!.id, page.value)
  })
}

async function togglePost(post: Post) {
  if (!topic.value) return
  await run(async () => {
    await api(`/api/v1/admin/forum/posts/${post.id}/visibility`, 'POST', { hidden: !post.hidden })
    await openTopic(topic.value!.id, page.value)
  })
}

onMounted(() => run(async () => {
  await loadSections()
  await loadSession()
  const id = Number(new URLSearchParams(window.location.search).get('topic'))
  if (enabled.value && id > 0) await openTopic(id)
}))
</script>

<template>
  <section class="public-section forum">
    <p class="eyebrow">Community</p>
    <h1>Forum</h1>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <div v-if="!member" class="forum-panel">
      <h2>Sign in to participate</h2>
      <form class="forum-login" @submit.prevent="signIn">
        <label>Email<input v-model="email" type="email" required autocomplete="username"></label>
        <label>Password<input v-model="password" type="password" required autocomplete="current-password"></label>
        <button :disabled="busy">Sign in</button>
      </form>
    </div>
    <p v-else>Signed in as {{ member.displayName }}</p>

    <div v-if="member?.admin" class="forum-panel">
      <h2>Forum settings</h2>
      <p>The forum is {{ enabled ? 'enabled' : 'disabled' }}. Disabling it preserves its content.</p>
      <button :disabled="busy" @click="setEnabled(!enabled)">{{ enabled ? 'Disable forum' : 'Enable forum' }}</button>
      <form v-if="enabled" class="forum-form" @submit.prevent="addSection">
        <h3>Create section</h3>
        <label>Name<input v-model="sectionName" maxlength="120" required></label>
        <label>Description<input v-model="sectionDescription" maxlength="500"></label>
        <button :disabled="busy">Create section</button>
      </form>
      <details v-if="enabled" class="forum-admin-details">
        <summary>Manage categories</summary>
        <form class="forum-form" @submit.prevent="addCategory">
          <label>Category name<input v-model="categoryName" maxlength="120" required></label>
          <button :disabled="busy">Create category</button>
        </form>
        <div v-for="category in categories" :key="category.id" class="forum-category-admin">
          <form v-if="editingCategoryId === category.id" @submit.prevent="renameCategory(category.id)">
            <label>Category name<input v-model="editingCategoryName" maxlength="120" required></label>
            <div class="actions"><button :disabled="busy">Save</button><button type="button" class="secondary" :disabled="busy" @click="editingCategoryId = null">Cancel</button></div>
          </form>
          <template v-else>
            <strong>{{ category.name }}</strong>
            <div v-if="deletingCategoryId !== category.id" class="actions">
              <button type="button" class="secondary" :disabled="busy" @click="editingCategoryId = category.id; editingCategoryName = category.name; deletingCategoryId = null">Rename</button>
              <button type="button" class="danger" :disabled="busy" @click="deletingCategoryId = category.id">Delete</button>
            </div>
            <div v-else>
              <p>Delete this category? Its sections will become uncategorized; topics and permissions will remain.</p>
              <div class="actions"><button type="button" class="danger" :disabled="busy" @click="deleteCategory(category.id)">Confirm delete</button><button type="button" class="secondary" :disabled="busy" @click="deletingCategoryId = null">Cancel</button></div>
            </div>
          </template>
        </div>
      </details>
    </div>

    <div v-if="member && notices.length" class="forum-panel">
      <h2>Notifications</h2>
      <button v-for="notice in notices" :key="notice.id" class="forum-notice" @click="markRead(notice)">
        {{ notice.readAt ? '' : 'New: ' }}{{ notice.message }}
      </button>
    </div>

    <p v-if="!enabled" class="forum-panel">The forum is currently disabled. An administrator can enable it here.</p>
    <template v-else>
      <div class="forum-breadcrumb">
        <button class="text-button" @click="showSections">Sections</button>
        <button v-if="section" class="text-button" @click="run(() => openSection(section!))">{{ section.name }}</button>
        <span v-if="topic">{{ topic.title }}</span>
      </div>
      <template v-if="!section && !topic">
        <p v-if="!sections.length">No sections yet. An administrator can create one above.</p>
        <div v-for="group in groups" :key="group.id" class="forum-category">
          <h2>{{ group.name }}</h2>
          <p v-if="!group.sections.length && member?.admin" class="empty">No sections in this category.</p>
          <div v-for="item in group.sections" :key="item.id" class="forum-panel">
            <button class="text-button" @click="run(() => openSection(item))">{{ item.name }}</button>
            <p>{{ item.description }}</p>
            <small>Read: {{ item.readAccess }} · Post: {{ item.writeAccess }}</small>
            <div v-if="member?.admin">
              <button v-if="editingSection?.id !== item.id" type="button" class="secondary forum-configure" :disabled="busy" @click="editingSection = { ...item }">Configure section</button>
              <form v-else class="forum-form" @submit.prevent="saveSection">
                <label>Name<input v-model="editingSection.name" maxlength="120" required></label>
                <label>Description<input v-model="editingSection.description" maxlength="500"></label>
                <label>Category<select v-model="editingSection.categoryId"><option :value="null">Uncategorized</option><option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option></select></label>
                <label>Who can read<select v-model="editingSection.readAccess" @change="editingSection.readAccess === 'administrators' ? editingSection.writeAccess = 'administrators' : undefined"><option value="public">Everyone</option><option value="members">Signed-in members</option><option value="administrators">Administrators</option></select></label>
                <label>Who can post<select v-model="editingSection.writeAccess"><option value="members" :disabled="editingSection.readAccess === 'administrators'">Signed-in members</option><option value="administrators">Administrators</option></select></label>
                <div class="actions"><button :disabled="busy">Save section</button><button type="button" class="secondary" :disabled="busy" @click="editingSection = null">Cancel</button></div>
              </form>
            </div>
          </div>
        </div>
      </template>
      <template v-else-if="section && !topic">
        <h2>{{ section.name }}</h2>
        <form class="forum-search" @submit.prevent="run(() => openSection(section!))">
          <label>Search topic titles<input v-model="search" maxlength="100"></label>
          <button :disabled="busy">Search</button>
        </form>
        <p v-if="!topics.length">No topics found.</p>
        <div v-for="item in topics" :key="item.id" class="forum-panel">
          <button class="text-button" @click="run(() => openTopic(item.id))">{{ item.title }}</button>
          <p>By {{ item.author.displayName }} <span v-if="item.locked"> · Locked</span></p>
        </div>
        <p v-if="member && !section.canWrite">You can read this section, but cannot post here.</p>
        <form v-if="section.canWrite" class="forum-panel forum-form" @submit.prevent="addTopic">
          <h3>New topic</h3>
          <label>Title<input v-model="title" maxlength="180" required></label>
          <label>Message<textarea v-model="body" maxlength="10000" required></textarea></label>
          <button :disabled="busy">Create topic</button>
        </form>
      </template>
      <template v-else-if="topic">
        <h2>{{ topic.title }}</h2>
        <p v-if="topic.locked">This topic is locked.</p>
        <button v-if="member?.admin" :disabled="busy" class="secondary" @click="lockTopic">{{ topic.locked ? 'Unlock topic' : 'Lock topic' }}</button>
        <article v-for="post in posts" :key="post.id" class="forum-panel">
          <strong>{{ post.author.displayName }}</strong> · <time>{{ new Date(post.createdAt).toLocaleString() }}</time>
          <p class="forum-post-body">{{ post.hidden ? '[Hidden by a moderator]' : post.body }}</p>
          <button v-if="member?.admin" class="secondary" :disabled="busy" @click="togglePost(post)">{{ post.hidden ? 'Restore post' : 'Hide post' }}</button>
        </article>
        <div class="forum-breadcrumb">
          <button v-if="page > 1" class="secondary" @click="run(() => openTopic(topic!.id, page - 1))">Previous</button>
          <span>Page {{ page }}</span>
          <button v-if="hasMore" class="secondary" @click="run(() => openTopic(topic!.id, page + 1))">Next</button>
        </div>
        <form v-if="section?.canWrite && !topic.locked" class="forum-panel forum-form" @submit.prevent="reply">
          <h3>Reply</h3>
          <label>Message<textarea v-model="body" maxlength="10000" required></textarea></label>
          <button :disabled="busy">Post reply</button>
        </form>
      </template>
    </template>
  </section>
</template>
