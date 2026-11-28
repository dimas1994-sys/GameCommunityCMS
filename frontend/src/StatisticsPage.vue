<script setup lang="ts">
import { onMounted, ref } from 'vue'

interface Server { id: number; name: string }
interface Stats {
  playerId: string
  playerName: string | null
  playtimeSeconds: number | null
  kills: number | null
  deaths: number | null
  source: string
  observedAt: string
}
interface Row extends Stats { position: number }
interface Result<T> { data: T; meta: { page: number; hasMore: boolean } }

const servers = ref<Server[]>([])
const serverId = ref('')
const metric = ref('kills')
const rows = ref<Row[]>([])
const history = ref<Stats[]>([])
const selectedPlayer = ref<Row | null>(null)
const page = ref(1)
const hasMore = ref(false)
const historyPage = ref(1)
const historyMore = ref(false)
const error = ref('')
const loading = ref(false)

async function get<T>(url: string): Promise<T> {
  const response = await fetch(url)
  const body = await response.json()
  if (!response.ok) throw new Error(body.error?.message ?? 'Request failed.')
  return body as T
}

async function run(action: () => Promise<void>) {
  error.value = ''
  loading.value = true
  try { await action() }
  catch (e) { error.value = e instanceof Error ? e.message : 'Request failed.' }
  finally { loading.value = false }
}

async function loadBoard(nextPage = 1) {
  selectedPlayer.value = null
  history.value = []
  rows.value = []
  if (!serverId.value) return
  const result = await get<Result<Row[]>>(`/api/v1/public/statistics/servers/${serverId.value}/leaderboard?metric=${metric.value}&page=${nextPage}`)
  rows.value = result.data
  page.value = result.meta.page
  hasMore.value = result.meta.hasMore
}

async function loadHistory(player: Row, nextPage = 1) {
  const result = await get<Result<Stats[]>>(`/api/v1/public/statistics/servers/${serverId.value}/history?playerId=${encodeURIComponent(player.playerId)}&page=${nextPage}`)
  selectedPlayer.value = player
  history.value = result.data
  historyPage.value = result.meta.page
  historyMore.value = result.meta.hasMore
}

function value(amount: number | null): string { return amount === null ? 'Not available' : String(amount) }
function time(value: string): string { return new Date(value).toLocaleString() }

onMounted(() => run(async () => {
  const result = await get<{ data: Server[] }>('/api/v1/public/statistics/servers')
  servers.value = result.data
  if (servers.value.length) {
    serverId.value = String(servers.value[0]!.id)
    await loadBoard()
  }
}))
</script>

<template>
  <section class="public-section statistics">
    <p class="eyebrow">Community</p>
    <h1>Player statistics</h1>
    <p class="statistics-note">Manual, unverified observations entered by administrators. No automatic game-server synchronization. Missing values are not counted as zero.</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="!servers.length && !loading && !error">No observations are available yet.</p>
    <template v-if="servers.length">
      <div class="statistics-filters">
        <label>Server<select v-model="serverId" :disabled="loading" @change="run(() => loadBoard())"><option v-for="server in servers" :key="server.id" :value="String(server.id)">{{ server.name }}</option></select></label>
        <label>Sort by<select v-model="metric" :disabled="loading" @change="run(() => loadBoard())"><option value="kills">Kills</option><option value="deaths">Deaths</option><option value="playtime">Playtime (seconds)</option></select></label>
      </div>
      <p>Latest observation per exact Steam ID on the selected server. Players without the selected metric are omitted; ties are ordered by Steam ID.</p>
      <p v-if="!rows.length && !loading && !error">No observations include this metric.</p>
      <div v-for="row in rows" :key="row.playerId" class="forum-panel">
        <strong>#{{ row.position }} · {{ row.playerName || row.playerId }}</strong>
        <p>{{ row.playerId }} · Kills: {{ value(row.kills) }} · Deaths: {{ value(row.deaths) }} · Playtime: {{ value(row.playtimeSeconds) }} seconds</p>
        <small>Observed {{ time(row.observedAt) }} · Manual source: {{ row.source }}</small>
        <div><button class="text-button" :disabled="loading" @click="run(() => loadHistory(row))">View history</button></div>
      </div>
      <div class="actions statistics-pages">
        <button v-if="page > 1" class="secondary" :disabled="loading" @click="run(() => loadBoard(page - 1))">Previous</button>
        <span>Page {{ page }}</span>
        <button v-if="hasMore" class="secondary" :disabled="loading" @click="run(() => loadBoard(page + 1))">Next</button>
      </div>
      <section v-if="selectedPlayer" class="statistics-history">
        <h2>History · {{ selectedPlayer.playerName || selectedPlayer.playerId }}</h2>
        <p>{{ selectedPlayer.playerId }}</p>
        <article v-for="(item, index) in history" :key="index" class="forum-panel">
          <strong>{{ time(item.observedAt) }}</strong>
          <p>Kills: {{ value(item.kills) }} · Deaths: {{ value(item.deaths) }} · Playtime: {{ value(item.playtimeSeconds) }} seconds</p>
          <small>Manual source: {{ item.source }}</small>
        </article>
        <div class="actions">
          <button v-if="historyPage > 1" class="secondary" :disabled="loading" @click="run(() => loadHistory(selectedPlayer!, historyPage - 1))">Previous</button>
          <span>Page {{ historyPage }}</span>
          <button v-if="historyMore" class="secondary" :disabled="loading" @click="run(() => loadHistory(selectedPlayer!, historyPage + 1))">Next</button>
        </div>
      </section>
    </template>
  </section>
</template>
