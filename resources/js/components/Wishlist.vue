<template>
  <div class="wl-page">
    <AppNavbar />

    <div class="container-xl py-4 px-3 px-md-4">
      <div class="mb-4">
        <h1 class="dashboard-title mb-1">♡ {{ t('wish.title') }}</h1>
        <p class="dashboard-sub mb-0">{{ t('wish.pageSub') }}</p>
      </div>

      <!-- īsi skaitļi -->
      <div class="wl-stats mb-4">
        <div class="wl-stat">
          <span class="wl-stat-num">{{ wishlist.length }}</span>
          <span class="wl-stat-label">{{ t('wish.statList') }}</span>
        </div>
        <div class="wl-stat wl-stat-green">
          <span class="wl-stat-num">{{ availableCount }}</span>
          <span class="wl-stat-label">{{ t('wish.statAvailable') }}</span>
        </div>
        <div class="wl-stat wl-stat-rose">
          <span class="wl-stat-num">{{ wantedPeople }}</span>
          <span class="wl-stat-label">{{ t('wish.statWanted') }}</span>
        </div>
      </div>

      <!-- divas cilnes -->
      <div class="wl-tabs mb-4" role="tablist">
        <button role="tab" class="wl-tab" :class="{ active: tab === 'mine' }" :aria-selected="tab === 'mine'" @click="setTab('mine')" data-testid="wl-tab-mine">
          ♡ {{ t('wish.tabMine') }} <span class="wl-tab-count">{{ wishlist.length }}</span>
        </button>
        <button role="tab" class="wl-tab" :class="{ active: tab === 'wanted' }" :aria-selected="tab === 'wanted'" @click="setTab('wanted')" data-testid="wl-tab-wanted">
          ♥ {{ t('wish.tabWanted') }} <span class="wl-tab-count">{{ wantedBooks.length }}</span>
        </button>
      </div>

      <div v-if="loading" class="text-center py-5 text-muted">
        <div class="fs-1">⏳</div>
        <p>{{ t('dash.loading') }}</p>
      </div>

      <!-- ko es meklēju -->
      <template v-else-if="tab === 'mine'">
        <form class="wl-add mb-4" @submit.prevent="addWish" data-testid="wishlist">
          <p class="wl-add-title">{{ t('wish.addTitle') }}</p>
          <div class="wl-add-row">
            <AutocompleteInput
              id="wish-title"
              v-model="form.title"
              url="/api/books/autocomplete"
              :placeholder="t('modal.fieldTitle')"
              :aria-label="t('modal.fieldTitle')"
              :disabled-when="item => item.mine"
              @select="b => { form.title = b.title; form.author = b.author; form.work_key = b.work_key; form.link = { title: b.title, author: b.author } }"
            >
              <template #default="{ item }">
                <span class="fw-semibold">{{ item.title }}</span>
                <span class="text-muted"> - {{ item.author }}</span>
                <span v-if="item.year" class="text-muted"> ({{ item.year }})</span>
                <span v-if="item.source === 'catalog'" class="autocomplete-badge">{{ t('link.catalog') }}</span>
                <span v-if="item.mine" class="autocomplete-note">{{ t('copies.iHaveShort') }}</span>
              </template>
            </AutocompleteInput>
            <AutocompleteInput
              id="wish-author"
              v-model="form.author"
              url="/api/books/authors"
              :placeholder="t('modal.fieldAuthor')"
              :aria-label="t('modal.fieldAuthor')"
              @select="a => form.author = a"
            />
            <button type="submit" class="btn btn-primary" :disabled="saving || !form.title.trim() || !form.author.trim()">
              + {{ t('wish.add') }}
            </button>
          </div>
          <span v-if="form.link" class="link-chip mt-2">
            🔗 {{ t('link.linked') }}: {{ form.link.title }} - {{ form.link.author }}
            <button type="button" class="link-chip-x" :aria-label="t('link.remove')" :title="t('link.remove')" @click="form.work_key = null; form.link = null">✕</button>
          </span>
          <div v-if="error" class="alert alert-danger py-2 px-3 mt-2 mb-0" role="alert">{{ error }}</div>
        </form>

        <div v-if="wishlist.length" class="wl-filters mb-3">
          <button v-for="f in filters" :key="f.key" class="wl-pill" :class="{ active: filter === f.key }" @click="filter = f.key">
            {{ t(f.label) }} <span class="wl-pill-count">{{ f.count }}</span>
          </button>
        </div>

        <div v-if="!wishlist.length" class="wl-empty">
          <div class="wl-empty-icon">♡</div>
          <h2 class="wl-empty-title">{{ t('wish.empty') }}</h2>
          <p class="wl-empty-sub">{{ t('wish.emptySub') }}</p>
        </div>

        <div v-else class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3">
          <div v-for="w in shownWishes" :key="w.id" class="col">
            <div class="wl-card" :class="{ 'wl-card-ready': w.available > 0 }" data-testid="wish-item">
              <div class="wl-spine" :style="{ background: coverColor(w) }" aria-hidden="true">
                <span>{{ w.title[0] }}</span>
              </div>
              <div class="wl-card-body">
                <div class="d-flex justify-content-between gap-2">
                  <div class="min-w-0">
                    <h3 class="wl-card-title">{{ w.title }}</h3>
                    <p class="wl-card-author">{{ w.author }}</p>
                  </div>
                  <button class="wl-remove" :aria-label="t('wish.remove') + ' ' + w.title" :title="t('wish.remove')" @click="removeWish(w)">✕</button>
                </div>
                <p class="wl-card-date">{{ t('wish.addedOn') }} {{ formatDate(w.created_at) }}</p>
                <div class="wl-card-foot">
                  <template v-if="w.available > 0">
                    <span class="tag tag-green">✓ {{ t('wish.available').replace('{n}', w.available) }}</span>
                    <router-link class="btn btn-sm btn-primary" :to="{ name: 'browse', query: { title: w.title, author: w.author } }">
                      {{ t('wish.view') }} →
                    </router-link>
                  </template>
                  <span v-else class="tag wl-wait">⏳ {{ t('wish.waiting') }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </template>

      <!-- ko citi meklē no manis -->
      <template v-else>
        <div v-if="!wantedBooks.length" class="wl-empty">
          <div class="wl-empty-icon">♥</div>
          <h2 class="wl-empty-title">{{ t('wish.noWanted') }}</h2>
          <p class="wl-empty-sub">{{ t('wish.noWantedSub') }}</p>
        </div>

        <div v-else class="d-flex flex-column gap-3">
          <div
            v-for="b in wantedBooks"
            :key="b.id"
            :id="'wanted-' + b.id"
            class="wl-wanted"
            :class="{ 'wl-wanted-focus': focusBook === b.id }"
            data-testid="wanted-book"
          >
            <div class="wl-wanted-head">
              <div class="wl-thumb" :style="!b.cover_image ? { background: coverColor(b) } : {}">
                <img v-if="b.cover_image" :src="'/storage/' + b.cover_image" :alt="b.title" />
              </div>
              <div class="flex-grow-1 min-w-0">
                <h3 class="wl-card-title">{{ b.title }}</h3>
                <p class="wl-card-author">{{ b.author }}</p>
                <span class="wanted-badge">♥ {{ t('wish.wantedBy').replace('{n}', b.wanted_count) }}</span>
              </div>
            </div>

            <ul class="wanted-list mt-3">
              <li v-for="u in b.wanted_by" :key="u.id" class="wanted-row">
                <router-link :to="{ name: 'userProfile', params: { id: u.id } }" class="owner-link fw-semibold">{{ u.name }}</router-link>
                <router-link
                  v-if="b.status === 'Available'"
                  class="btn btn-sm btn-primary"
                  :to="{ name: 'userProfile', params: { id: u.id }, query: { offer: b.id } }"
                >⇄ {{ t('wish.offer') }}</router-link>
              </li>
            </ul>
            <p v-if="b.wanted_count > b.wanted_by.length" class="text-muted small mt-2 mb-0">
              {{ t('wish.wantedPrivate').replace('{n}', b.wanted_count - b.wanted_by.length) }}
            </p>
            <p v-if="b.status !== 'Available'" class="text-muted small mt-2 mb-0">{{ t('wish.notAvailableNow') }}</p>
          </div>
        </div>
      </template>
    </div>

    <AppFooter />

    <!-- popup, ja grāmatas vēl nav nevienam -->
    <Teleport to="body">
      <div v-if="missing" class="modal-overlay" @click.self="missing = null" role="dialog" aria-modal="true" aria-labelledby="missing-title" data-testid="wish-missing">
        <div class="modal-card text-center">
          <div style="font-size:2.5rem">📭</div>
          <h2 class="modal-title mt-2 mb-2" id="missing-title">{{ t('wish.missingTitle') }}</h2>
          <p class="modal-desc mb-4">
            {{ t('wish.missingText').replace('{book}', missing.title).replace('{author}', missing.author) }}
          </p>
          <button class="btn btn-primary px-4" @click="missing = null">{{ t('wish.missingOk') }}</button>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script>
import axios from 'axios'
import langMixin from '../langMixin.js'
import { coverColor } from '../coverColor.js'
import { showToast } from '../toast.js'
import AppNavbar from './AppNavbar.vue'
import AppFooter from './AppFooter.vue'
import AutocompleteInput from './AutocompleteInput.vue'

// vēlmju saraksts - ko es meklēju un ko citi meklē no manis
export default {
  name: 'Wishlist',
  components: { AppNavbar, AppFooter, AutocompleteInput },
  mixins: [langMixin],

  data() {
    return {
      tab: this.$route.query.tab === 'wanted' ? 'wanted' : 'mine',
      focusBook: Number(this.$route.query.book) || null,
      loading: true,
      wishlist: [],
      myBooks: [],
      form: { title: '', author: '', work_key: null, link: null },
      saving: false,
      error: '',
      filter: 'all',
      missing: null,
    }
  },

  computed: {
    availableCount() {
      return this.wishlist.filter(w => w.available > 0).length
    },

    filters() {
      return [
        { key: 'all', label: 'wish.filterAll', count: this.wishlist.length },
        { key: 'available', label: 'wish.filterAvailable', count: this.availableCount },
        { key: 'waiting', label: 'wish.waiting', count: this.wishlist.length - this.availableCount },
      ]
    },

    // pieejamās vispirms
    shownWishes() {
      const list = this.wishlist.filter(w =>
        this.filter === 'all' || (this.filter === 'available' ? w.available > 0 : w.available === 0)
      )
      return [...list].sort((a, b) => (b.available > 0) - (a.available > 0))
    },

    wantedBooks() {
      return this.myBooks.filter(b => b.wanted_count > 0).sort((a, b) => b.wanted_count - a.wanted_count)
    },

    // cik dažādi cilvēki meklē manas grāmatas (privātos skaita kā atsevišķus)
    wantedPeople() {
      return this.wantedBooks.reduce((n, b) => n + b.wanted_count, 0)
    },
  },

  async mounted() {
    await this.fetchAll()
    if (this.focusBook && this.tab === 'wanted') {
      this.$nextTick(() => document.getElementById('wanted-' + this.focusBook)?.scrollIntoView({ block: 'center' }))
    }
  },

  methods: {
    coverColor,

    async fetchAll() {
      try {
        const [wishes, books] = await Promise.all([
          axios.get('/api/wishlist'),
          axios.get('/api/books'),
        ])
        this.wishlist = wishes.data
        this.myBooks = books.data
      } catch {
        showToast(this.t('dash.fetchError'), 'error')
      } finally {
        this.loading = false
      }
    },

    setTab(tab) {
      this.tab = tab
      this.focusBook = null
      this.$router.replace({ query: tab === 'wanted' ? { tab } : {} })
    },

    async addWish() {
      this.error = ''
      this.saving = true
      try {
        const res = await axios.post('/api/wishlist', this.form)
        this.form = { title: '', author: '', work_key: null, link: null }
        // pārlādē, lai redz cik eksemplāru jau ir pieejami
        const { data } = await axios.get('/api/wishlist')
        this.wishlist = data
        this.filter = 'all'
        // nevienam nav - parāda popup, citādi tikai toast
        if (res.data.exists_anywhere === false) {
          this.missing = res.data
        } else {
          showToast(this.t('wish.added'))
        }
      } catch (err) {
        const errors = err.response?.data?.errors
        this.error = errors ? Object.values(errors).flat()[0] : (err.response?.data?.message || this.t('dash.genericError'))
      } finally {
        this.saving = false
      }
    },

    async removeWish(w) {
      try {
        await axios.delete(`/api/wishlist/${w.id}`)
        this.wishlist = this.wishlist.filter(x => x.id !== w.id)
        showToast(this.t('wish.removed'))
      } catch (err) {
        showToast(err.response?.data?.message || this.t('dash.genericError'), 'error')
      }
    },

    formatDate(d) {
      return new Date(d).toLocaleDateString(this.langStore?.locale === 'lv' ? 'lv-LV' : 'en-GB', {
        day: 'numeric', month: 'short', year: 'numeric',
      })
    },
  },
}
</script>

<style scoped>
.min-w-0 { min-width: 0; }

/* footer vienmēr pašā apakšā, arī ja saraksts tukšs */
.wl-page { min-height: 100vh; display: flex; flex-direction: column; background: var(--bg); }
.wl-page > .container-xl { flex: 1; }

.wl-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; max-width: 720px; }
.wl-stat { display: flex; flex-direction: column; padding: 14px 16px; border: 1px solid var(--border); border-radius: 12px; background: var(--card-bg); }
.wl-stat-num { font-family: var(--font-display); font-size: 26px; font-weight: 700; color: var(--ink); line-height: 1.1; }
.wl-stat-label { font-size: 12px; color: var(--muted); margin-top: 2px; }
.wl-stat-green .wl-stat-num { color: var(--green); }
.wl-stat-rose .wl-stat-num { color: #b23a5a; }

.wl-tabs { display: flex; gap: 6px; border-bottom: 1px solid var(--border); }
.wl-tab { background: none; border: none; border-bottom: 3px solid transparent; padding: 10px 14px; font-size: 15px; font-weight: 600; color: var(--muted); cursor: pointer; margin-bottom: -1px; }
.wl-tab:hover { color: var(--ink); }
.wl-tab.active { color: var(--green); border-bottom-color: var(--green); }
.wl-tab-count { display: inline-block; min-width: 22px; padding: 0 7px; margin-left: 4px; border-radius: 999px; background: var(--green-light); color: var(--green); font-size: 12px; }

.wl-add { padding: 16px; border: 1px solid var(--border); border-radius: 12px; background: var(--card-bg); }
.wl-add-title { font-weight: 600; font-size: 14px; color: var(--ink); margin: 0 0 10px; }
.wl-add-row { display: grid; grid-template-columns: 1fr 1fr auto; gap: 8px; }

.wl-filters { display: flex; flex-wrap: wrap; gap: 6px; }
.wl-pill { border: 1px solid var(--border); background: var(--card-bg); color: var(--muted); border-radius: 999px; padding: 4px 12px; font-size: 13px; cursor: pointer; }
.wl-pill.active { background: var(--green); border-color: var(--green); color: #fff; }
.wl-pill-count { opacity: .75; margin-left: 2px; }

.wl-card { display: flex; height: 100%; border: 1px solid var(--border); border-radius: 12px; overflow: hidden; background: var(--card-bg); transition: box-shadow .15s, transform .15s; }
.wl-card:hover { box-shadow: 0 6px 18px rgba(0, 0, 0, .08); transform: translateY(-1px); }
.wl-card-ready { border-color: var(--green-border); }
.wl-spine { width: 54px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
.wl-spine span { color: rgba(255, 255, 255, .85); font-family: var(--font-display); font-size: 24px; font-weight: 700; }
.wl-card-body { flex: 1; min-width: 0; padding: 12px 14px; display: flex; flex-direction: column; }
.wl-card-title { font-family: var(--font-display); font-size: 16px; font-weight: 700; color: var(--ink); margin: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wl-card-author { font-size: 13px; color: var(--muted); margin: 2px 0 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wl-card-date { font-size: 11px; color: var(--subtle); margin: 6px 0 10px; }
.wl-card-foot { margin-top: auto; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.wl-wait { color: var(--muted); }
.wl-remove { background: none; border: none; color: var(--subtle); font-size: 14px; padding: 2px 6px; border-radius: 6px; cursor: pointer; align-self: flex-start; }
.wl-remove:hover { color: #c0392b; background: rgba(192, 57, 43, .08); }

.wl-empty { text-align: center; padding: 48px 20px; border: 1px dashed var(--border); border-radius: 12px; }
.wl-empty-icon { font-size: 40px; color: #b23a5a; line-height: 1; }
.wl-empty-title { font-family: var(--font-display); font-size: 20px; font-weight: 700; color: var(--ink); margin: 12px 0 4px; }
.wl-empty-sub { color: var(--muted); font-size: 14px; margin: 0; }

.wl-wanted { padding: 16px; border: 1px solid var(--border); border-radius: 12px; background: var(--card-bg); max-width: 720px; }
.wl-wanted-focus { border-color: #e79bb0; box-shadow: 0 0 0 3px rgba(178, 58, 90, .15); }
.wl-wanted-head { display: flex; gap: 14px; align-items: center; }
.wl-thumb { width: 56px; height: 76px; border-radius: 6px; overflow: hidden; flex-shrink: 0; }
.wl-thumb img { width: 100%; height: 100%; object-fit: cover; }
.wl-wanted .wanted-badge { display: inline-block; margin-top: 6px; cursor: default; }

[data-theme="dark"] .wl-stat-rose .wl-stat-num,
[data-theme="dark"] .wl-empty-icon { color: #f09ab0; }

@media (max-width: 575.98px) {
  .wl-stats { gap: 8px; }
  .wl-stat { padding: 10px; }
  .wl-stat-num { font-size: 22px; }
  .wl-add-row { grid-template-columns: 1fr; }
  .wl-tab { padding: 10px 8px; font-size: 14px; }
}
</style>
