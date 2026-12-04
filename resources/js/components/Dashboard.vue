<template>
  <div class="dashboard-page">

    <AppNavbar>
      <div class="position-relative">
        <button class="btn btn-sm btn-outline-secondary" @click="$router.push({ name: 'messages' })">
          {{ t('nav.messages') }}
          <span v-if="unreadMessages > 0" class="notif-badge msg-badge">{{ unreadMessages }}</span>
        </button>
      </div>

    </AppNavbar>

    <div class="container-xl py-4 px-3 px-md-4">

      <div class="d-flex justify-content-between align-items-start mb-4">
        <div>
          <h1 class="dashboard-title mb-1">{{ t('dash.title') }}</h1>
          <p class="dashboard-sub mb-0">{{ t('dash.sub') }}</p>
        </div>
        <button class="btn btn-primary" @click="openAddModal">{{ t('dash.addBook') }}</button>
      </div>

      <div v-if="fetchError" class="alert alert-danger mb-4" role="alert">{{ t('dash.fetchError') }}</div>

      <div v-if="loading" class="text-center py-5 text-muted">
        <div class="fs-1">⏳</div>
        <p>{{ t('dash.loading') }}</p>
      </div>

      <div v-else-if="books.length === 0" class="empty-library">
        <div class="empty-library-shelf">
          <div class="empty-shelf-slot"></div>
          <div class="empty-shelf-slot"></div>
          <div class="empty-shelf-icon">📚</div>
          <div class="empty-shelf-slot"></div>
          <div class="empty-shelf-slot"></div>
          <div class="empty-shelf-slot"></div>
        </div>
        <h2 class="empty-library-title">{{ t('dash.empty') }}</h2>
        <p class="empty-library-sub">{{ t('dash.emptySub') }}</p>
        <button class="btn btn-primary px-4" @click="openAddModal">{{ t('dash.addFirst') }}</button>
      </div>

      <template v-if="pendingIncoming.length > 0">
        <h2 class="dash-section-title mb-3">{{ t('dash.receivedReqs') }}</h2>
        <div class="d-flex flex-column gap-2 mb-4">
          <div v-for="req in pendingIncoming" :key="'in-'+req.id" class="card border" data-testid="incoming-swap">
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3 p-3">
              <!-- parasts pieprasījums -->
              <p v-if="req.stage === 'answer'" class="mb-0 small flex-grow-1">
                <strong>{{ req.requester.name }}</strong> {{ t('notif.wants') }}
                <strong>{{ req.wanted_book.title }}</strong> {{ t('notif.andOffers') }}
                <strong>{{ req.offered_book.title }}</strong>.
              </p>
              <!-- pieprasītājs ļauj man izvēlēties -->
              <p v-else-if="req.stage === 'pick'" class="mb-0 small flex-grow-1">
                <strong>{{ req.requester.name }}</strong> {{ t('notif.wants') }}
                <strong>{{ req.wanted_book.title }}</strong>
                {{ t('swap.letsYouChoose') }}
              </p>
              <!-- es jau izvēlējos, gaidu apstiprinājumu -->
              <div v-else class="flex-grow-1">
                <p class="mb-2 small">
                  {{ t('swap.youChose') }} <strong>{{ req.offered_book.title }}</strong> {{ t('dash.for') }}
                  <strong>{{ req.wanted_book.title }}</strong>.
                </p>
                <span class="tag tag-yellow">⏳ {{ t('swap.waitingConfirm').replace('{name}', req.requester.name) }}</span>
              </div>

              <div class="d-flex gap-2">
                <button v-if="req.stage === 'answer'" class="btn btn-primary btn-sm" @click="acceptSwap(req)">{{ t('notif.accept') }}</button>
                <!-- pretpiedāvājums: gribu citu viņa grāmatu -->
                <button v-if="req.stage === 'answer'" class="btn btn-outline-primary btn-sm" @click="openPick(req)" data-testid="ask-other">⇄ {{ t('swap.askOther') }}</button>
                <button v-if="req.stage === 'pick'" class="btn btn-primary btn-sm" @click="openPick(req)" data-testid="pick-open">🎲 {{ t('swap.chooseBook') }}</button>
                <button class="btn btn-outline-secondary btn-sm" @click="declineSwap(req)">{{ req.stage === 'confirm' ? t('dash.cancel') : t('notif.decline') }}</button>
              </div>
            </div>
          </div>
        </div>
      </template>

      <template v-if="outgoing.length > 0">
        <h2 class="dash-section-title mb-3">{{ t('dash.sentReqs') }}</h2>
        <div class="d-flex flex-column gap-2 mb-4">
          <div v-for="req in outgoing" :key="req.id" class="card border" :class="{ 'swap-confirm-card': req.stage === 'confirm' }" data-testid="outgoing-swap">
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3 p-3">
              <div class="flex-grow-1">
                <!-- īpašnieks izvēlējās manu grāmatu - jāapstiprina -->
                <p v-if="req.stage === 'confirm'" class="mb-2 small">
                  <strong>{{ req.owner?.name }}</strong> {{ t('swap.choseFromYou') }}
                  <strong>{{ req.offered_book.title }}</strong> {{ t('dash.for') }}
                  <strong>{{ req.wanted_book.title }}</strong>.
                </p>
                <!-- vēl nav izvēlēta grāmata -->
                <p v-else-if="!req.offered_book" class="mb-2 small">
                  {{ t('swap.youAskedFor') }} <strong>{{ req.wanted_book.title }}</strong>
                  ({{ t('dash.ownedBy') }} <strong>{{ req.owner?.name }}</strong>)
                  {{ req.status === 'pending' ? t('swap.theyChoose') : '' }}
                </p>
                <p v-else class="mb-2 small">
                  {{ t('dash.youOffered') }} <strong>{{ req.offered_book.title }}</strong> {{ t('dash.for') }}
                  <strong>{{ req.wanted_book.title }}</strong>
                  ({{ t('dash.ownedBy') }} <strong>{{ req.owner?.name }}</strong>).
                </p>
                <span v-if="req.stage === 'confirm'" class="tag tag-yellow">❗ {{ t('swap.yourTurn') }}</span>
                <span v-else-if="req.stage === 'pick'" class="tag tag-yellow">⏳ {{ t('swap.waitingPick').replace('{name}', req.owner?.name) }}</span>
                <span v-else class="tag" :class="statusClass(req.status)">{{ req.status }}</span>
              </div>
              <div class="d-flex gap-2">
                <template v-if="req.stage === 'confirm'">
                  <button class="btn btn-primary btn-sm" @click="acceptSwap(req)" data-testid="confirm-swap">✓ {{ t('swap.confirm') }}</button>
                  <button class="btn btn-outline-secondary btn-sm" @click="declineSwap(req)" data-testid="reject-swap">{{ t('notif.decline') }}</button>
                </template>
                <button v-else-if="req.status === 'pending'" class="btn-dismiss btn-cancel" @click="cancelSwap(req)">{{ t('dash.cancel') }}</button>
                <button v-else class="btn-dismiss" @click="dismissSwap(req)">{{ t('dash.dismiss') }}</button>
              </div>
            </div>
          </div>
        </div>
      </template>

      <h2 class="dash-section-title mb-3">{{ t('dash.myBooks') }}</h2>

      <div v-if="!loading && books.length > 0" class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
        <div v-for="book in books" :key="book.id" class="col">
          <div class="card h-100 book-card border" style="position:relative">
            <div v-if="book.status === 'Pending'" class="pending-overlay"></div>
            <div class="book-card-cover" :style="!book.cover_image ? { background: coverColor(book) } : {}">
              <img v-if="book.cover_image" :src="'/storage/' + book.cover_image" :alt="book.title" class="book-card-cover-img" />
              <div v-if="book.status === 'UnderReview'" class="review-exclaim">!</div>
              <span class="book-card-genre">{{ book.genre }}</span>
              <div class="dash-card-actions">
                <!-- apmaiņā vai pārbaudē esošu grāmatu mainīt nevar -->
                <button v-if="book.status !== 'Pending' && book.status !== 'UnderReview'" class="dash-action-btn" :aria-label="t('modal.editBook')" @click="openEditModal(book)">✏️</button>
                <button class="dash-action-btn dash-action-btn--delete" :aria-label="t('modal.deleteTitle')" @click="confirmDelete(book)">🗑️</button>
              </div>
            </div>
            <div class="card-body d-flex flex-column p-3">
              <h3 class="book-card-title mb-1">{{ book.title }}</h3>
              <p class="book-card-author mb-2">{{ book.author }}</p>
              <div class="d-flex flex-wrap gap-1 mt-auto">
                <span class="tag" :class="book.status === 'Available' ? 'tag-green' : book.status === 'UnderReview' ? 'tag-red' : 'tag-yellow'">
                  {{ book.status === 'UnderReview' ? t('admin.status.underReview') : book.status }}
                </span>
                <span class="tag" :class="conditionClass(book.condition)">{{ book.condition }}</span>
              </div>
              <!-- citi meklē šo grāmatu savā vēlmju sarakstā -->
              <router-link
                v-if="book.wanted_count > 0"
                class="wanted-badge mt-2"
                :to="{ name: 'wishlist', query: { tab: 'wanted', book: book.id } }"
                data-testid="wanted-badge"
              >♥ {{ t('wish.wantedBy').replace('{n}', book.wanted_count) }}</router-link>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div v-if="showModal" class="modal-overlay" @click.self="closeModal" role="dialog" aria-modal="true" aria-labelledby="book-modal-title">
      <div class="modal-card">
        <h2 class="modal-title mb-3" id="book-modal-title">{{ editingBook ? t('modal.editBook') : t('modal.addBook') }}</h2>
        <form @submit.prevent="saveBook">
          <div class="row g-3 mb-3">
            <div class="col-6">
              <label for="book-title" class="form-label fw-semibold">{{ t('modal.fieldTitle') }}</label>
              <AutocompleteInput
                id="book-title"
                v-model="form.title"
                url="/api/books/autocomplete"
                required
                :disabled-when="item => item.mine"
                @select="pickBook"
              >
                <template #default="{ item }">
                  <span class="fw-semibold">{{ item.title }}</span>
                  <span class="text-muted"> - {{ item.author }}</span>
                  <span v-if="item.year" class="text-muted"> ({{ item.year }})</span>
                  <span v-if="item.source === 'catalog'" class="autocomplete-badge">{{ t('link.catalog') }}</span>
                  <span v-if="item.mine" class="autocomplete-note">{{ t('copies.iHaveShort') }}</span>
                </template>
              </AutocompleteInput>
            </div>
            <div class="col-6">
              <label for="book-author" class="form-label fw-semibold">{{ t('modal.fieldAuthor') }}</label>
              <AutocompleteInput
                id="book-author"
                v-model="form.author"
                url="/api/books/authors"
                required
                @select="author => form.author = author"
              />
            </div>
            <div v-if="form.link || form.wasLinked" class="col-12">
              <span class="link-chip">
                🔗 {{ form.link ? t('link.linked') + ': ' + form.link.title + ' - ' + form.link.author : t('link.linkedCatalog') }}
                <button type="button" class="link-chip-x" :aria-label="t('link.remove')" :title="t('link.remove')" @click="unlinkBook">✕</button>
              </span>
            </div>
            <div class="col-6">
              <label for="book-genre" class="form-label fw-semibold">{{ t('modal.fieldGenre') }}</label>
              <select id="book-genre" v-model="form.genre" class="form-select" required>
                <option value="">{{ t('modal.selectGenre') }}</option>
                <option>Romāns</option><option>Dzeja</option><option>Zinātne</option>
                <option>Vēsture</option><option>Klasika</option><option>Bērnu grāmatas</option>
                <option>Fantāzija</option><option>Detektīvs</option><option>Trillenis</option>
                <option>Romantika</option><option>Piedzīvojumi</option><option>Biogrāfija</option>
                <option>Pašpalīdzība</option><option>Filozofija</option><option>Cits</option>
              </select>
            </div>
            <div class="col-6">
              <label for="book-language" class="form-label fw-semibold">{{ t('modal.fieldLang') }}</label>
              <select id="book-language" v-model="form.language" class="form-select" required>
                <option value="">{{ t('modal.selectLang') }}</option>
                <option>Latviešu</option><option>English</option><option>Русский</option>
              </select>
            </div>
            <div class="col-6">
              <label for="book-condition" class="form-label fw-semibold">{{ t('modal.fieldCond') }}</label>
              <select id="book-condition" v-model="form.condition" class="form-select" required>
                <option>New</option><option>Good</option><option>Fair</option><option>Worn</option>
              </select>
            </div>
            <div class="col-12">
              <label for="book-description" class="form-label fw-semibold">{{ t('modal.fieldDesc') }}</label>
              <textarea id="book-description" v-model="form.description" class="form-control" rows="3" :placeholder="t('modal.descHint')"></textarea>
            </div>
            <div class="col-12">
              <label for="book-cover" class="form-label fw-semibold">{{ t('modal.cover') }}</label>
              <!-- esošais vāks rediģējot - slēpj ja noņemts vai jauns fails izvēlēts -->
              <div v-if="editingBook && editingBook.cover_image && !coverRemoved && !coverPreview" class="d-flex align-items-center gap-3 mb-2">
                <img :src="'/storage/' + editingBook.cover_image" class="cover-preview-img" :alt="editingBook.title" />
                <button type="button" class="btn btn-sm btn-outline-danger" @click="markRemoveCover">{{ t('modal.removeCover') }}</button>
              </div>
              <div v-if="coverPreview" class="d-flex align-items-center gap-3 mb-2">
                <img :src="coverPreview" class="cover-preview-img" :alt="t('modal.cover')" />
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="clearCoverFile">{{ t('modal.cancelCover') }}</button>
              </div>
              <input id="book-cover" type="file" accept="image/*" class="form-control" @change="onCoverChange" />
            </div>
          </div>
          <div v-if="formError" class="alert alert-danger py-2 px-3 mb-3" role="alert">{{ formError }}</div>
          <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-secondary" @click="closeModal">{{ t('modal.cancel') }}</button>
            <button type="submit" class="btn btn-primary" :disabled="saving">
              {{ saving ? t('modal.saving') : (editingBook ? t('modal.save') : t('modal.addBook')) }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <div v-if="deletingBook" class="modal-overlay" @click.self="deletingBook = null" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title">
      <div class="modal-card modal-card--sm">
        <h2 class="modal-title mb-2" id="delete-modal-title">{{ t('modal.deleteTitle') }}</h2>
        <p class="modal-desc mb-4">
          {{ t('modal.deleteConfirm') }} <strong>{{ deletingBook.title }}</strong>?
          {{ t('modal.cannotUndo') }}
        </p>
        <div class="d-flex justify-content-end gap-2">
          <button class="btn btn-outline-secondary" @click="deletingBook = null">{{ t('modal.cancel') }}</button>
          <button class="btn btn-danger" :disabled="saving" @click="deleteBook">
            {{ saving ? t('modal.deleting') : t('modal.delete') }}
          </button>
        </div>
      </div>
    </div>

    <AppFooter />

    <!-- izvēlos grāmatu no pieprasītāja bibliotēkas -->
    <Teleport to="body">
      <div v-if="pick.req" class="modal-overlay" @click.self="closePick" role="dialog" aria-modal="true" aria-labelledby="pick-title" data-testid="pick-modal">
        <div class="modal-card">
          <h2 class="modal-title mb-2" id="pick-title">🎲 {{ t('swap.pickTitle').replace('{name}', pick.req.requester.name) }}</h2>
          <p class="modal-desc mb-3">
            {{ t('swap.pickDesc').replace('{name}', pick.req.requester.name) }} <strong>{{ pick.req.wanted_book.title }}</strong>.
            <template v-if="pick.req.stage === 'answer'">
              <br>{{ t('swap.counterDesc') }} <strong>{{ pick.req.offered_book.title }}</strong>.
            </template>
          </p>

          <p v-if="pick.loading" class="text-muted small">{{ t('dash.loading') }}</p>
          <p v-else-if="!pick.books.length" class="swap-hint">{{ t('swap.pickNothing').replace('{name}', pick.req.requester.name) }}</p>
          <div v-else class="swap-book-list mb-3">
            <div
              v-for="book in pick.books"
              :key="book.id"
              class="swap-book-option"
              :class="{ selected: pick.bookId === book.id }"
              role="button"
              tabindex="0"
              @click="pick.bookId = book.id"
              @keyup.enter="pick.bookId = book.id"
            >
              <div class="swap-book-info">
                <strong>{{ book.title }}</strong>
                <span>{{ book.author }} · {{ book.condition }}</span>
              </div>
              <span class="tag tag-green" v-if="pick.bookId === book.id">✓ {{ t('up.selected') }}</span>
            </div>
          </div>

          <div v-if="pick.error" class="alert alert-danger py-2 px-3 mb-3" role="alert">{{ pick.error }}</div>
          <div class="d-flex justify-content-end gap-2">
            <button class="btn btn-outline-secondary" @click="closePick">{{ t('up.cancel') }}</button>
            <button class="btn btn-primary" :disabled="!pick.bookId || pick.sending" @click="sendPick" data-testid="pick-send">
              {{ pick.sending ? t('up.sending') : t('swap.pickSend') }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- jautājums par 2FA pēc reģistrācijas vai pirmā login -->
    <div v-if="showTwoFactorPrompt" class="modal-overlay">
      <div class="modal-card modal-card--sm">
        <h2 class="modal-title mb-2">🔐 {{ t('twofa.promptTitle') }}</h2>
        <template v-if="!twoFactorSetup">
          <p class="modal-desc mb-4">{{ t('twofa.promptText') }}</p>
          <div class="d-flex justify-content-end gap-2">
            <button class="btn btn-outline-secondary" @click="dismissTwoFactor">{{ t('twofa.notNow') }}</button>
            <button class="btn btn-primary" @click="twoFactorSetup = true">{{ t('twofa.enableBtn') }}</button>
          </div>
        </template>
        <TwoFactorSetup v-else @enabled="twoFactorEnabled" @cancel="twoFactorSetup = false" />
      </div>
    </div>
  </div>
</template>

<script>
import axios from 'axios'
import { authStore, updateUser } from '../authStore.js'
import { coverColor } from '../coverColor.js'
import { conditionClass } from '../conditionClass.js'
import { showToast } from '../toast.js'
import langMixin from '../langMixin.js'
import AppNavbar from './AppNavbar.vue'
import AppFooter from './AppFooter.vue'
import AutocompleteInput from './AutocompleteInput.vue'
import TwoFactorSetup from './TwoFactorSetup.vue'

export default {
  name: 'Dashboard',

  components: { AppNavbar, AppFooter, AutocompleteInput, TwoFactorSetup },

  mixins: [langMixin],

  data() {
    return {
      authStore,
      books: [],
      incoming: [],
      outgoing: [],
      loading: true,
      fetchError: '',
      unreadMessages: 0,
      showModal: false,
      twoFactorSetup: false,
      editingBook: null,
      deletingBook: null,
      saving: false,
      formError: '',
      form: {
        title: '', author: '', genre: '', language: '',
        condition: 'Good', status: 'Available', description: ''
      },
      coverFile: null,
      coverPreview: null,
      coverRemoved: false,
      pick: { req: null, books: [], bookId: null, loading: false, sending: false, error: '' },
    }
  },

  computed: {
    showTwoFactorPrompt() {
      const u = authStore.user
      return !!u && !u.two_factor_prompted && !u.two_factor_enabled
    },

    pendingIncoming() {
      return this.incoming.filter(r => r.status === 'pending')
    },
  },

  async mounted() {
    // zvaniņā pieņēma/noraidīja apmaiņu - atjaunojam sarakstus bez ielādes ekrāna
    this._onSwapsChanged = () => this.fetchAll(true)
    window.addEventListener('bookloop:swaps-changed', this._onSwapsChanged)
    await this.fetchAll()
    this.openPickFromQuery()
  },

  watch: {
    // jau esot dashboard lapā, uzspiež zvaniņā "izvēlēties"
    async '$route.query.pick'(v) {
      if (!v) return
      await this.fetchAll(true)
      this.openPickFromQuery()
    },
  },

  beforeUnmount() {
    window.removeEventListener('bookloop:swaps-changed', this._onSwapsChanged)
  },

  methods: {
    async dismissTwoFactor() {
      updateUser({ ...authStore.user, two_factor_prompted: true })
      try { await axios.post('/api/two-factor/dismiss') } catch { /* ignorē */ }
    },

    twoFactorEnabled() {
      updateUser({ ...authStore.user, two_factor_enabled: true, two_factor_prompted: true })
      this.twoFactorSetup = false
      showToast(this.t('twofa.enabled'))
    },

    async fetchAll(silent = false) {
      if (!silent) this.loading = true
      this.fetchError = ''
      try {
        const [books, incoming, outgoing, msgCount] = await Promise.all([
          axios.get('/api/books'),
          axios.get('/api/swap-requests/incoming'),
          axios.get('/api/swap-requests/outgoing'),
          axios.get('/api/messages/unread-count'),
        ])
        this.books = books.data
        this.incoming = incoming.data
        this.outgoing = outgoing.data
        this.unreadMessages = msgCount.data.count
      } catch {
        this.fetchError = this.t('dash.fetchError')
      } finally {
        this.loading = false
      }
    },

    flashError(msg) {
      showToast(msg, 'error')
    },

    statusClass(status) {
      if (status === 'accepted') return 'tag-green'
      if (status === 'pending') return 'tag-yellow'
      return ''
    },

    async acceptSwap(req) {
      try {
        await axios.patch(`/api/swap-requests/${req.id}/accept`)
        await this.fetchAll()
        // zvaniņā pieprasījums vairs nav jārāda
        window.dispatchEvent(new Event('bookloop:notifs-refresh'))
      } catch (err) {
        this.flashError(err.response?.data?.message || this.t('dash.genericError'))
      }
    },

    async declineSwap(req) {
      try {
        await axios.patch(`/api/swap-requests/${req.id}/decline`)
        await this.fetchAll()
        // zvaniņā pieprasījums vairs nav jārāda
        window.dispatchEvent(new Event('bookloop:notifs-refresh'))
      } catch (err) {
        this.flashError(err.response?.data?.message || this.t('dash.genericError'))
      }
    },

    // no zvaniņa atnāk ar ?pick=id
    openPickFromQuery() {
      const id = Number(this.$route.query.pick)
      if (!id) return
      const req = this.pendingIncoming.find(r => r.id === id && ['pick', 'answer'].includes(r.stage))
      if (req) this.openPick(req)
      this.$router.replace({ query: {} })
    },

    async openPick(req) {
      this.pick = { req, books: [], bookId: null, loading: true, sending: false, error: '' }
      try {
        const { data } = await axios.get(`/api/swap-requests/${req.id}/choices`)
        this.pick.books = data
      } catch (err) {
        this.pick.error = err.response?.data?.message || this.t('dash.genericError')
      } finally {
        this.pick.loading = false
      }
    },

    closePick() {
      this.pick.req = null
    },

    async sendPick() {
      this.pick.error = ''
      this.pick.sending = true
      try {
        await axios.patch(`/api/swap-requests/${this.pick.req.id}/pick`, { book_id: this.pick.bookId })
        this.pick.req = null
        showToast(this.t('swap.pickSent'))
        await this.fetchAll(true)
        window.dispatchEvent(new Event('bookloop:notifs-refresh'))
      } catch (err) {
        this.pick.error = err.response?.data?.message || this.t('dash.genericError')
      } finally {
        this.pick.sending = false
      }
    },

    async cancelSwap(req) {
      if (!confirm(`${this.t('dash.cancelConfirm')} "${req.wanted_book.title}"?`)) return
      try {
        await axios.delete(`/api/swap-requests/${req.id}`)
        await this.fetchAll()
      } catch (err) {
        this.flashError(err.response?.data?.message || this.t('dash.genericError'))
      }
    },

    async dismissSwap(req) {
      try {
        await axios.delete(`/api/swap-requests/${req.id}`)
        this.incoming = this.incoming.filter(r => r.id !== req.id)
        this.outgoing = this.outgoing.filter(r => r.id !== req.id)
      } catch (err) {
        this.flashError(err.response?.data?.message || this.t('dash.genericError'))
      }
    },

    // izvēlēta grāmata no ieteikumiem - pievienojas tai pašai kartītei
    // nosaukumu pēc tam drīkst mainīt (piem. uz latvisko), sasaiste paliek
    pickBook(book) {
      this.form.title = book.title
      this.form.author = book.author
      if (book.genre) this.form.genre = book.genre
      this.form.work_key = book.work_key
      this.form.link = { title: book.title, author: book.author }
      this.form.unlink = false
    },

    unlinkBook() {
      this.form.work_key = null
      this.form.link = null
      this.form.wasLinked = false
      this.form.unlink = true
    },

    openAddModal() {
      this.editingBook = null
      this.form = { title: '', author: '', genre: '', language: '', condition: 'Good', status: 'Available', description: '', work_key: null, link: null, unlink: false }
      this.formError = ''
      this.coverFile = null
      this.coverPreview = null
      this.coverRemoved = false
      this.showModal = true
    },

    openEditModal(book) {
      this.editingBook = book
      // atslēgu sūta tikai, ja izvēlas no jauna - citādi serveris saglabā esošo sasaisti
      this.form = { ...book, work_key: null, link: null, unlink: false, wasLinked: (book.work_key || '').startsWith('ol:') }
      this.formError = ''
      this.coverFile = null
      this.coverPreview = null
      this.coverRemoved = false
      this.showModal = true
    },

    closeModal() {
      this.showModal = false
      this.editingBook = null
      this.coverFile = null
      this.coverPreview = null
      this.coverRemoved = false
    },

    onCoverChange(e) {
      const file = e.target.files[0]
      if (!file) return
      this.coverFile = file
      this.coverRemoved = false
      const reader = new FileReader()
      reader.onload = (ev) => { this.coverPreview = ev.target.result }
      reader.readAsDataURL(file)
    },

    clearCoverFile() {
      this.coverFile = null
      this.coverPreview = null
    },

    markRemoveCover() {
      this.coverRemoved = true
      this.coverFile = null
      this.coverPreview = null
    },

    coverColor,
    conditionClass,

    async saveBook() {
      this.formError = ''
      this.saving = true
      try {
        let savedBook
        if (this.editingBook) {
          const { data } = await axios.put(`/api/books/${this.editingBook.id}`, this.form)
          const idx = this.books.findIndex(b => b.id === data.id)
          if (idx !== -1) {
            this.books[idx] = { ...data, cover_image: this.books[idx].cover_image }
            savedBook = this.books[idx]
          }
        } else {
          const { data } = await axios.post('/api/books', this.form)
          this.books.unshift(data)
          savedBook = this.books[0]
        }

        // vāka augšupielāde / noņemšana ir atsevišķs pieprasījums
        if (savedBook && this.coverFile) {
          const fd = new FormData()
          fd.append('cover', this.coverFile)
          const { data: cv } = await axios.post(`/api/books/${savedBook.id}/cover`, fd)
          savedBook.cover_image = cv.cover_image
        } else if (savedBook && this.coverRemoved && this.editingBook) {
          await axios.delete(`/api/books/${savedBook.id}/cover`)
          savedBook.cover_image = null
        }

        showToast(this.editingBook ? this.t('dash.bookSaved') : this.t('dash.bookAdded'))
        this.closeModal()
      } catch (err) {
        const errors = err.response?.data?.errors
        if (errors) {
          this.formError = Object.values(errors).flat()[0]
        } else {
          this.formError = this.t('dash.genericError')
        }
      } finally {
        this.saving = false
      }
    },

    confirmDelete(book) {
      this.deletingBook = book
    },

    async deleteBook() {
      this.saving = true
      try {
        await axios.delete(`/api/books/${this.deletingBook.id}`)
        this.books = this.books.filter(b => b.id !== this.deletingBook.id)
        this.deletingBook = null
        showToast(this.t('dash.bookDeleted'))
      } catch (err) {
        this.flashError(err.response?.data?.message || this.t('dash.deleteError'))
      } finally {
        this.saving = false
      }
    },

  }
}
</script>
