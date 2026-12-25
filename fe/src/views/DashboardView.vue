<template>
  <AppLayout :user="user" @logout="handleLogout">
    <LoadingOverlay
      :visible="loadingDashboard"
      text="Loading dashboard"
      subtext="Syncing profile and saved games..."
    />

    <div class="page-header">
      <div>
        <div class="breadcrumb">CHESSANALYZER / LIBRARY</div>
        <h1>Game History &amp; Import</h1>
        <p class="subtitle">
          Input your username or import a PGN to analyze by stockfish 19 engine to find mistakes and improve your game.
        </p>
      </div>
      <div class="stats-row">
        <div class="stat-box card">
          <div class="stat-val">{{ games.length }}</div>
          <div class="stat-label">SAVED GAMES</div>
        </div>
        <div class="stat-box card">
          <div class="stat-val" style="color: var(--mint-green)">{{ avgAccuracy }}%</div>
          <div class="stat-label">AVG. ACCURACY</div>
        </div>
      </div>
    </div>

    <!-- Thanh đồng bộ trực tiếp từ Chess.com / Lichess -->
    <div class="ext-import-bar">
      <div ref="platformDropdownRef" class="platform-dropdown">
        <button
          type="button"
          class="platform-trigger"
          @click="isPlatformOpen = !isPlatformOpen"
        >
          <img
            :src="activePlatformIcon"
            :alt="activePlatformLabel"
            class="platform-icon"
          />
          <span class="platform-caret">▾</span>
        </button>

        <div v-if="isPlatformOpen" class="platform-menu">
          <button
            v-for="opt in platformOptions"
            :key="opt.value"
            type="button"
            class="platform-option"
            :class="{ active: extPlatform === opt.value }"
            @click="selectPlatform(opt.value)"
          >
            <img :src="getAssetUrl(opt.icon)" :alt="opt.label" class="platform-icon" />
          </button>
        </div>
      </div>

      <input
        v-model="extUsername"
        type="text"
        class="ext-input"
        placeholder="Nhập username (vd: Hikaru, MagnusCarlsen)..."
        @keyup.enter="fetchExternalGames"
      />
      <button
        type="button"
        class="btn-ext-fetch"
        :disabled="fetchingExt || !extUsername.trim()"
        @click="fetchExternalGames"
      >
        {{ fetchingExt ? 'Đang tải...' : 'Fetch Recent Games' }}
      </button>
    </div>

    <!-- Danh sách chọn nhanh 15 ván vừa kéo về -->
    <div v-if="extGames.length > 0" class="ext-games-strip">
      <button
        v-for="(eg, idx) in extGames"
        :key="idx"
        type="button"
        class="ext-game-pill"
        :class="{ active: rawPgn === eg.pgn }"
        @click="selectExternalGame(eg.pgn)"
      >
        <span>{{ eg.white }} vs {{ eg.black }}</span>
        <small>({{ eg.result }} · {{ eg.time_class }})</small>
      </button>
    </div>

    <!-- CARD IMPORT PGN -->
    <section class="card import-card">
      <div class="card-header">
        <div class="import-heading-group">
          <h3 class="import-title">
            <img :src="getAssetUrl('move_note.png')" alt="Import PGN" class="import-title-icon" />
            <span>Import PGN</span>
          </h3>
          <span class="muted import-subtitle">Add one or multiple games for engine analysis</span>
        </div>
        <span class="tag">PGN FORMAT</span>
      </div>

      <div class="import-grid">
        <!-- Cột trái: Dropzone -->
        <div>
          <label class="field-label">UPLOAD FILE</label>
          <div
            class="dropzone"
            :class="{ dragging: isDragging }"
            @dragover.prevent="isDragging = true"
            @dragleave.prevent="isDragging = false"
            @drop.prevent="handleFileDrop"
          >
            <div class="upload-icon">⬆</div>
            <div class="drop-title">Drop your .pgn file here</div>
            <div class="drop-sub">or click to select from your computer</div>
            <input ref="fileInput" type="file" accept=".pgn" hidden @change="handleFileSelect" />
            <button type="button" class="btn" @click="fileInput?.click()">Browse files</button>
          </div>
        </div>

        <!-- Cột phải: Textarea -->
        <div>
          <label class="field-label">PASTE PGN TEXT</label>
          <div class="textarea-wrap">
            <textarea
              v-model="rawPgn"
              rows="8"
              placeholder='[Event "Rated Blitz game"]&#10;[White "Carlsen, Magnus"]&#10;[Black "Nakamura, Hikaru"]&#10;[Result "1-0"]&#10;&#10;1. e4 e5 2. Nf3 Nc6...'
            ></textarea>
            <span class="char-count">{{ rawPgn.length }} characters</span>
          </div>
        </div>
      </div>

      <div class="import-footer">
        <div class="game-select-box">
          <label class="field-label">SELECT GAME FROM FILE ({{ parsedGames.length }} found)</label>
          <select v-model="selectedGameIndex" class="select-input" :disabled="parsedGames.length === 0">
            <option v-if="parsedGames.length === 0" :value="0">No valid PGN detected yet</option>
            <option v-for="(g, idx) in parsedGames" :key="idx" :value="idx">
              Game {{ idx + 1 }} — {{ g.title }}
            </option>
          </select>
        </div>

        <button
          class="btn btn-primary"
          :disabled="parsedGames.length === 0 || submitting"
          @click="saveAndAnalyze"
        >
          ♞ {{ submitting ? 'Creating Job...' : 'Save & Analyze with Stockfish 19 ›' }}
        </button>
      </div>
      <p v-if="errorMsg" class="error-text">{{ errorMsg }}</p>
    </section>

    <!-- BẢNG LỊCH SỬ VÁN CỜ -->
    <section class="card history-card">
      <div class="history-toolbar">
        <div>
          <span class="section-title">My games</span>
          <span class="muted" style="margin-left: 8px">{{ filteredGames.length }} saved games</span>
        </div>
        <div class="filters">
          <input v-model="searchQuery" type="text" class="search-input" placeholder="🔍 Search players..." />
          <select v-model="statusFilter" class="select-input small">
            <option value="all">All games</option>
            <option value="done">Done</option>
            <option value="running">Running</option>
            <option value="queued">Queued</option>
            <option value="failed">Failed</option>
          </select>
        </div>
      </div>

      <table class="games-table">
        <thead>
          <tr>
            <th>WHITE PLAYER</th>
            <th>BLACK PLAYER</th>
            <th>RESULT</th>
            <th>DATE PLAYED</th>
            <th>ANALYSIS STATUS</th>
            <th>ACCURACY W / B</th>
            <th style="text-align: right">ACTIONS</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="game in paginatedGames" :key="game.id">
            <td><strong>{{ game.white }}</strong></td>
            <td><strong>{{ game.black }}</strong></td>
            <td><span class="result-badge">{{ game.result }}</span></td>
            <td class="muted">{{ game.played_at || game.created_at?.slice(0, 10) }}</td>
            <td>
              <span class="status-pill" :class="latestAnalysis(game)?.status || 'none'">
                ● {{ formatStatus(latestAnalysis(game)) }}
              </span>
            </td>
            <td>
              <template v-if="latestAnalysis(game)?.status === 'done'">
                <span style="color: var(--mint-green)">{{ latestAnalysis(game).white_accuracy }}%</span>
                <span class="muted"> / </span>
                <span>{{ latestAnalysis(game).black_accuracy }}%</span>
              </template>
              <span v-else class="muted">— / —</span>
            </td>
            <td style="text-align: right">
              <button
                class="btn"
                :disabled="!latestAnalysis(game)"
                @click="router.push(`/analyses/${latestAnalysis(game).id}`)"
              >
                View analysis
              </button>
              <button class="btn icon-btn" title="Delete game" @click="deleteGame(game.id)">🗑</button>
            </td>
          </tr>
          <tr v-if="filteredGames.length === 0">
            <td colspan="7" class="empty-row">Chưa có ván cờ nào. Hãy dán hoặc tải file PGN ở trên để bắt đầu!</td>
          </tr>
        </tbody>
      </table>

      <!-- Thanh phân trang 5 game / trang -->
      <div v-if="filteredGames.length > pageSize" class="pagination-bar">
        <span class="pagination-info">
          Showing {{ (currentPage - 1) * pageSize + 1 }}–{{ Math.min(currentPage * pageSize, filteredGames.length) }}
          of {{ filteredGames.length }} games
        </span>

        <div class="pagination-controls">
          <button
            type="button"
            class="page-btn"
            :disabled="currentPage === 1"
            @click="currentPage--"
          >
            ← Prev
          </button>

          <template v-for="(item, idx) in visiblePages" :key="'pg-' + idx">
            <span v-if="item === '...'" class="page-ellipsis">...</span>
            <button
              v-else
              type="button"
              class="page-btn"
              :class="{ active: currentPage === item }"
              @click="currentPage = item"
            >
              {{ item }}
            </button>
          </template>

          <button
            type="button"
            class="page-btn"
            :disabled="currentPage === totalPages"
            @click="currentPage++"
          >
            Next →
          </button>
        </div>
      </div>
    </section>
  </AppLayout>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
