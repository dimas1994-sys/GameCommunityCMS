<script setup lang="ts">
import { onMounted, ref } from 'vue'

interface Server { id: number; name: string; game: string }
interface RecordItem {
  id: number
  server: { id: number | null; name: string }
  playerId: string
  playerName: string | null
  playtimeSeconds: number | null
  kills: number | null
  deaths: number | null
  source: string
  observedAt: string
  createdBy: { displayName: string }
}
interface ResponseData<T> { data: T; meta?: { page: number; hasMore: boolean } }

const servers = ref<Server[]>([])
const records = ref<RecordItem[]>([])
const token = ref('')
const error = ref('')
const notice = ref('')
const busy = ref(false)
const page = ref(1)
const hasMore = ref(false)
const serverId = ref('')
const playerId = ref('')
const playerName = ref('')
const playtimeSeconds = ref('')
const kills = ref('')
const deaths = ref('')
const source = ref('')
const observedAt = ref('')
const deletingId = ref<number | null>(null)

async function request<T>(url: string, method = 'GET', body?: unknown): Promise<ResponseData<T>> {
  const response = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', ...(method !== 'GET' ? { 'X-CSRF-Token': token.value } : {}) },
    body: body === undefined ? undefined : JSON.stringify(body),
  })
  const result = await response.json()
  if (!response.ok) throw new Error(result.error?.message ?? 'Request failed.')
  return result
}

async function run(action: () => Promise<void>) {
  error.value = ''
  notice.value = ''
  busy.value = true
  try { await action() }
  catch (e) { error.value = e instanceof Error ? e.message : 'Request failed.' }
  finally { busy.value = false }
}

async function loadRecords(nextPage = 1) {
  const result = await request<RecordItem[]>(`/api/v1/admin/statistics/records?page=${nextPage}`)
  records.value = result.data
  page.value = result.meta!.page
  hasMore.value = result.meta!.hasMore
}

function numberOrNull(value: string): number | null {
  return value === '' ? null : Number(value)
}

async function create() {
  await run(async () => {
    await request('/api/v1/admin/statistics/records', 'POST', {
      serverId: Number(serverId.value),
      playerId: playerId.value.trim(),
      playerName: playerName.value.trim() || null,
      playtimeSeconds: numberOrNull(playtimeSeconds.value),
      kills: numberOrNull(kills.value),
      deaths: numberOrNull(deaths.value),
      source: source.value.trim(),
      observedAt: new Date(observedAt.value).toISOString().replace(/\.\d{3}Z$/, 'Z'),
    })
    playerId.value = ''
    playerName.value = ''
    playtimeSeconds.value = ''
    kills.value = ''
    deaths.value = ''
    source.value = ''
    observedAt.value = ''
    await loadRecords()
    notice.value = 'Observation saved and published.'
  })
}

async function remove(id: number) {
  await run(async () => {
    await request(`/api/v1/admin/statistics/records/${id}`, 'DELETE')
    deletingId.value = null
    await loadRecords(page.value)
    notice.value = 'Observation deleted. An older observation may now appear in the leaderboard.'
  })
}

function value(amount: number | null): string { return amount === null ? 'Not available' : String(amount) }

onMounted(() => run(async () => {
  const [csrf, serverList] = await Promise.all([
    request<{ token: string }>('/api/v1/admin/statistics/token'),
    request<Server[]>('/api/v1/admin/integrations/servers'),
  ])
  token.value = csrf.data.token
  servers.value = serverList.data
  await loadRecords()
}))
</script>

<template>
  <section class="moderation-admin">
    <div class="integrations-heading">
      <div><p class="eyebrow">Community</p><h1>Statistics observations</h1></div>
      <div class="admin-heading-actions"><a class="secondary" href="/admin">Administration</a><a class="secondary" href="/statistics">Public leaderboard</a></div>
    </div>
    <p class="moderation-warning"><strong>Manual data only.</strong> Entries and their source are public and are not verified or collected by a game server. Enter only information you are permitted to publish. A blank metric means unavailable, not zero.</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <div class="integration-layout">
      <article class="card moderation-card">
        <h2>Record observation</h2>
        <p v-if="!servers.length && !busy">Add a game server in <a href="/admin/integrations">integrations</a> first.</p>
        <form @submit.prevent="create">
          <label>Server<select v-model="serverId" required><option value="" disabled>Select server</option><option v-for="server in servers" :key="server.id" :value="String(server.id)">{{ server.name }} ({{ server.game }})</option></select></label>
          <label>Steam ID<input v-model="playerId" maxlength="40" placeholder="SteamID64, STEAM_0:1:123, or [U:1:123]" required></label>
          <label>Player name (optional)<input v-model="playerName" maxlength="120"></label>
          <label>Playtime in seconds (optional)<input v-model="playtimeSeconds" type="number" min="0" max="2147483647" step="1"></label>
          <label>Kills (optional)<input v-model="kills" type="number" min="0" max="2147483647" step="1"></label>
          <label>Deaths (optional)<input v-model="deaths" type="number" min="0" max="2147483647" step="1"></label>
          <label>Public source description<input v-model="source" maxlength="150" required></label>
          <label>Observed at (your local time)<input v-model="observedAt" type="datetime-local" required></label>
          <button :disabled="busy || !token || !servers.length">Publish observation</button>
        </form>
      </article>
      <article class="card moderation-card">
        <h2>Observation history</h2>
        <p v-if="!records.length && !busy" class="empty">No observations yet.</p>
        <article v-for="item in records" :key="item.id" class="moderation-record">
          <strong>{{ item.playerName || item.playerId }} · {{ item.server.name }}</strong>
          <p>{{ item.playerId }}<br>Kills: {{ value(item.kills) }} · Deaths: {{ value(item.deaths) }} · Playtime: {{ value(item.playtimeSeconds) }} seconds<br>Source: {{ item.source }}</p>
          <small>Observed {{ new Date(item.observedAt).toLocaleString() }} · Entered by {{ item.createdBy.displayName }}</small>
          <div v-if="deletingId !== item.id"><button type="button" class="danger" :disabled="busy" @click="deletingId = item.id">Delete observation</button></div>
          <div v-else>
            <p>Delete this observation? The leaderboard may revert to an older value.</p>
            <div class="actions"><button type="button" class="danger" :disabled="busy" @click="remove(item.id)">Confirm delete</button><button type="button" class="secondary" :disabled="busy" @click="deletingId = null">Cancel</button></div>
          </div>
        </article>
        <div class="actions moderation-pages">
          <button v-if="page > 1" class="secondary" :disabled="busy" @click="run(() => loadRecords(page - 1))">Previous</button>
          <span>Page {{ page }}</span>
          <button v-if="hasMore" class="secondary" :disabled="busy" @click="run(() => loadRecords(page + 1))">Next</button>
        </div>
      </article>
    </div>
  </section>
</template>
