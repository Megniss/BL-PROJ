<template>
  <div class="admin-card">
    <!-- atvērtie / vēsture un filtrs pēc veida -->
    <div class="alert-bar mb-3">
      <div class="alert-view">
        <button class="btn btn-sm" :class="view === 'open' ? 'btn-primary' : 'btn-outline-secondary'" @click="setView('open')">{{ t('alerts.open') }}</button>
        <button class="btn btn-sm" :class="view === 'closed' ? 'btn-primary' : 'btn-outline-secondary'" @click="setView('closed')">{{ t('alerts.closed') }}</button>
      </div>
      <select v-model="group" class="form-select form-select-sm alert-group" :aria-label="t('alerts.filter')">
        <option value="">{{ t('alerts.group.all') }}</option>
        <option v-for="g in Object.keys(GROUPS)" :key="g" :value="g">{{ t('alerts.group.' + g) }}</option>
      </select>
    </div>

    <p v-if="loading" class="text-muted text-center py-4 mb-0">…</p>
    <p v-else-if="!shown.length" class="text-muted text-center py-4 mb-0">{{ view === 'open' ? t('alerts.none') : t('alerts.noneHistory') }}</p>

    <article v-for="a in shown" :key="a.id" class="alert-item" :class="'alert-' + groupOf(a.type)" data-testid="admin-alert">
      <header class="alert-head">
        <span class="alert-icon" aria-hidden="true">{{ ICONS[a.type] || '⚠️' }}</span>
        <p class="alert-title">{{ title(a) }}</p>
        <span v-if="a.count > 1" class="alert-count" :title="t('alerts.times')">×{{ a.count }}</span>
        <span class="alert-when">{{ fmtDate(a.last_at) }}</span>
      </header>

      <!-- dublikāti - kuras grupas ir, katru var izvēlēties par galveno -->
      <ul v-if="a.type === 'duplicate_book'" class="alert-groups">
        <li v-for="g in a.data.groups" :key="g.work_key">
          <span><strong>{{ g.title }}</strong> - {{ g.author }}</span>
          <span class="text-muted">· {{ t('alerts.copies').replace('{n}', g.copies) }}</span>
          <span v-if="g.work_key.startsWith('ol:')" class="book-chip">Open Library</span>
          <button v-if="view === 'open'" class="btn btn-sm btn-outline-primary ms-auto" @click="mergeAll(a, g)">{{ t('alerts.mergeHere') }}</button>
        </li>
      </ul>
      <p v-else class="alert-sub">{{ sub(a) }}</p>

      <footer class="alert-actions">
        <template v-if="view === 'open'">
          <template v-if="a.type === 'stale_swap'">
            <button class="btn btn-sm btn-outline-success" @click="swapAction(a, 'accept')">{{ t('admin.btn.accept') }}</button>
            <button class="btn btn-sm btn-outline-danger" @click="swapAction(a, 'decline')">{{ t('admin.btn.decline') }}</button>
          </template>
          <button class="btn btn-sm btn-outline-secondary" @click="goTo(a)">{{ t(gotoLabel(a.type)) }}</button>
          <span class="flex-grow-1"></span>
          <button class="btn btn-sm btn-outline-secondary" @click="close(a, 'dismiss')">{{ t('alerts.dismiss') }}</button>
          <button class="btn btn-sm btn-success" @click="close(a, 'resolve')">{{ t('alerts.resolve') }}</button>
        </template>
        <template v-else>
          <span class="alert-closed">
            {{ t('alerts.status.' + a.status) }} · {{ a.resolver || t('alerts.byItself') }} · {{ fmtDate(a.resolved_at) }}
          </span>
          <span class="flex-grow-1"></span>
          <button class="btn btn-sm btn-outline-secondary" @click="reopen(a)">{{ t('alerts.reopen') }}</button>
        </template>
      </footer>
    </article>
  </div>
</template>

<script>
import axios from 'axios'
import langMixin from '../langMixin.js'
import { showToast } from '../toast.js'

// ziņojumu veidi pa grupām (filtram un krāsai)
const GROUPS = {
  books: ['duplicate_book'],
  swaps: ['stale_swap'],
  security: ['login_locked', 'admin_password_failed'],
  users: ['blocked_by_many', 'low_ratings', 'book_spam'],
}

const ICONS = {
  duplicate_book: '📚',
  stale_swap: '⏳',
  login_locked: '🔒',
  admin_password_failed: '🛡️',
  blocked_by_many: '🚫',
  low_ratings: '★',
  book_spam: '📦',
}