import AppLayout from '@/components/AppLayout.vue';
import LoadingOverlay from '@/components/LoadingOverlay.vue';
import { useDashboard } from '@/composables/useDashboard';

type PlatformType = 'chesscom' | 'lichess';

const {
  router,
  user,
  games,
  loadingDashboard,
  rawPgn,
  selectedGameIndex,
  isDragging,
  submitting,
  errorMsg,
  searchQuery,
  statusFilter,
  fileInput,
  extPlatform,
  extUsername,
  fetchingExt,
  extGames,
  currentPage,
  pageSize,
  parsedGames,
  avgAccuracy,
  filteredGames,
  totalPages,
  visiblePages,
  paginatedGames,
  fetchExternalGames,
  selectExternalGame,
  latestAnalysis,
  formatStatus,
  handleFileSelect,
  handleFileDrop,
  saveAndAnalyze,
  deleteGame,
  handleLogout,
} = useDashboard();

const isPlatformOpen = ref(false);
const platformDropdownRef = ref<HTMLElement | null>(null);

const platformOptions: { value: PlatformType; label: string; icon: string }[] = [
  { value: 'chesscom', label: 'Chess.com', icon: 'chess.com.png' },
  { value: 'lichess', label: 'Lichess', icon: 'lichess.png' },
];

