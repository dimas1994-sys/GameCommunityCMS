<script setup lang="ts">
import { onMounted, ref } from 'vue'

interface Server { id: number; name: string; game: string }
interface Actor { id: number; displayName: string }
interface RecordItem {
  id: number
  type: 'ban' | 'mute'
  playerId: string
  playerName: string | null
  reason: string
  server: { id: number | null; name: string } | null
  createdBy: Actor
  createdAt: string
  expiresAt: string | null
  status: 'recorded' | 'expired' | 'revoked'
  revokedAt: string | null
  revokedBy: Actor | null
  revocationReason: string | null
}

const records = ref<RecordItem[]>([])
const servers = ref<Server[]>([])
const token = ref('')
const error = ref('')
const notice = ref('')
const busy = ref(false)
const search = ref('')
const page = ref(1)
const hasMore = ref(false)
const type = ref<'ban' | 'mute'>('ban')
const playerId = ref('')
const playerName = ref('')
const reason = ref('')
const serverId = ref('')
const duration = ref<'temporary' | 'permanent'>('temporary')
const expiresAt = ref('')
const revokingId = ref<number | null>(null)
const revocationReason = ref('')

async function request<T>(url: string, method = 'GET', body?: unknown): Promise<{ data: T; meta?: { page: number; hasMore: boolean } }> {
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

async function loadRecords(requestedPage = 1) {
  const result = await request<RecordItem[]>(`/api/v1/admin/moderation/records?page=${requestedPage}&q=${encodeURIComponent(search.value)}`)
  records.value = result.data
  page.value = result.meta!.page
  hasMore.value = result.meta!.hasMore
}

async function createRecord() {
  await run(async () => {
    const expiration = duration.value === 'permanent' ? null : new Date(expiresAt.value).toISOString().replace(/\.\d{3}Z$/, 'Z')
    await request('/api/v1/admin/moderation/records', 'POST', {
      type: type.value,
      playerId: playerId.value.trim(),
      playerName: playerName.value.trim() || null,
      reason: reason.value.trim(),
      serverId: serverId.value ? Number(serverId.value) : null,
      expiresAt: expiration,
    })
    playerId.value = ''
    playerName.value = ''
    reason.value = ''
    expiresAt.value = ''
    search.value = ''
    await loadRecords()
    notice.value = 'Record saved locally. Nothing was sent to a game server.'
  })
}

async function revokeRecord(id: number) {
  await run(async () => {
    await request(`/api/v1/admin/moderation/records/${id}/revoke`, 'POST', { reason: revocationReason.value.trim() })
    revokingId.value = null
    revocationReason.value = ''
    await loadRecords(page.value)
    notice.value = 'Record revoked locally. Nothing was sent to a game server.'
  })
}

function date(value: string | null): string {
  return value ? new Date(value).toLocaleString() : 'Permanent'
}

onMounted(() => run(async () => {
  const [csrf, serverList] = await Promise.all([
    request<{ token: string }>('/api/v1/admin/moderation/token'),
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
      <div><p class="eyebrow">Community</p><h1>Moderation records</h1></div>
      <div class="admin-heading-actions"><a class="secondary" href="/admin">Administration</a><a class="secondary" href="/forum">Forum</a></div>
    </div>
    <p class="moderation-warning"><strong>Local records only.</strong> Creating or revoking a record does not ban or mute anyone on a game server or in the forum. Server synchronization is not implemented.</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <div class="integration-layout">
      <article class="card moderation-card">
        <h2>New record</h2>
        <form @submit.prevent="createRecord">
          <label>Type<select v-model="type"><option value="ban">Ban</option><option value="mute">Mute</option></select></label>
          <label>Steam ID<input v-model="playerId" maxlength="40" placeholder="SteamID64, STEAM_0:1:123, or [U:1:123]" required></label>
          <label>Player name (optional)<input v-model="playerName" maxlength="120"></label>
          <label>Server (optional)<select v-model="serverId"><option value="">Not specified</option><option v-for="server in servers" :key="server.id" :value="String(server.id)">{{ server.name }} ({{ server.game }})</option></select></label>
          <label>Reason<textarea v-model="reason" maxlength="500" required></textarea></label>
          <label>Duration<select v-model="duration"><option value="temporary">Until a date</option><option value="permanent">Permanent</option></select></label>
          <label v-if="duration === 'temporary'">Expires at (your local time)<input v-model="expiresAt" type="datetime-local" required></label>
          <button type="submit" :disabled="busy || !token">Save local record</button>
        </form>
      </article>
      <article class="card moderation-card">
        <h2>History</h2>
        <form class="moderation-search" @submit.prevent="run(() => loadRecords())">
          <label>Search Steam ID or player name<input v-model="search" maxlength="120"></label>
          <button :disabled="busy">Search</button>
        </form>
        <p v-if="!records.length && !busy" class="empty">No records found.</p>
        <article v-for="item in records" :key="item.id" class="moderation-record">
          <div class="title-row"><strong>{{ item.type === 'ban' ? 'Ban' : 'Mute' }} · {{ item.playerName || item.playerId }}</strong><span class="badge">{{ item.status }}</span></div>
          <p>Steam ID: {{ item.playerId }}<br>Server: {{ item.server?.name ?? 'Not specified' }}<br>Reason: {{ item.reason }}</p>
          <small>Recorded by {{ item.createdBy.displayName }} · {{ date(item.createdAt) }}<br>Expires: {{ date(item.expiresAt) }}</small>
          <p v-if="item.revokedBy">Revoked by {{ item.revokedBy.displayName }} · {{ date(item.revokedAt) }}<br>Reason: {{ item.revocationReason }}</p>
          <button v-if="item.status === 'recorded' && revokingId !== item.id" class="secondary" type="button" :disabled="busy" @click="revokingId = item.id; revocationReason = ''">Revoke local record</button>
          <form v-if="revokingId === item.id" class="moderation-revoke" @submit.prevent="revokeRecord(item.id)">
            <label>Revocation reason<input v-model="revocationReason" maxlength="500" required></label>
            <div class="actions"><button :disabled="busy">Confirm revocation</button><button type="button" class="secondary" :disabled="busy" @click="revokingId = null">Cancel</button></div>
          </form>
        </article>
        <div class="actions moderation-pages">
          <button v-if="page > 1" type="button" class="secondary" :disabled="busy" @click="run(() => loadRecords(page - 1))">Previous</button>
          <span>Page {{ page }}</span>
          <button v-if="hasMore" type="button" class="secondary" :disabled="busy" @click="run(() => loadRecords(page + 1))">Next</button>
        </div>
      </article>
    </div>
  </section>
</template>