export default {
  name: 'AdminAlerts',
  mixins: [langMixin],
  // count - cik atvērto (cilnes skaitlim), goto - pāriet uz citu cilni ar meklēšanu
  emits: ['count', 'goto'],

  data() {
    return { GROUPS, ICONS, alerts: [], view: 'open', group: '', loading: false }
  },

  computed: {
    shown() {
      if (!this.group) return this.alerts
      return this.alerts.filter(a => GROUPS[this.group].includes(a.type))
    },
  },

  mounted() {
    this.load()
  },

  methods: {
    async load() {
      this.loading = true
      try {
        const { data } = await axios.get('/api/admin/alerts', { params: { status: this.view } })
        this.alerts = data
        await this.loadCounts()
      } catch {
        showToast(this.t('admin.loadError'), 'error')
      } finally {
        this.loading = false
      }
    },

    // atvērto skaits cilnes skaitlim
    async loadCounts() {
      const { data } = await axios.get('/api/admin/alerts/count')
      this.$emit('count', data.count)
    },

    setView(v) {
      this.view = v
      this.load()
    },

    groupOf(type) {
      return Object.keys(GROUPS).find(g => GROUPS[g].includes(type)) || 'other'
    },

    fill(key, params) {
      let s = this.t(key)
      for (const [k, v] of Object.entries(params)) s = s.replace('{' + k + '}', v ?? '?')
      return s
    },

    title(a) {
      return this.fill('alerts.t.' + a.type, a.data)
    },

    sub(a) {
      if (a.type === 'stale_swap') return this.fill('alerts.s.stale_swap', a.data)
      if (a.data.email) return a.data.email
      return ''
    },

    gotoLabel(type) {
      return { duplicate_book: 'alerts.viewBooks', stale_swap: 'alerts.viewSwap' }[type] || 'alerts.viewUser'
    },

    // uz attiecīgo cilni ar jau ierakstītu meklēšanu
    goTo(a) {
      if (a.type === 'duplicate_book') this.$emit('goto', { tab: 'books', search: a.data.title })
      else if (a.type === 'stale_swap') this.$emit('goto', { tab: 'swaps', search: a.data.wanted || a.data.requester })
      else this.$emit('goto', { tab: 'users', search: a.data.email || a.data.name })
    },

    // visas pārējās grupas apvieno izvēlētajā
    async mergeAll(a, target) {
      const others = a.data.groups.filter(g => g.work_key !== target.work_key)
      const msg = this.fill('alerts.mergeConfirm', { n: a.data.groups.length, target: target.title + ' - ' + target.author })
      if (!confirm(msg)) return
      try {
        for (const g of others) {
          await axios.post('/api/admin/books/merge', { book_id: g.book_id, into_id: target.book_id })
        }
        showToast(this.t('alerts.merged'))
      } catch (err) {
        showToast(err.response?.data?.message || this.t('dash.genericError'), 'error')
      }
      await this.load()
    },

    async swapAction(a, action) {
      const key = action === 'accept' ? 'admin.confirm.acceptSwap' : 'admin.confirm.declineSwap'
      if (!confirm(this.fill(key, { a: a.data.offered || '?', b: a.data.wanted || '?' }))) return
      try {
        await axios.patch(`/api/admin/swaps/${a.data.swap_id}/${action}`)
      } catch (err) {
        showToast(err.response?.data?.message || this.t('dash.genericError'), 'error')
      }
      await this.load()
    },

    async close(a, action) {
      try {
        await axios.patch(`/api/admin/alerts/${a.id}/${action}`)
        this.alerts = this.alerts.filter(x => x.id !== a.id)
        await this.loadCounts()
      } catch {
        showToast(this.t('dash.genericError'), 'error')
      }
    },

    async reopen(a) {
      try {
        await axios.patch(`/api/admin/alerts/${a.id}/reopen`)
        this.alerts = this.alerts.filter(x => x.id !== a.id)
        await this.loadCounts()
      } catch {
        showToast(this.t('dash.genericError'), 'error')
      }
    },

    fmtDate(value) {
      if (!value) return ''
      const d = new Date(value)
      const pad = n => String(n).padStart(2, '0')
      return `${pad(d.getDate())}.${pad(d.getMonth() + 1)}.${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`
    },
  },
}
</script>

<style scoped>
.alert-bar { display: flex; gap: 10px; align-items: center; justify-content: space-between; flex-wrap: wrap; }
.alert-view { display: flex; gap: 6px; }
.alert-group { width: auto; min-width: 180px; }

.alert-item { border: 1px solid var(--border); border-left: 4px solid var(--muted); border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; }
.alert-books { border-left-color: #3a6b3e; }
.alert-swaps { border-left-color: #f59e0b; }
.alert-security { border-left-color: #dc2626; }
.alert-users { border-left-color: #7c3aed; }

.alert-head { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.alert-icon { font-size: 1.1rem; }
.alert-title { margin: 0; font-weight: 600; flex: 1; min-width: 0; }
.alert-count { font-size: .75rem; font-weight: 700; padding: 1px 7px; border-radius: 999px; background: rgba(0, 0, 0, .07); }
.alert-when { font-size: .78rem; color: var(--muted); white-space: nowrap; }
.alert-sub { margin: 4px 0 0 30px; font-size: .88rem; color: var(--muted); overflow-wrap: anywhere; }

.alert-groups { list-style: none; margin: 8px 0 0; padding: 0 0 0 30px; }
.alert-groups li { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; padding: 5px 0; border-top: 1px dashed var(--border); font-size: .9rem; }
.book-chip { font-size: .72rem; padding: 1px 8px; border-radius: 999px; background: rgba(0, 0, 0, .06); }

.alert-actions { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
.alert-closed { font-size: .82rem; color: var(--muted); }

:global([data-theme="dark"]) .alert-count,
:global([data-theme="dark"]) .alert-item .book-chip { background: rgba(255, 255, 255, .08); }

@media (max-width: 576px) {
  .alert-sub, .alert-groups { margin-left: 0; padding-left: 0; }
  .alert-group { width: 100%; }
}
</style>