const getAssetUrl = (fileName: string) =>
  new URL(`../assets/${fileName}`, import.meta.url).href;

const activePlatformIcon = computed(() =>
  getAssetUrl(extPlatform.value === 'lichess' ? 'lichess.png' : 'chess.com.png')
);

const activePlatformLabel = computed(() =>
  extPlatform.value === 'lichess' ? 'Lichess' : 'Chess.com'
);

const selectPlatform = (value: PlatformType) => {
  extPlatform.value = value;
  isPlatformOpen.value = false;
};

const handleClickOutside = (event: MouseEvent) => {
  if (platformDropdownRef.value && !platformDropdownRef.value.contains(event.target as Node)) {
    isPlatformOpen.value = false;
  }
};

onMounted(() => document.addEventListener('click', handleClickOutside));
onUnmounted(() => document.removeEventListener('click', handleClickOutside));
</script>

<style scoped>
.page-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 20px;
}
.breadcrumb {
  font-size: 11px;
  color: var(--primary-teal);
  font-weight: 600;
  letter-spacing: 0.6px;
}
h1 {
  font-size: 22px;
  margin: 2px 0;
}
.subtitle, .muted {
  color: var(--text-secondary);
  font-size: 13px;
}
.stats-row {
  display: flex;
  gap: 12px;
}
.stat-box {
  padding: 10px 18px;
  min-width: 120px;
}
.stat-val {
  font-size: 20px;
  font-weight: 700;
}
.stat-label {
  font-size: 10px;
  color: var(--text-muted);
  letter-spacing: 0.5px;
}
.import-card {
  padding: 20px;
  margin-bottom: 20px;
}
.card-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 16px;
}
.import-heading-group {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.import-title {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: 16px;
  line-height: 1.3;
}
.import-title-icon {
  width: 20px !important;
  height: 20px !important;
  min-width: 20px !important;
  max-width: 20px !important;
  object-fit: contain;
  flex-shrink: 0;
  display: block;
}
.import-subtitle {
  display: block;
  line-height: 1.4;
}
.tag {
  font-size: 11px;
  padding: 3px 8px;
  border-radius: 6px;
  background: var(--bg-surface-2);
  color: var(--text-secondary);
  border: 1px solid var(--border-color);
}
.import-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
}
.field-label {
  display: block;
  font-size: 11px;
  font-weight: 600;
  color: var(--text-muted);
  margin-bottom: 6px;
  letter-spacing: 0.4px;
}
.dropzone {
  border: 1.5px dashed var(--border-color);
  border-radius: 10px;
  height: 185px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 6px;
  background: var(--bg-main);
  transition: border-color 0.2s;
}
.dropzone.dragging {
  border-color: var(--primary-teal);
  background: rgba(54, 130, 127, 0.08);
}
.upload-icon {
  width: 34px;
  height: 34px;
  border-radius: 8px;
  background: var(--bg-surface-2);
  display: grid;
  place-items: center;
  color: var(--primary-teal);
}
.drop-title {
  font-weight: 600;
}
.drop-sub {
  font-size: 12px;
  color: var(--text-muted);
  margin-bottom: 6px;
}
.textarea-wrap {
  position: relative;
}
textarea {
  width: 100%;
  height: 185px;
  background: var(--bg-main);
  border: 1px solid var(--border-color);
  border-radius: 10px;
  padding: 12px;
  color: var(--text-primary);
  font-family: monospace;
  font-size: 12px;
  resize: none;
}
textarea:focus, .select-input:focus, .search-input:focus {
  outline: none;
  border-color: var(--primary-teal);
}
.char-count {
  position: absolute;
  bottom: 8px;
  right: 12px;
  font-size: 11px;
  color: var(--text-muted);
}
.import-footer {
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
  margin-top: 16px;
  gap: 16px;
}
.game-select-box {
  flex: 1;
  max-width: 420px;
}
.select-input, .search-input {
  width: 100%;
  background: var(--bg-main);
  border: 1px solid var(--border-color);
  border-radius: 8px;
  padding: 8px 12px;
  color: var(--text-primary);
  font-size: 13px;
}
.history-card {
  padding: 20px;
}
.history-toolbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 16px;
}
.section-title {
  font-weight: 600;
  font-size: 15px;
}
.filters {
  display: flex;
  gap: 10px;
}
.search-input {
  width: 220px;
}
.select-input.small {
  width: 130px;
}
.games-table {
  width: 100%;
  border-collapse: collapse;
}
.games-table th {
  text-align: left;
  font-size: 11px;
  color: var(--text-muted);
  padding: 10px 12px;
  border-bottom: 1px solid var(--border-color);
}
.games-table td {
  padding: 12px;
  border-bottom: 1px solid rgba(52, 68, 64, 0.45);
}
.status-pill {
  display: inline-block;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 500;
}
.status-pill.done {
  background: rgba(190, 229, 191, 0.15);
  color: var(--mint-green);
}
.status-pill.running {
  background: rgba(55, 114, 255, 0.18);
  color: var(--electric-blue);
}
.status-pill.queued {
  background: var(--bg-surface-2);
  color: var(--text-secondary);
}
.status-pill.failed {
  background: rgba(248, 51, 60, 0.18);
  color: var(--alert-red);
}
.icon-btn {
  margin-left: 6px;
  padding: 8px 10px;
}
.icon-btn:hover {
  color: var(--alert-red);
  border-color: var(--alert-red);
}
.empty-row {
  text-align: center;
  color: var(--text-muted);
  padding: 32px !important;
}
.error-text {
  color: var(--alert-red);
  margin-top: 10px;
  font-size: 13px;
}

.ext-import-bar {
  display: flex;
  gap: 10px;
  margin-bottom: 14px;
  align-items: stretch;
}
.platform-dropdown {
  position: relative;
  flex-shrink: 0;
}
.platform-trigger {
  height: 100%;
  min-height: 42px;
  min-width: 150px;
  padding: 0 14px;
  display: inline-flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  background: rgba(255, 255, 255, 0.04);
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 8px;
  color: #e2ece9;
  cursor: pointer;
  transition: border-color 0.15s ease, background 0.15s ease;
}
.platform-trigger:hover {
  border-color: var(--primary-teal);
  background: rgba(255, 255, 255, 0.07);
}
.platform-icon {
  width: 96px !important;
  height: 28px !important;
  min-width: 96px !important;
  max-width: 96px !important;
  object-fit: contain;
  border-radius: 4px;
  display: block;
}
.platform-caret {
  font-size: 12px;
  color: var(--text-muted);
}
.platform-menu {
  position: absolute;
  top: calc(100% + 4px);
  left: 0;
  width: 100%;
  min-width: 150px;
  padding: 6px;
  background: var(--bg-surface);
  border: 1px solid var(--border-color);
  border-radius: 8px;
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.45);
  z-index: 40;
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.platform-option {
  width: 100%;
  padding: 7px 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: transparent;
  border: none;
  border-radius: 6px;
  cursor: pointer;
}
.platform-option:hover,
.platform-option.active {
  background: var(--bg-surface-2);
}
.ext-input {
  flex: 1;
  background: rgba(255, 255, 255, 0.04);
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 8px;
  color: #e2ece9;
  padding: 9px 12px;
  font-size: 13.5px;
}
.btn-ext-fetch {
  background: rgba(190, 229, 191, 0.15);
  border: 1px solid rgba(190, 229, 191, 0.4);
  color: #BEE5BF;
  border-radius: 8px;
  padding: 0 16px;
  font-weight: 600;
  font-size: 13px;
  cursor: pointer;
}
.btn-ext-fetch:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.ext-games-strip {
  display: flex;
  gap: 8px;
  overflow-x: auto;
  padding-bottom: 10px;
  margin-bottom: 12px;
}
.ext-game-pill {
  flex-shrink: 0;
  background: rgba(255, 255, 255, 0.04);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 6px;
  color: #cfd8d3;
  padding: 6px 10px;
  font-size: 12.5px;
  cursor: pointer;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
}
.ext-game-pill.active {
  border-color: #3772FF;
  background: rgba(55, 114, 255, 0.16);
  color: #fff;
}

.pagination-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 14px 12px 2px;
  border-top: 1px solid var(--border-color);
  margin-top: 8px;
}
.pagination-info {
  font-size: 13px;
  color: var(--text-secondary);
}
.pagination-controls {
  display: flex;
  align-items: center;
  gap: 6px;
}
.page-btn {
  background: var(--bg-main);
  border: 1px solid var(--border-color);
  border-radius: 6px;
  color: var(--text-primary);
  padding: 5px 11px;
  font-size: 13px;
  cursor: pointer;
  transition: all 0.15s ease;
}
.page-btn:hover:not(:disabled) {
  background: var(--bg-surface-2);
  border-color: var(--primary-teal);
}
.page-btn.active {
  background: rgba(55, 114, 255, 0.22);
  border-color: var(--electric-blue);
  color: #ffffff;
  font-weight: 600;
}
.page-btn:disabled {
  opacity: 0.35;
  cursor: not-allowed;
}
.page-ellipsis {
  color: var(--text-muted);
  padding: 0 4px;
  font-size: 13px;
  user-select: none;
}
</style>